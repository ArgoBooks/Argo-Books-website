<?php
// Partner organisations, the checks that decide who is a member, and members' claims of a free year of Premium.

require_once __DIR__ . '/../../db_connect.php';
require_once __DIR__ . '/../../license_functions.php';
require_once __DIR__ . '/../../premium_entitlement.php';
require_once __DIR__ . '/../../checkout_discounts.php';
require_once __DIR__ . '/partner_mail.php';
require_once __DIR__ . '/partner_name.php';

/** Folders under /partners/ that can never be a partner's slug. */
const PARTNER_RESERVED_SLUGS = ['dashboard', 'lib'];

/** The badge colours a partner can have, each a .pk-badge-{colour} class in partners/style.css. */
const PARTNER_BADGE_COLORS = ['emerald', 'orange', 'blue', 'purple', 'red', 'slate'];

/** Whether a slug can name a partner page. */
function partner_slug_valid(string $slug): bool
{
    return preg_match('/^[a-z0-9](?:[a-z0-9-]{0,48}[a-z0-9])?$/', $slug) === 1 && !in_array($slug, PARTNER_RESERVED_SLUGS, true);
}

/** A partner in this environment by its slug; only a live one unless $liveOnly is false. */
function partner_by_slug(PDO $pdo, string $slug, bool $liveOnly = true): ?array
{
    if (!partner_slug_valid($slug)) {
        return null;
    }
    $stmt = $pdo->prepare('SELECT * FROM partners WHERE slug = ? AND environment = ?' . ($liveOnly ? " AND status = 'live'" : '') . ' LIMIT 1');
    $stmt->execute([$slug, current_environment()]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

function partner_by_id(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM partners WHERE id = ? AND environment = ? LIMIT 1');
    $stmt->execute([$id, current_environment()]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

/** Every partner an account is linked to in this environment, by name. */
function partners_for_user(PDO $pdo, int $userId): array
{
    $stmt = $pdo->prepare("
        SELECT p.* FROM partners p
        JOIN partner_users pu ON pu.partner_id = p.id
        WHERE pu.user_id = ? AND p.environment = ? AND p.status <> 'ended'
        ORDER BY p.name
    ");
    $stmt->execute([$userId, current_environment()]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/** The partner a dashboard page shows for an account: the one asked for in ?partner= when the account is linked to it, otherwise its first. */
function partner_for_user(PDO $pdo, int $userId, ?int $partnerId = null): ?array
{
    $partners = partners_for_user($pdo, $userId);
    foreach ($partners as $partner) {
        if ($partnerId !== null && (int) $partner['id'] === $partnerId) {
            return $partner;
        }
    }
    return $partners[0] ?? null;
}

/** The letters in a partner's badge: its own badge text, or the initials of its name. */
function partner_badge_text(array $partner): string
{
    $text = trim((string) ($partner['badge_text'] ?? ''));
    if ($text !== '') {
        return mb_substr($text, 0, 4);
    }
    $initials = '';
    foreach (preg_split('/\s+/', (string) $partner['name']) as $word) {
        if ($word !== '' && !in_array(strtolower($word), ['of', 'the', 'and', 'for', '&'], true)) {
            $initials .= mb_strtoupper(mb_substr($word, 0, 1));
        }
    }
    return mb_substr($initials, 0, 4);
}

function partner_badge_color(array $partner): string
{
    return in_array($partner['badge_color'] ?? '', PARTNER_BADGE_COLORS, true) ? $partner['badge_color'] : 'emerald';
}

/** The badge as HTML; $size is '' or 'sm'. */
function partner_badge_html(array $partner, string $size = ''): string
{
    $text = partner_badge_text($partner);
    $class = 'pk-badge pk-badge-' . partner_badge_color($partner) . ($size !== '' ? ' pk-badge-' . $size : '') . (mb_strlen($text) > 3 ? ' pk-badge-long' : '');
    return '<span class="' . $class . '" aria-hidden="true">' . htmlspecialchars($text) . '</span>';
}

/** The address of a partner's members' page. */
function partner_page_url(array $partner): string
{
    return site_url('partners/' . $partner['slug'] . '/');
}

/** The ?source= link a partner shares in newsletters and posts. */
function partner_tracking_url(array $partner): string
{
    return site_url('?source=' . rawurlencode((string) $partner['source_code']));
}

/** A link shown without its scheme, as the dashboard writes "argorobots.com/partners/pba/". */
function partner_display_url(string $url): string
{
    return preg_replace('#^https?://(www\.)?#', '', $url);
}

/** The email domains a partner's domain check accepts, lowercased, without @. */
function partner_email_domains(array $partner): array
{
    $domains = preg_split('/[\s,;]+/', strtolower((string) ($partner['email_domains'] ?? '')));
    return array_values(array_filter(array_map(fn($d) => ltrim(trim($d), '@'), $domains)));
}

function partner_normalise_email(string $email): string
{
    return strtolower(trim($email));
}

/** A membership number as it is compared: without spaces or a leading #, in capitals. */
function partner_normalise_number(string $number): string
{
    return strtoupper(ltrim(preg_replace('/\s+/', '', $number), '#'));
}

/** A keyed hash of a member's email or membership number, so a list is matched without being readable; $kind is 'email' or 'number'. */
function partner_member_hash(int $partnerId, string $kind, string $value): string
{
    $raw = trim($_ENV['PORTAL_ENCRYPTION_KEY'] ?? '');
    $key = @hex2bin($raw);
    if ($key === false || strlen($key) !== 32) {
        throw new RuntimeException('PORTAL_ENCRYPTION_KEY must be a 64-character hex string (256 bits).');
    }
    $normalised = $kind === 'email' ? partner_normalise_email($value) : partner_normalise_number($value);
    return hash_hmac('sha256', $partnerId . '|' . $kind . '|' . $normalised, hash_hmac('sha256', 'partner-members', $key, true));
}

/** Whether a membership number is one the claim form accepts. */
function partner_number_valid(string $number): bool
{
    return preg_match('/^[A-Z0-9][A-Z0-9\/._-]{0,39}$/', partner_normalise_number($number)) === 1;
}

/**
 * Checks a claim against a partner's member checks, any one of which is enough.
 * Returns ['matched_by' => 'list_email'|'list_number'|'domain'|'number', 'member' => list row or null], or null when no check passes.
 */
function partner_match_member(PDO $pdo, array $partner, string $email, string $number): ?array
{
    $partnerId = (int) $partner['id'];
    $number = partner_normalise_number($number);
    if ((int) $partner['check_list'] === 1) {
        $stmt = $pdo->prepare('SELECT * FROM partner_members WHERE partner_id = ? AND email_hash = ? LIMIT 1');
        $stmt->execute([$partnerId, partner_member_hash($partnerId, 'email', $email)]);
        $member = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($member !== false) {
            return ['matched_by' => 'list_email', 'member' => $member];
        }
        if ($number !== '') {
            $stmt = $pdo->prepare('SELECT * FROM partner_members WHERE partner_id = ? AND number_hash = ? LIMIT 1');
            $stmt->execute([$partnerId, partner_member_hash($partnerId, 'number', $number)]);
            $member = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($member !== false) {
                return ['matched_by' => 'list_number', 'member' => $member];
            }
        }
    }
    if ((int) $partner['check_domain'] === 1) {
        $domain = substr(strrchr(partner_normalise_email($email), '@') ?: '', 1);
        if ($domain !== '' && in_array($domain, partner_email_domains($partner), true)) {
            return ['matched_by' => 'domain', 'member' => null];
        }
    }
    // With a member list the number is matched against the list, so any number is accepted on its own only when there is no list.
    if ((int) $partner['check_number'] === 1 && (int) $partner['check_list'] === 0 && $number !== '' && partner_number_valid($number)) {
        return ['matched_by' => 'number', 'member' => null];
    }
    return null;
}

/** A claim of a partner's offer by the email it was made with. */
function partner_claim_by_email(PDO $pdo, int $partnerId, string $email): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM partner_claims WHERE partner_id = ? AND email_hash = ? LIMIT 1');
    $stmt->execute([$partnerId, partner_member_hash($partnerId, 'email', $email)]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

function partner_claim_by_id(PDO $pdo, int $claimId): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM partner_claims WHERE id = ? AND environment = ? LIMIT 1');
    $stmt->execute([$claimId, current_environment()]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

/** The Stripe subscription an email pays for Premium through and that still renews, which a claim turns into 12 free months instead of a key. */
function partner_paying_subscription(PDO $pdo, string $email): ?array
{
    $stmt = $pdo->prepare("
        SELECT * FROM premium_subscriptions
        WHERE email = ? AND environment = ? AND payment_method = 'stripe' AND stripe_subscription_id IS NOT NULL
            AND auto_renew = 1 AND status = 'active' AND end_date > NOW()
        ORDER BY created_at DESC LIMIT 1
    ");
    $stmt->execute([partner_normalise_email($email), current_environment()]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

/**
 * Claims a partner's free year for a member and sends it.
 * Returns ['status' => ..., 'claim' => row or null], where status is:
 * - 'sent': a key went to the email;
 * - 'credited': the email already pays, and its next 12 months are free;
 * - 'credit_pending': the email already pays, and Stripe could not take the free months yet, so the admin page retries;
 * - 'already': this email has claimed before, and the claim is returned so its key can be sent again;
 * - 'number_used': another email has claimed with this membership number or this list entry;
 * - 'not_found': no member check passed;
 * - 'invalid': the email or membership number can't be used.
 */
function partner_claim(PDO $pdo, array $partner, string $email, string $number, string $ip): array
{
    $email = partner_normalise_email($email);
    $number = trim($number);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100 || ($number !== '' && !partner_number_valid($number))) {
        return ['status' => 'invalid', 'claim' => null];
    }
    $partnerId = (int) $partner['id'];

    $existing = partner_claim_by_email($pdo, $partnerId, $email);
    if ($existing !== null) {
        return ['status' => 'already', 'claim' => $existing];
    }
    $match = partner_match_member($pdo, $partner, $email, $number);
    if ($match === null) {
        return ['status' => 'not_found', 'claim' => null];
    }

    $member = $match['member'];
    $numberHash = $number !== '' ? partner_member_hash($partnerId, 'number', $number) : ($member['number_hash'] ?? null);
    $listEmailHash = $member['email_hash'] ?? null;
    $stmt = $pdo->prepare('SELECT 1 FROM partner_claims WHERE partner_id = ? AND (number_hash = ? OR list_email_hash = ?) LIMIT 1');
    $stmt->execute([$partnerId, $numberHash ?? '', $listEmailHash ?? '']);
    if (($numberHash !== null || $listEmailHash !== null) && $stmt->fetchColumn()) {
        return ['status' => 'number_used', 'claim' => null];
    }

    $months = max(1, (int) $partner['offer_months']);
    $paying = partner_paying_subscription($pdo, $email);
    $key = $paying === null ? generate_license_key('premium') : null;
    $numberEnc = $number !== '' ? portal_encrypt(partner_normalise_number($number)) : ($member['number_enc'] ?? null);

    try {
        $pdo->beginTransaction();
        if ($key !== null) {
            $pdo->prepare('INSERT INTO premium_subscription_keys (subscription_key, email, duration_months, plan_tier, notes) VALUES (?, ?, ?, ?, ?)')
                ->execute([$key, $email, $months, premium_plan_tier($partner['plan_tier']), 'Partner: ' . $partner['name']]);
        }
        $pdo->prepare("
            INSERT INTO partner_claims (partner_id, email, email_hash, list_email_hash, number_hash, number_enc, matched_by, subscription_key,
                premium_subscription_id, free_year_status, sent_count, last_sent_at, ip_address, environment, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ")->execute([
            $partnerId, $email, partner_member_hash($partnerId, 'email', $email), $listEmailHash, $numberHash, $numberEnc, $match['matched_by'], $key,
            $paying['subscription_id'] ?? null, $key !== null ? 'key_sent' : 'credit_pending', $key !== null ? 1 : 0, $key !== null ? date('Y-m-d H:i:s') : null,
            mb_substr($ip, 0, 45), current_environment(),
        ]);
        $claimId = (int) $pdo->lastInsertId();
        $pdo->commit();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        // A second request for the same email or number got its row in first.
        if ($e->getCode() === '23000') {
            $existing = partner_claim_by_email($pdo, $partnerId, $email);
            return $existing !== null ? ['status' => 'already', 'claim' => $existing] : ['status' => 'number_used', 'claim' => null];
        }
        throw $e;
    }

    if ($key !== null) {
        [$subject, $html] = partner_claim_key_email($partner, $key, $months);
        if (!partner_mail($email, $subject, $html)) {
            error_log("partners: the key email for claim $claimId did not send");
        }
        return ['status' => 'sent', 'claim' => partner_claim_by_id($pdo, $claimId)];
    }

    $credited = partner_apply_credit($pdo, $partner, $claimId);
    return ['status' => $credited ? 'credited' : 'credit_pending', 'claim' => partner_claim_by_id($pdo, $claimId)];
}

/** Gives a claim's paying member their 12 free months on Stripe and emails them; false leaves the claim pending for the admin page to retry. */
function partner_apply_credit(PDO $pdo, array $partner, int $claimId): bool
{
    $claim = partner_claim_by_id($pdo, $claimId);
    if ($claim === null || $claim['free_year_status'] !== 'credit_pending') {
        return false;
    }
    $stmt = $pdo->prepare('SELECT * FROM premium_subscriptions WHERE subscription_id = ? AND environment = ? LIMIT 1');
    $stmt->execute([$claim['premium_subscription_id'], current_environment()]);
    $subscription = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($subscription === false || empty($subscription['stripe_subscription_id'])) {
        return false;
    }
    try {
        checkout_discount_free_year($subscription['stripe_subscription_id'], (int) $partner['id']);
    } catch (PremiumStripeUnavailable $e) {
        error_log("partners: Stripe refused the free year for claim $claimId: " . $e->getMessage());
        return false;
    }
    $months = max(1, (int) $partner['offer_months']);
    $pdo->prepare("UPDATE partner_claims SET free_year_status = 'credit_applied', free_year_ends_at = NOW() + INTERVAL ? MONTH, sent_count = sent_count + 1, last_sent_at = NOW() WHERE id = ?")
        ->execute([$months, $claimId]);
    [$subject, $html] = partner_credit_email($partner, date('j F Y', strtotime("+$months months")));
    if (!partner_mail($claim['email'], $subject, $html)) {
        error_log("partners: the free year email for claim $claimId did not send");
    }
    return true;
}

/** Sends a claim's key again to the email it was claimed with; false when the claim has no key to send. */
function partner_resend_claim(PDO $pdo, array $partner, array $claim): bool
{
    if ($claim['subscription_key'] === null || (int) $claim['partner_id'] !== (int) $partner['id']) {
        return false;
    }
    [$subject, $html] = partner_claim_key_email($partner, $claim['subscription_key'], max(1, (int) $partner['offer_months']));
    if (!partner_mail($claim['email'], $subject, $html)) {
        return false;
    }
    $pdo->prepare('UPDATE partner_claims SET sent_count = sent_count + 1, last_sent_at = NOW() WHERE id = ?')->execute([$claim['id']]);
    return true;
}

/** The email a key went to with all but its first letter and its domain hidden, such as "d•••@prairiebookkeepers.ca". */
function partner_mask_email(string $email): string
{
    [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');
    return mb_substr($local, 0, 1) . str_repeat("\u{2022}", 3) . '@' . $domain;
}

/** A claim's membership number for the partner's own screens, or '' when it was claimed without one. */
function partner_claim_number(array $claim): string
{
    if (empty($claim['number_enc'])) {
        return '';
    }
    try {
        return portal_decrypt($claim['number_enc']);
    } catch (Throwable $e) {
        error_log('partners: could not read a membership number: ' . $e->getMessage());
        return '';
    }
}

/**
 * A claim's state as the partner sees it: ['key' => 'key_sent'|'in_use', 'label' => ..., 'ends' => ...].
 * A key's free year starts when the member enters it, so its end is known only once it is in use.
 */
function partner_claim_state(array $claim): array
{
    // A member who already pays reads the same as one using a key, so the partner never learns who pays.
    if ($claim['free_year_status'] === 'credit_applied') {
        return ['key' => 'in_use', 'label' => 'In use', 'ends' => $claim['free_year_ends_at']];
    }
    if ($claim['free_year_status'] === 'credit_pending') {
        return ['key' => 'key_sent', 'label' => 'Being set up', 'ends' => null];
    }
    if (!empty($claim['redeemed_at'])) {
        return ['key' => 'in_use', 'label' => 'In use', 'ends' => $claim['key_ends_at'] ?? null];
    }
    return ['key' => 'key_sent', 'label' => 'Key sent', 'ends' => null];
}

/** A partner's claims, newest first, with when each key was entered and when its year ends. */
function partner_claims(PDO $pdo, array $partner, int $limit = 0, int $offset = 0): array
{
    $sql = "
        SELECT c.*, k.redeemed_at, s.end_date AS key_ends_at
        FROM partner_claims c
        LEFT JOIN premium_subscription_keys k ON k.subscription_key = c.subscription_key
        LEFT JOIN premium_subscriptions s ON s.subscription_id = k.subscription_id
        WHERE c.partner_id = ? AND c.environment = ?
        ORDER BY c.created_at DESC, c.id DESC
    ";
    if ($limit > 0) {
        $sql .= ' LIMIT ' . (int) $limit . ' OFFSET ' . max(0, (int) $offset);
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute([(int) $partner['id'], current_environment()]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * The dates on which a partner's members began paying: a member who claimed a key and then subscribed, a member who already paid once their free year ends, and a buyer who used the partner's code once their free months end.
 * Only members still on paid Premium count when $nowOnly is true.
 * @return list<string> one datetime per paying member
 */
function partner_paying_dates(PDO $pdo, array $partner, bool $nowOnly = false): array
{
    $env = current_environment();
    $entitled = premium_entitled_sql('s.');
    $now = $nowOnly ? " AND $entitled" : '';
    $dates = [];

    $stmt = $pdo->prepare("
        SELECT MIN(s.created_at) FROM partner_claims c
        JOIN premium_subscriptions s ON s.email = c.email AND s.environment = c.environment AND s.payment_method = 'stripe' AND s.created_at > c.created_at
        WHERE c.partner_id = ? AND c.environment = ? AND c.free_year_status = 'key_sent' $now
        GROUP BY c.id
    ");
    $stmt->execute([(int) $partner['id'], $env]);
    $dates = array_merge($dates, $stmt->fetchAll(PDO::FETCH_COLUMN));

    $stmt = $pdo->prepare("
        SELECT c.free_year_ends_at FROM partner_claims c
        JOIN premium_subscriptions s ON s.subscription_id = c.premium_subscription_id AND s.environment = c.environment
        WHERE c.partner_id = ? AND c.environment = ? AND c.free_year_status = 'credit_applied' AND c.free_year_ends_at <= NOW()" . ($nowOnly ? " AND $entitled" : '') . '
    ');
    $stmt->execute([(int) $partner['id'], $env]);
    $dates = array_merge($dates, $stmt->fetchAll(PDO::FETCH_COLUMN));

    $stmt = $pdo->prepare("
        SELECT MIN(u.first_payment_at) FROM checkout_discount_uses u
        JOIN checkout_discounts d ON d.id = u.discount_id
        JOIN premium_subscriptions s ON s.user_id = u.user_id AND s.environment = u.environment AND s.payment_method = 'stripe'
            AND s.created_at >= u.created_at AND s.created_at < u.created_at + INTERVAL 1 DAY
        WHERE d.partner_id = ? AND u.environment = ? AND u.first_payment_at <= NOW() $now
        GROUP BY u.user_id
    ");
    $stmt->execute([(int) $partner['id'], $env]);
    return array_merge($dates, $stmt->fetchAll(PDO::FETCH_COLUMN));
}

/** The day a partner's figures count from: its launch, or the day it was added. */
function partner_since(array $partner): string
{
    return (string) ($partner['launched_at'] ?: $partner['created_at']);
}

/**
 * A partner's figures between two datetimes, or since launch when both are null:
 * visits, claimed, installed (keys entered, and free years on a paid subscription) and paying (members who began paying in the period).
 */
function partner_figures(PDO $pdo, array $partner, ?string $from = null, ?string $to = null): array
{
    $from ??= '1970-01-01 00:00:00';
    $to ??= '9999-12-31 23:59:59';
    $env = current_environment();
    $id = (int) $partner['id'];

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM referral_visits WHERE source_code = ? AND visited_at >= ? AND visited_at < ? AND visited_at >= ?');
    $stmt->execute([$partner['source_code'], $from, $to, partner_since($partner)]);
    $visits = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM partner_claims WHERE partner_id = ? AND environment = ? AND created_at >= ? AND created_at < ?');
    $stmt->execute([$id, $env, $from, $to]);
    $claimed = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM partner_claims c
        LEFT JOIN premium_subscription_keys k ON k.subscription_key = c.subscription_key
        WHERE c.partner_id = ? AND c.environment = ?
            AND ((k.redeemed_at >= ? AND k.redeemed_at < ?) OR (c.free_year_status = 'credit_applied' AND c.created_at >= ? AND c.created_at < ?))
    ");
    $stmt->execute([$id, $env, $from, $to, $from, $to]);
    $installed = (int) $stmt->fetchColumn();

    $paying = count(array_filter(partner_paying_dates($pdo, $partner), fn($date) => $date >= $from && $date < $to));

    return ['visits' => $visits, 'claimed' => $claimed, 'installed' => $installed, 'paying' => $paying];
}

/** How many members are on a partner's list. */
function partner_member_count(PDO $pdo, array $partner): int
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM partner_members WHERE partner_id = ?');
    $stmt->execute([(int) $partner['id']]);
    return (int) $stmt->fetchColumn();
}

/** The overview's four counts: claimed with the list it is a share of, installed, paying now and visits since launch. */
function partner_stats(PDO $pdo, array $partner): array
{
    $totals = partner_figures($pdo, $partner);
    $members = partner_member_count($pdo, $partner);
    $paying = partner_paying_dates($pdo, $partner, true);
    $stmt = $pdo->prepare("SELECT MIN(free_year_ends_at) FROM partner_claims WHERE partner_id = ? AND environment = ? AND free_year_status = 'credit_applied' AND free_year_ends_at > NOW()");
    $stmt->execute([(int) $partner['id'], current_environment()]);
    $firstFreeYearEnd = $stmt->fetchColumn() ?: null;
    $stmt = $pdo->prepare('
        SELECT MIN(k.redeemed_at) FROM partner_claims c JOIN premium_subscription_keys k ON k.subscription_key = c.subscription_key
        WHERE c.partner_id = ? AND c.environment = ? AND k.redeemed_at IS NOT NULL
    ');
    $stmt->execute([(int) $partner['id'], current_environment()]);
    $firstKeyIn = $stmt->fetchColumn();
    $firstKeyEnd = $firstKeyIn ? date('Y-m-d H:i:s', strtotime($firstKeyIn . ' +' . max(1, (int) $partner['offer_months']) . ' months')) : null;
    $ends = array_filter([$firstFreeYearEnd, $firstKeyEnd]);
    return [
        'claimed' => $totals['claimed'],
        'members' => $members,
        'share' => $members > 0 ? $totals['claimed'] / $members * 100 : null,
        'installed' => $totals['installed'],
        'paying' => count($paying),
        'free_years_end_from' => $ends === [] ? null : min($ends),
        'visits' => $totals['visits'],
        'since' => partner_since($partner),
    ];
}

/** One row per calendar month since launch, newest first, each with its figures; the month under way is marked finished = false. */
function partner_monthly_rows(PDO $pdo, array $partner): array
{
    $rows = [];
    $month = new DateTimeImmutable(date('Y-m-01', strtotime(partner_since($partner))));
    $thisMonth = new DateTimeImmutable(date('Y-m-01'));
    while ($month <= $thisMonth) {
        $next = $month->modify('+1 month');
        $rows[] = ['month' => $month->format('Y-m'), 'label' => $month->format('F Y'), 'finished' => $next <= $thisMonth]
            + partner_figures($pdo, $partner, $month->format('Y-m-d 00:00:00'), $next->format('Y-m-d 00:00:00'));
        $month = $next;
    }
    return array_reverse($rows);
}
