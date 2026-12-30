<?php
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../../slowsunday/lib/affiliates.php';
require_once __DIR__ . '/../../slowsunday/lib/mail.php';

const SLOWSUNDAY_DASHBOARD_PATH = '/creators/dashboard/';

set_exception_handler(function (Throwable $e): void {
    error_log('slowsunday creator dashboard: ' . get_class($e) . ': ' . $e->getMessage());
    http_response_code(503);
    header('Content-Type: text/html; charset=utf-8');
    echo slowsunday_mail_html('<p>The dashboard cannot be reached right now. Please try again in a few minutes.</p>');
});

header('X-Frame-Options: DENY');
header('X-Robots-Tag: noindex, nofollow');

ini_set('session.use_strict_mode', '1');
session_name('ssgcreator');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/creators/',
    'secure' => !in_array($_SERVER['HTTPS'] ?? '', ['', 'off'], true) || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https',
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));

$pdo = slowsunday_pdo();

/**
 * Reloads the page with a message on it, so that refreshing never sends a form twice.
 */
function slowsunday_dashboard_go(string $message = '', bool $isError = false): never
{
    if ($message !== '') {
        $_SESSION['flash'] = [$message, $isError];
    }
    header('Location: ' . SLOWSUNDAY_DASHBOARD_PATH, true, 303);
    exit;
}

function slowsunday_dashboard_field(string $key): string
{
    return is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';
}

function slowsunday_dashboard_form(string $action): string
{
    return '<input type="hidden" name="csrf" value="' . slowsunday_h($_SESSION['csrf']) . '">'
        . '<input type="hidden" name="action" value="' . slowsunday_h($action) . '">';
}

function slowsunday_dashboard_money(int $cents): string
{
    return 'CA$' . number_format($cents / 100, 2);
}

$affiliate = null;
if (isset($_SESSION['affiliate_id'])) {
    $affiliate = slowsunday_creator_affiliate($pdo, (int) $_SESSION['affiliate_id']);
    if ($affiliate === null) {
        unset($_SESSION['affiliate_id']);
    }
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!hash_equals($_SESSION['csrf'], slowsunday_dashboard_field('csrf'))) {
        slowsunday_dashboard_go('That page had expired. Please try again.', true);
    }
    $action = slowsunday_dashboard_field('action');

    if ($action === 'signout') {
        $_SESSION = [];
        session_regenerate_id(true);
        slowsunday_dashboard_go('You are signed out.');
    }
    if ($action === 'restart') {
        unset($_SESSION['email']);
        slowsunday_dashboard_go();
    }
    if ($action === 'email') {
        $email = slowsunday_normalize_email(slowsunday_dashboard_field('email'));
        if ($email === null) {
            slowsunday_dashboard_go('Please enter a valid email address.', true);
        }
        if (slowsunday_creator_sign_in_locked($email)) {
            slowsunday_dashboard_go('Too many wrong codes were tried for this email. Please try again in ' . rate_limit_wait_phrase('slowsunday_creator_signin_email') . '.', true);
        }
        foreach (['slowsunday_creator_code_ip' => get_client_ip(), 'slowsunday_creator_code_email' => $email] as $limit => $who) {
            if (rate_limit_hit($limit, $who)) {
                slowsunday_dashboard_go('Too many codes requested. Please try again in ' . rate_limit_wait_phrase($limit) . '.', true);
            }
        }
        slowsunday_send_creator_code($pdo, $email);
        $_SESSION['email'] = $email;
        slowsunday_dashboard_go();
    }
    if ($action === 'code' && isset($_SESSION['email'])) {
        if (rate_limit_hit('slowsunday_creator_signin_ip', get_client_ip())) {
            slowsunday_dashboard_go('Too many sign-in tries. Please try again in ' . rate_limit_wait_phrase('slowsunday_creator_signin_ip') . '.', true);
        }
        $id = slowsunday_creator_sign_in($pdo, $_SESSION['email'], (string) preg_replace('/\s+/', '', slowsunday_dashboard_field('code')));
        if ($id === null && slowsunday_creator_sign_in_locked($_SESSION['email'])) {
            slowsunday_dashboard_go('Too many wrong codes were tried for this email. Please try again in ' . rate_limit_wait_phrase('slowsunday_creator_signin_email') . '.', true);
        }
        if ($id === null) {
            slowsunday_dashboard_go('That code did not work. Check it, or ask for a new one.', true);
        }
        session_regenerate_id(true);
        $_SESSION = ['affiliate_id' => $id];
        slowsunday_dashboard_go();
    }
    if ($action === 'paypal' && $affiliate !== null) {
        if (!slowsunday_set_paypal($pdo, (int) $affiliate['id'], slowsunday_dashboard_field('paypal_email'))) {
            slowsunday_dashboard_go('That is not a valid email address, so nothing was changed.', true);
        }
        slowsunday_dashboard_go('Your PayPal email is saved.');
    }
    slowsunday_dashboard_go('Please sign in again.', true);
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Creator dashboard: Slow Sunday Games</title>
<link rel="icon" href="/assets/icon-32.png" sizes="32x32">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Alegreya:ital,wght@0,400;0,500;0,700;1,400&family=Pixelify+Sans:wght@500;600&display=swap">
<link rel="stylesheet" href="/assets/site.css">
<link rel="stylesheet" href="/api/slowsunday/creator-dashboard.css?v=<?= filemtime(__DIR__ . '/creator-dashboard.css') ?>">
</head>
<body class="doc-page">
<nav class="gnav" aria-label="Site">
  <a class="gnav-home" href="/"><img src="/assets/logo.png" width="1176" height="220" alt="Slow Sunday Games"></a>
  <div>
    <a href="/#games">Games</a>
    <a href="/support.html">Support</a>
  </div>
