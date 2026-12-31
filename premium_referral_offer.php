<?php
// Premium checkout gives a visitor who came through an approved affiliate's link their first days free, and these functions let a page say so before the visitor reaches Stripe.

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/track_referral_event.php';
require_once __DIR__ . '/community/affiliate/affiliate_functions.php';
require_once __DIR__ . '/config/pricing.php';
require_once __DIR__ . '/statistics.php';
require_once __DIR__ . '/resources/includes/i18n.php';
require_once __DIR__ . '/refer_friend.php';

/** Free days Premium checkout would give this browser's visitor now, worked out from the same session and visitor cookie that pricing/premium/checkout/ reads; 0 when there is no offer. */
function premium_referral_trial_days(): int
{
    global $pdo;
    if (!$pdo || affiliate_customer_trial_days() <= 0 || !premium_sold_in(visitor_country())) {
        return 0;
    }

    $friendDays = refer_offer_days();
    if ($friendDays > 0) {
        return $friendDays;
    }

    $visitorId = $_COOKIE[ARGO_VISITOR_COOKIE] ?? null;
    $sourceCode = $_SESSION['referral_source'] ?? null;
    if (empty($sourceCode) && !empty($visitorId)) {
        $sourceCode = premium_referral_first_source((string) $visitorId);
    }
    if (empty($sourceCode)) {
        return 0;
    }
    $sourceCode = (string) $sourceCode;

    $userId = (int) ($_SESSION['user_id'] ?? 0);
    if ($userId > 0) {
        require_once __DIR__ . '/premium_stripe.php';
        $days = premium_affiliate_trial_days($pdo, $userId, $sourceCode);
    } else {
        // A signed-out visitor is judged on the link alone, since who they are is only known once they sign in at checkout.
        $stmt = $pdo->prepare("SELECT 1 FROM affiliates WHERE source_code = ? AND status = 'approved' AND environment = ? LIMIT 1");
        $stmt->execute([$sourceCode, current_environment()]);
        $days = $stmt->fetchColumn() ? affiliate_customer_trial_days() : 0;
    }

    // Checkout stops crediting an affiliate once their click is older than the attribution window, and the free days go with it.
    if ($days > 0 && !affiliate_source_within_window($visitorId, $sourceCode, current_environment())) {
        return 0;
    }
    // An accountant who gives the reward to clients gives half price for a year in place of the free days.
    if ($days > 0 && premium_referral_half_price() !== null) {
        return 0;
    }
    return $days;
}

/** The half price an accountant's referred customer gets for their first year, as ['percent' => 50, 'months' => 12], or null when this visitor has no such offer. */
function premium_referral_half_price(): ?array
{
    global $pdo;
    static $memo = [];
    $sourceCode = (string) ($_COOKIE['argo_accountant_code'] ?? '') ?: (string) ($_SESSION['referral_source'] ?? '');
    $visitorId = $_COOKIE[ARGO_VISITOR_COOKIE] ?? null;
    if ($sourceCode === '' && !empty($visitorId)) {
        $sourceCode = (string) premium_referral_first_source((string) $visitorId);
    }
    if (!$pdo || strncmp($sourceCode, 'acct-', 5) !== 0 || !premium_sold_in(visitor_country())) {
        return null;
    }
    if (!array_key_exists($sourceCode, $memo)) {
        require_once __DIR__ . '/accountant_functions.php';
        $userId = (int) ($_SESSION['user_id'] ?? 0);
        $offer = accountant_checkout_offer($pdo, $userId > 0 ? $userId : null, $sourceCode);
        $inWindow = $offer !== null && affiliate_source_within_window($visitorId, $sourceCode, current_environment());
        $memo[$sourceCode] = $inWindow && $offer['type'] === 'percent_off' ? ['percent' => $offer['percent'], 'months' => $offer['months']] : null;
    }
    return $memo[$sourceCode];
}

/** The first referral source recorded for a visitor cookie, kept in the session because the header asks on every page. */
function premium_referral_first_source(string $visitorId): ?string
{
    $cached = $_SESSION['premium_offer_first_source'] ?? null;
    if (is_array($cached) && ($cached[0] ?? null) === $visitorId) {
        return $cached[1];
    }
    $source = get_referral_source_for_visitor($visitorId);
    $_SESSION['premium_offer_first_source'] = [$visitorId, $source];
    return $source;
}

/** Page text for an accountant's half price offer: the site-wide bar and the line above the Premium price. */
function premium_referral_half_price_text(): array
{
    return ['bar' => t_raw('offer.bar_half'), 'headline' => t_raw('offer.headline_half')];
}

/** Page text for the free days in the page's language: the site-wide bar, the line above the Premium price and the Premium button. */
function premium_referral_offer_text(int $days): array
{
    $span = $days === 30 ? 'month' : ($days === 1 ? 'day' : 'days');
    $vars = ['{days}' => (string) $days];
    return [
        'bar' => t_raw('offer.bar_' . $span, $vars),
        'headline' => t_raw('offer.headline_' . $span, $vars),
        'button' => t_raw('offer.button_' . $span, $vars),
    ];
}
