<?php
// Where AppSumo sends a buyer after they activate the deal: shows the Argo Books Premium key their license unlocks.

require_once __DIR__ . '/appsumo_functions.php';

$state = 'start';
$premiumKey = '';
$planName = '';

$code = isset($_GET['code']) && is_string($_GET['code']) ? trim($_GET['code']) : '';

if ($code !== '') {
    try {
        if (!$pdo instanceof PDO) {
            throw new RuntimeException('No database connection.');
        }
        $tokens = appsumo_exchange_code($code);
        $licenseKey = appsumo_fetch_oauth_license_key((string) $tokens['access_token']);
        $license = appsumo_license_for_redemption($pdo, $licenseKey);

        if ($license === null) {
            $state = 'not_found';
        } elseif ($license['status'] === 'deactivated' || $license['subscription_key'] === null) {
            $state = 'deactivated';
        } else {
            $state = 'ready';
            $premiumKey = $license['subscription_key'];
            $planName = (string) ($license['partner_plan_name'] ?? '');
            appsumo_record_buyer_email($pdo, $premiumKey, appsumo_email_from_id_token((string) ($tokens['id_token'] ?? '')));
        }
    } catch (Throwable $e) {
        error_log('appsumo redeem: ' . $e->getMessage());
        $state = 'error';
    }
}

$titles = [
    'start' => 'Redeem your AppSumo deal',
    'ready' => 'Your Argo Books Premium key',
    'deactivated' => 'This license is no longer active',
    'not_found' => 'We could not find this license',
    'error' => 'Something went wrong',
];
$title = $titles[$state];
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta http-equiv="X-UA-Compatible" content="IE=edge">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="description" content="Redeem your Argo Books lifetime deal from AppSumo.">
  <meta name="author" content="Argo">
  <meta name="robots" content="noindex, nofollow">

  <link rel="shortcut icon" type="image/x-icon" href="../resources/images/argo-logo/argo-icon.ico">
  <title>Argo Books - <?= htmlspecialchars($title) ?></title>

  <script src="../resources/scripts/main.js"></script>

  <link rel="stylesheet" href="../unsubscribe/style.css">
  <link rel="stylesheet" href="style.css">
  <link rel="stylesheet" href="../resources/styles/custom-colors.css">
  <link rel="stylesheet" href="../resources/header/style.css">
  <link rel="stylesheet" href="../resources/header/dark.css">
  <link rel="stylesheet" href="../resources/footer/style.css">
</head>

<body>
  <header>
    <?php include __DIR__ . '/../resources/header/header.php'; ?>
  </header>
  <main>
    <section class="first">
      <div class="success-container">
        <div class="success-content">
          <h1><?= htmlspecialchars($title) ?></h1>

          <?php if ($state === 'ready'): ?>
            <p class="success-message">
              Thanks for buying Argo Books on AppSumo<?= $planName !== '' ? ' (' . htmlspecialchars($planName) . ')' : '' ?>. This key unlocks Premium, with Canadian payroll, for life.
            </p>

            <div class="appsumo-key">
              <code id="premium-key"><?= htmlspecialchars($premiumKey) ?></code>
              <button type="button" class="btn secondary-btn" id="copy-key">Copy</button>
            </div>

            <div class="info-box">
              <h3>How to activate it</h3>
              <ol>
                <li>Download Argo Books and open it.</li>
                <li>Click Upgrade, then Enter a Key.</li>
                <li>Paste your key and click Verify Key.</li>
              </ol>
            </div>

            <div class="action-buttons">
              <a href="/downloads/" class="btn primary-btn">Download Argo Books</a>
            </div>

            <p class="signature">Keep this key somewhere safe. You can see it again any time by clicking Activate on Argo Books in your AppSumo account.</p>

          <?php elseif ($state === 'start'): ?>
            <p class="success-message">
              To get your Premium key, sign in to AppSumo, open Argo Books under My Products and click Activate. AppSumo then brings you back here with your key.
            </p>
            <div class="action-buttons">
              <a href="https://appsumo.com/account/products/" class="btn primary-btn">Go to my AppSumo products</a>
            </div>

          <?php elseif ($state === 'deactivated'): ?>
            <p class="success-message">
              AppSumo reports this license as refunded or replaced. If you upgraded or changed plans, click Activate on your current Argo Books license in AppSumo instead.
            </p>

          <?php else: ?>
            <p class="success-message">
              We could not load your key just now. Please go back to AppSumo and click Activate again. If it still does not work, email
              <a href="mailto:contact@argorobots.com">contact@argorobots.com</a> and we will send your key by hand.
            </p>
          <?php endif; ?>
        </div>
      </div>
    </section>
  </main>

  <footer class="footer">
    <?php include __DIR__ . '/../resources/footer/footer.php'; ?>
  </footer>

  <?php if ($state === 'ready'): ?>
    <script>
      (function () {
        const button = document.getElementById('copy-key');
        button.addEventListener('click', function () {
          navigator.clipboard.writeText(document.getElementById('premium-key').textContent.trim()).then(function () {
            button.textContent = 'Copied';
          });
        });
      })();
    </script>
  <?php endif; ?>
</body>

</html>