</nav>
<main class="doc dash">
  <h1>Creator dashboard</h1>
<?php if ($flash !== null): ?>
  <p class="dash-note<?= $flash[1] ? ' is-error' : '' ?>" role="<?= $flash[1] ? 'alert' : 'status' ?>"><?= slowsunday_h($flash[0]) ?></p>
<?php endif; ?>
<?php if ($affiliate === null && !isset($_SESSION['email'])): ?>
  <p>Sign in with the email you joined the creator program with. We send you a 6-digit code, so there is no password.</p>
  <form method="post" action="<?= SLOWSUNDAY_DASHBOARD_PATH ?>">
    <?= slowsunday_dashboard_form('email') ?>
    <label for="email">Email</label>
    <div class="email-row">
      <input type="email" id="email" name="email" autocomplete="email" maxlength="254" required>
      <button type="submit" class="btn btn-sun">Email me a code</button>
    </div>
  </form>
<?php elseif ($affiliate === null): ?>
  <p>If <strong><?= slowsunday_h($_SESSION['email']) ?></strong> belongs to an approved creator, a 6-digit code is on its way. It works for <?= SLOWSUNDAY_CODE_MINUTES ?> minutes.</p>
  <form method="post" action="<?= SLOWSUNDAY_DASHBOARD_PATH ?>">
    <?= slowsunday_dashboard_form('code') ?>
    <label for="code">Your code</label>
    <div class="email-row">
      <input type="text" id="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="10" required>
      <button type="submit" class="btn btn-sun">Sign in</button>
    </div>
  </form>
  <form method="post" action="<?= SLOWSUNDAY_DASHBOARD_PATH ?>">
    <?= slowsunday_dashboard_form('restart') ?>
    <button type="submit" class="dash-link">Use a different email or send a new code</button>
  </form>
<?php else:
    $links = ['Home page' => slowsunday_affiliate_link($affiliate)];
    foreach (array_keys(SLOWSUNDAY_GAMES) as $gameId) {
        $game = slowsunday_game($gameId);
        $links[$game['name']] = slowsunday_affiliate_link($affiliate, substr($game['page_url'], strlen(slowsunday_site_url())));
    }
    $periods = [];
    foreach (['7 days' => 7, '30 days' => 30, 'All time' => 0] as $label => $days) {
        $periods[$label] = slowsunday_affiliate_stats($pdo, $affiliate, $days);
    }
    $totals = slowsunday_affiliate_totals($pdo, (int) $affiliate['id']);
    $sales = slowsunday_affiliate_sales($pdo, (int) $affiliate['id']);
    $states = ['pending' => 'Pending', 'payable' => 'Payable', 'paid' => 'Paid', 'void' => 'Refunded'];
?>
  <p>Hello <?= slowsunday_h($affiliate['name']) ?>. You earn <?= slowsunday_affiliate_percent() ?>% of the price of every website sale made within 30 days of a click on your links.</p>

  <h2>Your links</h2>
  <ul class="dash-links">
