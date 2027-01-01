<?php
// The page Square or Qonto sends the business owner's browser back to, after they allow or decline Argo Books.
// Callers load api/portal/portal-helper.php first.

require_once __DIR__ . '/feeds.php';

/** Finish the sign-in from the query string and show the result; the page never shows a code, token or secret. */
function feeds_callback_page(string $provider): void
{
    if (!feeds_enabled()) {
        send_error_response(404, 'Not found.', 'NOT_FOUND');
    }
    header('Cache-Control: no-store');

    $connected = false;
    $pdo = $GLOBALS['pdo'] ?? null;
    if ($pdo instanceof PDO) {
        try {
            $connected = feeds_callback($pdo, $provider, $_GET);
        } catch (Throwable $e) {
            error_log("feeds: $provider callback failed: " . $e->getMessage());
        }
    } else {
        error_log("feeds: $provider callback has no database connection");
    }

    feeds_result_page($connected, feeds_provider_name($provider));
}

function feeds_result_page(bool $connected, string $providerName): void
{
    $title = $connected ? 'Connected' : 'Not connected';
    $message = $connected
        ? "You're connected. Go back to Argo Books to finish."
        : "$providerName didn't connect. Go back to Argo Books and try again.";
    $icon = $connected
        ? '<path d="M20 28.5L25.5 34L36 22" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>'
        : '<path d="M22 22L34 34M34 22L22 34" stroke="currentColor" stroke-width="3" stroke-linecap="round"/>';

    header('Content-Type: text/html; charset=utf-8');
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title><?= htmlspecialchars($title) ?> - Argo Books</title>
    <link rel="shortcut icon" type="image/x-icon" href="/resources/images/argo-logo/argo-icon.ico">
    <link rel="stylesheet" href="/resources/styles/custom-colors.css">
    <link rel="stylesheet" href="/portal/style.css">
    <style>
        .callback-result { text-align: center; padding: 60px 20px; max-width: 480px; margin: 0 auto; }
        .callback-icon { margin-bottom: 20px; color: var(--green-600); }
        .callback-icon.failed { color: var(--red-500); }
        .callback-title { font-size: 22px; font-weight: 600; color: var(--gray-900); margin: 0; }
        .callback-message { color: var(--gray-900); font-size: 15px; margin-top: 12px; line-height: 1.5; text-wrap: balance; }
    </style>
</head>
<body>
    <div class="portal-page">
        <header class="portal-header">
            <div class="portal-header-inner">
                <div class="company-info">
                    <h1 class="company-name">Argo Books</h1>
                    <span class="portal-subtitle"><?= htmlspecialchars($providerName) ?> connection</span>
                </div>
            </div>
        </header>
        <main class="portal-main">
            <div class="callback-result">
                <div class="callback-icon<?= $connected ? '' : ' failed' ?>">
                    <svg width="56" height="56" viewBox="0 0 56 56" fill="none" aria-hidden="true"><circle cx="28" cy="28" r="28" fill="currentColor" opacity="0.1"/><circle cx="28" cy="28" r="20" fill="currentColor" opacity="0.15"/><?= $icon ?></svg>
                </div>
                <h2 class="callback-title"><?= htmlspecialchars($title) ?></h2>
                <p class="callback-message"><?= htmlspecialchars($message) ?></p>
            </div>
        </main>
        <footer class="portal-footer">
            <p><a href="https://argorobots.com" target="_blank" rel="noopener">Argo Books</a></p>
        </footer>
    </div>
</body>
</html>
    <?php
    exit;
}
