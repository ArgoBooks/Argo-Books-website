<?php
// A partner's page for its members, at /partners/{slug}/: the offer, who qualifies and how to claim it.

session_start();
require_once __DIR__ . '/lib/partner_page.php';
require_once __DIR__ . '/../resources/icons.php';
require_once __DIR__ . '/../resources/includes/site-base-path.php';
require_once __DIR__ . '/../partials/fonts.php';

$partner = $pdo !== null ? partner_by_slug($pdo, strtolower((string) ($_GET['slug'] ?? ''))) : null;
if ($partner === null) {
    http_response_code(404);
    readfile(__DIR__ . '/../error-pages/404.html');
    exit;
}

$discount = null;
if ($partner['offer'] === 'code' && $partner['discount_id'] !== null) {
    $stmt = $pdo->prepare('SELECT d.*, ? AS partner_name FROM checkout_discounts d WHERE d.id = ? AND d.environment = ? AND d.active = 1 LIMIT 1');
    $stmt->execute([$partner['name'], $partner['discount_id'], current_environment()]);
    $discount = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

// Visits through the members' page count towards the partner, the same as visits through its ?source= link.
if (empty($_GET['source'])) {
    $_GET['source'] = $partner['source_code'];
}
require_once __DIR__ . '/../track_referral.php';

partner_page_render(partner_page_vars($partner, $discount));