<?php foreach (array_values($links) as $i => $url): $label = array_keys($links)[$i]; ?>
    <li>
      <label for="link-<?= $i ?>"><?= slowsunday_h($label) ?></label>
      <div class="dash-copy">
        <input type="text" id="link-<?= $i ?>" value="<?= slowsunday_h($url) ?>" readonly>
        <button type="button" class="btn btn-sun" data-copy="link-<?= $i ?>" aria-label="Copy the <?= slowsunday_h($label) ?> link">Copy</button>
      </div>
    </li>
<?php endforeach; ?>
  </ul>

  <h2>How your links are doing</h2>
  <table class="dash-table">
    <thead>
      <tr><th scope="col"><span class="sr">Measure</span></th><?php foreach (array_keys($periods) as $label): ?><th scope="col"><?= slowsunday_h($label) ?></th><?php endforeach; ?></tr>
    </thead>
    <tbody>
<?php foreach (['clicks' => 'Clicks', 'downloads' => 'Downloads', 'sales' => 'Sales', 'earned' => 'Earnings'] as $key => $name): ?>
      <tr><th scope="row"><?= $name ?></th><?php foreach ($periods as $stats): ?><td><?= $key === 'earned' ? slowsunday_dashboard_money($stats[$key]) : number_format($stats[$key]) ?></td><?php endforeach; ?></tr>
<?php endforeach; ?>
    </tbody>
  </table>

  <h2>Your money</h2>
  <dl class="dash-totals">
    <div><dt>Pending</dt><dd><?= slowsunday_dashboard_money($totals['pending']) ?></dd></div>
    <div><dt>Payable</dt><dd><?= slowsunday_dashboard_money($totals['payable']) ?></dd></div>
    <div><dt>Paid</dt><dd><?= slowsunday_dashboard_money($totals['paid']) ?></dd></div>
  </dl>
  <p>A sale is pending for <?= SLOWSUNDAY_PAYOUT_WAIT_DAYS ?> days in case it is refunded, then it is payable. We pay by PayPal once you have <?= slowsunday_dashboard_money(SLOWSUNDAY_PAYOUT_MINIMUM_CENTS) ?> or more payable.</p>

  <h2>Recent sales</h2>
<?php if ($sales === []): ?>
  <p>No sales yet. They show up here as soon as someone buys through one of your links.</p>
<?php else: ?>
  <table class="dash-table dash-sales">
    <thead>
      <tr><th scope="col">Date</th><th scope="col">Product</th><th scope="col">You earn</th><th scope="col">Status</th></tr>
    </thead>
    <tbody>
<?php foreach ($sales as $sale): ?>
      <tr><td><?= date('M j, Y', strtotime($sale['date'])) ?></td><td><?= slowsunday_h($sale['product']) ?></td><td><?= slowsunday_dashboard_money($sale['amount_cents']) ?></td><td><?= $states[$sale['state']] ?></td></tr>
<?php endforeach; ?>
    </tbody>
  </table>
<?php endif; ?>

  <h2>PayPal email</h2>
<?php if (($affiliate['paypal_email'] ?? '') === ''): ?>
  <p>Add the email of your PayPal account so we can pay you.</p>
<?php endif; ?>
  <form method="post" action="<?= SLOWSUNDAY_DASHBOARD_PATH ?>">
    <?= slowsunday_dashboard_form('paypal') ?>
    <label class="sr" for="paypal">PayPal email</label>
    <div class="email-row">
      <input type="email" id="paypal" name="paypal_email" value="<?= slowsunday_h((string) $affiliate['paypal_email']) ?>" maxlength="254" required>
      <button type="submit" class="btn btn-sun">Save</button>
    </div>
  </form>

  <form method="post" action="<?= SLOWSUNDAY_DASHBOARD_PATH ?>" class="dash-out">
    <?= slowsunday_dashboard_form('signout') ?>
    <button type="submit" class="dash-link">Sign out</button>
  </form>
  <script>
    document.querySelectorAll('[data-copy]').forEach(function (button) {
      button.addEventListener('click', function () {
        var input = document.getElementById(button.getAttribute('data-copy'));
        input.select();
        var copied = navigator.clipboard ? navigator.clipboard.writeText(input.value) : Promise.resolve(document.execCommand('copy'));
        copied.then(function () {
          button.textContent = 'Copied';
          setTimeout(function () { button.textContent = 'Copy'; }, 2000);
        });
      });
    });
  </script>
<?php endif; ?>
</main>
</body>
</html>
