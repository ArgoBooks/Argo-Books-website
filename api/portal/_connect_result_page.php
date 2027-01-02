<?php
// The page a provider's OAuth callback leaves in the owner's browser, kept free of the database so it renders on its own.

/**
 * Show an HTML result page after the OAuth callback.
 * The user sees this in their browser and can close it to return to Argo Books.
 */
function show_result_page(bool $success, string $message, string $companyName = '', ?string $hint = null, ?string $title = null): void
{
    $statusText = $title ?? ($success ? 'Connection Successful' : 'Connection Failed');
    $hint ??= $success
        ? 'You can close this window and return to Argo Books. It may take a few seconds for the app to update.'
        : 'You can close this window and try again from Argo Books.';
    $iconColor = $success ? '#22c55e' : '#ef4444';
    $iconSvg = $success
        ? '<svg width="56" height="56" viewBox="0 0 56 56" fill="none"><circle cx="28" cy="28" r="28" fill="' . $iconColor . '" opacity="0.1"/><circle cx="28" cy="28" r="20" fill="' . $iconColor . '" opacity="0.15"/><path d="M20 28.5L25.5 34L36 22" stroke="' . $iconColor . '" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/></svg>'
        : '<svg width="56" height="56" viewBox="0 0 56 56" fill="none"><circle cx="28" cy="28" r="28" fill="' . $iconColor . '" opacity="0.1"/><circle cx="28" cy="28" r="20" fill="' . $iconColor . '" opacity="0.15"/><path d="M22 22L34 34M34 22L22 34" stroke="' . $iconColor . '" stroke-width="3" stroke-linecap="round"/></svg>';

    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title><?= htmlspecialchars($statusText) ?> - Argo Books</title>
    <link rel="shortcut icon" type="image/x-icon" href="/resources/images/argo-logo/argo-icon.ico">
    <link rel="stylesheet" href="/resources/styles/custom-colors.css">
    <link rel="stylesheet" href="/portal/style.css">
    <style>
        .callback-result { text-align: center; padding: 60px 20px; max-width: 480px; margin: 0 auto; }
        .callback-icon { margin-bottom: 20px; }
        .callback-title { font-size: 22px; font-weight: 600; color: var(--gray-900, #111); margin: 0; }
        .callback-message { color: var(--gray-900, #111); font-size: 15px; margin-top: 12px; line-height: 1.5; text-wrap: balance; }
        .callback-hint { color: var(--gray-900, #111); font-size: 13px; margin-top: 24px; text-wrap: balance; }
    </style>
</head>
<body>
    <div class="portal-page">
        <header class="portal-header">
            <div class="portal-header-inner">
                <div class="company-info">
                    <h1 class="company-name">Payment Portal</h1>
                    <span class="portal-subtitle">Powered by Argo Books</span>
                </div>
            </div>
        </header>
        <main class="portal-main">
            <div class="callback-result">
                <div class="callback-icon"><?= $iconSvg ?></div>
                <h2 class="callback-title"><?= htmlspecialchars($statusText) ?></h2>
                <p class="callback-message"><?= htmlspecialchars($message) ?></p>
                <p class="callback-hint"><?= htmlspecialchars($hint) ?></p>
            </div>
        </main>
        <footer class="portal-footer">
            <p>Secure payments powered by <a href="https://argorobots.com" target="_blank" rel="noopener">Argo Books</a></p>
        </footer>
    </div>
</body>
</html>
    <?php
}

/** The words on the page Razorpay's callback ends on, for each outcome of razorpay_handle_callback(). */
function razorpay_result_page(string $outcome): array
{
    $page = static fn (bool $success, string $title, string $message, ?string $hint = null): array =>
        ['success' => $success, 'title' => $title, 'message' => $message, 'hint' => $hint];

    return match ($outcome) {
        'connected' => $page(true, 'Connection Successful', 'Razorpay has been connected successfully!'),
        'access_denied' => $page(false, 'Not Connected', "Razorpay wasn't given access.",
            'Close this window, click Try Again in Argo Books and choose Authorize.'),
        'merchant_rejected' => $page(false, 'Not Connected', "Your Razorpay account isn't activated for payments yet.",
            'Finish activation in your Razorpay dashboard, then try again.'),
        'expired' => $page(false, 'Connection Failed', 'This connection link has expired or was already used.',
            'Close this window and click Connect again in Argo Books.'),
        default => $page(false, 'Connection Failed', "Razorpay couldn't be connected.",
            'You can close this window and try again from Argo Books.'),
    };
}
