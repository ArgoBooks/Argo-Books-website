<?php
// Refer a friend: a copy of the app, or a Premium account, has a link at /f/ that gives a friend their first month of Premium free, and earns the sharer a free month for each friend who has paid for a full month.

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/env_helper.php';
require_once __DIR__ . '/premium_entitlement.php';
require_once __DIR__ . '/license_functions.php';
require_once __DIR__ . '/community/affiliate/affiliate_functions.php';

/** The cookie that remembers which friend's link a visitor came through, since signing in starts a new session. */
const REFER_COOKIE = 'argo_friend';

/** Letters and digits a link code is made of, leaving out the ones that are easy to misread. */
const REFER_CODE_CHARS = 'abcdefghjkmnpqrstuvwxyz23456789';

const REFER_CODE_LENGTH = 6;

/** The referral source every friend's link counts under on the referral admin page. */
const REFER_SOURCE_CODE = 'loop-refer-a-friend';

/** A new random link code; $exists says whether a code is already taken. */
function refer_generate_code(?callable $exists = null): string
{
    $exists ??= fn(string $code): bool => false;
    for ($attempt = 0; $attempt < 20; $attempt++) {
        $code = '';
        for ($i = 0; $i < REFER_CODE_LENGTH; $i++) {
            $code .= REFER_CODE_CHARS[random_int(0, strlen(REFER_CODE_CHARS) - 1)];
        }
        if (!$exists($code)) {
            return $code;
        }
    }
    throw new RuntimeException('No free Refer a friend code after 20 tries');
}

/** A code as typed or pasted, in lower case, or null when it can't be one. */
function refer_normalize_code(?string $raw): ?string
{
    $code = strtolower(trim((string) $raw));
    return preg_match('/^[a-z0-9]{' . REFER_CODE_LENGTH . '}$/', $code) ? $code : null;
}

/** The link as people see and paste it, such as argorobots.com/f/k7q2mx. */
function refer_display_link(string $code): string
{
    $host = (string) (parse_url(site_url(), PHP_URL_HOST) ?: 'argorobots.com');
    return $host . '/f/' . $code;
}

function refer_full_url(string $code): string
{
    return site_url('f/' . $code);
}

function refer_terms_url(): string
{
    return site_url('legal/referral-terms.php');
}

function refer_link_by_id(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM refer_links WHERE id = ? AND environment = ?');
    $stmt->execute([$id, current_environment()]);
    $link = $stmt->fetch(PDO::FETCH_ASSOC);
    return $link === false ? null : refer_follow_merge($pdo, $link);
}

/** The link a code opens; a link folded into its owner's account link opens that one. */
function refer_link_by_code(PDO $pdo, ?string $code): ?array
{
    $code = refer_normalize_code($code);
    if ($code === null) {
        return null;
    }
    $stmt = $pdo->prepare('SELECT * FROM refer_links WHERE code = ? AND environment = ?');
    $stmt->execute([$code, current_environment()]);
    $link = $stmt->fetch(PDO::FETCH_ASSOC);
    return $link === false ? null : refer_follow_merge($pdo, $link);
}

function refer_follow_merge(PDO $pdo, array $link): array
{
    for ($hop = 0; $hop < 5 && !empty($link['merged_into_id']); $hop++) {
        $stmt = $pdo->prepare('SELECT * FROM refer_links WHERE id = ? AND environment = ?');
        $stmt->execute([(int) $link['merged_into_id'], current_environment()]);
        $next = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($next === false) {
            break;
        }
        $link = $next;
    }
    return $link;
}

/** The account's own link, or null when its owner has never opened Refer a friend in the app with Premium. */
function refer_link_for_user(PDO $pdo, int $userId): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM refer_links WHERE user_id = ? AND environment = ? AND merged_into_id IS NULL');
    $stmt->execute([$userId, current_environment()]);
    $link = $stmt->fetch(PDO::FETCH_ASSOC);
    return $link === false ? null : $link;
}

/** The ids of a link and of every link folded into it, whose friends all count for it. */
function refer_link_family(PDO $pdo, array $link): array
{
    $stmt = $pdo->prepare('SELECT id FROM refer_links WHERE merged_into_id = ? AND environment = ?');
    $stmt->execute([(int) $link['id'], current_environment()]);
    return array_merge([(int) $link['id']], array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN)));
}

function refer_create_link(PDO $pdo, ?string $deviceHash, ?int $userId, ?string $subscriptionId): array
{
    for ($attempt = 0; $attempt < 5; $attempt++) {
        $code = refer_generate_code(function (string $code) use ($pdo): bool {
            $stmt = $pdo->prepare('SELECT 1 FROM refer_links WHERE code = ?');
            $stmt->execute([$code]);
            return (bool) $stmt->fetchColumn();
        });
        try {
            $pdo->prepare(
                'INSERT INTO refer_links (code, device_hash, user_id, subscription_id, environment) VALUES (?, ?, ?, ?, ?)'
            )->execute([$code, $deviceHash, $userId, $subscriptionId, current_environment()]);
            return refer_link_by_id($pdo, (int) $pdo->lastInsertId());
        } catch (PDOException $e) {
            if ($e->getCode() !== '23000') {
                throw $e;
            }
            // Two requests from one computer can race to make its link, and the one that lost uses the winner's.
            $existing = refer_existing_link($pdo, $deviceHash, $userId);
            if ($existing !== null) {
                return $existing;
            }
        }
    }
    throw new RuntimeException('Could not save a Refer a friend link');
}

function refer_existing_link(PDO $pdo, ?string $deviceHash, ?int $userId): ?array
{
    if ($userId !== null) {
        $link = refer_link_for_user($pdo, $userId);
        if ($link !== null) {
            return $link;
        }
    }
    if ($deviceHash === null) {
        return null;
    }
    $stmt = $pdo->prepare('SELECT * FROM refer_links WHERE device_hash = ? AND environment = ?');
    $stmt->execute([$deviceHash, current_environment()]);
    $link = $stmt->fetch(PDO::FETCH_ASSOC);
    return $link === false ? null : $link;
}

/** The account and subscription a licence key held by this computer belongs to, as [user id, subscription id]; nulls when the key is unknown, held by another computer, or is the key for free months. */
function refer_license_owner(PDO $pdo, ?string $licenseKey, string $deviceId): array
{
    if ($licenseKey === null || $licenseKey === '') {
        return [null, null];
    }
    $stmt = $pdo->prepare(
        'SELECT k.device_id, s.subscription_id, s.user_id, s.payment_method
           FROM premium_subscription_keys k
           JOIN premium_subscriptions s ON s.subscription_id = k.subscription_id
          WHERE k.subscription_key = ? AND k.disabled_at IS NULL AND s.environment = ?'
    );
    $stmt->execute([$licenseKey, current_environment()]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($row === false || $row['device_id'] !== $deviceId || $row['payment_method'] === 'referral') {
        return [null, null];
    }
    return [$row['user_id'] !== null ? (int) $row['user_id'] : null, (string) $row['subscription_id']];
}

/** The link for a copy of the app: its computer's own until it has Premium from an account, then the account's, which takes over the friends of the computer's link. */
function refer_link_for_app(PDO $pdo, string $deviceId, ?string $licenseKey): array
{
    $deviceHash = hash('sha256', $deviceId);
    [$userId, $subscriptionId] = refer_license_owner($pdo, $licenseKey, $deviceId);

    $stmt = $pdo->prepare('SELECT * FROM refer_links WHERE device_hash = ? AND environment = ?');
    $stmt->execute([$deviceHash, current_environment()]);
    $deviceLink = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

    if ($userId === null) {
        if ($deviceLink === null) {
            return refer_create_link($pdo, $deviceHash, null, $subscriptionId);
        }
        if ($subscriptionId !== null && empty($deviceLink['merged_into_id'])) {
            $pdo->prepare('UPDATE refer_links SET subscription_id = ? WHERE id = ?')->execute([$subscriptionId, $deviceLink['id']]);
        }
        return refer_link_by_id($pdo, (int) $deviceLink['id']);
    }

    $userLink = refer_link_for_user($pdo, $userId);
    if ($userLink === null && $deviceLink !== null && $deviceLink['user_id'] === null && empty($deviceLink['merged_into_id'])) {
        $pdo->prepare('UPDATE refer_links SET user_id = ?, subscription_id = ? WHERE id = ?')
            ->execute([$userId, $subscriptionId, $deviceLink['id']]);
        return refer_link_by_id($pdo, (int) $deviceLink['id']);
    }
    if ($userLink === null) {
        // This computer's link belongs to someone else's account, so the account gets a link of its own.
        return refer_create_link($pdo, $deviceLink === null ? $deviceHash : null, $userId, $subscriptionId);
    }

    $pdo->prepare('UPDATE refer_links SET subscription_id = ?, device_hash = COALESCE(device_hash, ?) WHERE id = ?')
        ->execute([$subscriptionId, $deviceLink === null ? $deviceHash : null, $userLink['id']]);
    if ($deviceLink !== null && (int) $deviceLink['id'] !== (int) $userLink['id']
        && $deviceLink['user_id'] === null && empty($deviceLink['merged_into_id'])) {
        refer_merge_link($pdo, $deviceLink, $userLink);
    }
    return refer_link_by_id($pdo, (int) $userLink['id']);
}

/** Folds a computer's link into its owner's account link: its friends count for the account, and its code keeps working. */
function refer_merge_link(PDO $pdo, array $from, array $into): void
{
    $pdo->beginTransaction();
    try {
        $pdo->prepare('UPDATE refer_friends SET link_id = ? WHERE link_id = ?')->execute([$into['id'], $from['id']]);
        $pdo->prepare('UPDATE refer_links SET merged_into_id = ? WHERE id = ? AND merged_into_id IS NULL')->execute([$into['id'], $from['id']]);
        if (!empty($from['free_subscription_id'])) {
            $pdo->prepare('UPDATE refer_links SET free_subscription_id = COALESCE(free_subscription_id, ?) WHERE id = ?')
                ->execute([$from['free_subscription_id'], $into['id']]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/** The friend's code this browser came through: the session's, else the cookie's. */
function refer_browser_code(): ?string
{
    return refer_normalize_code($_SESSION['refer_code'] ?? null) ?? refer_normalize_code($_COOKIE[REFER_COOKIE] ?? null);
}

/** Whether an account has had Premium before, which rules out the friend's free month. */
function refer_had_premium(PDO $pdo, int $userId): bool
{
    $stmt = $pdo->prepare('SELECT 1 FROM premium_subscriptions WHERE user_id = ? AND environment = ? LIMIT 1');
    $stmt->execute([$userId, current_environment()]);
    return (bool) $stmt->fetchColumn();
}

/** The link a friend's free month comes through, or null when there is none for this buyer: no link, their own link, or Premium before. */
function refer_offer_link(PDO $pdo, ?int $userId, ?string $code): ?array
{
    $link = refer_link_by_code($pdo, $code);
    if ($link === null) {
        return null;
    }
    if ($userId !== null && $userId > 0) {
        if ($link['user_id'] !== null && (int) $link['user_id'] === $userId) {
            return null;
        }
        if (refer_had_premium($pdo, $userId)) {
            return null;
        }
    }
    return $link;
}

/** Free days a friend's link gives this browser's visitor now, for the site-wide bar; 0 without one. */
function refer_offer_days(): int
{
    global $pdo;
    if (!$pdo instanceof PDO) {
        return 0;
    }
    $userId = (int) ($_SESSION['user_id'] ?? 0);
    try {
        return refer_offer_link($pdo, $userId ?: null, refer_browser_code()) !== null ? affiliate_customer_trial_days() : 0;
    } catch (PDOException $e) {
        error_log('refer: offer check failed: ' . $e->getMessage());
        return 0;
    }
}

/** The link and free days a checkout gives through a friend's link, or null when none applies; $attribution may carry refer_code, else the browser's is used. */
function refer_checkout_offer(PDO $pdo, int $userId, array $attribution): ?array
{
    $days = affiliate_customer_trial_days();
    if ($days <= 0) {
        return null;
    }
    $code = ($attribution['refer_code'] ?? '') !== '' ? (string) $attribution['refer_code'] : refer_browser_code();
    $link = refer_offer_link($pdo, $userId, $code);
    return $link === null ? null : ['link_id' => (int) $link['id'], 'days' => $days];
}

/** Records a friend who started their free month through a link, once, from the checkout's metadata. */
function refer_record_join(PDO $pdo, array $row, array $meta): void
{
    $linkId = (int) ($meta['argo_refer_link'] ?? 0);
    $link = $linkId > 0 ? refer_link_by_id($pdo, $linkId) : null;
    if ($link === null) {
        return;
    }
    $pdo->prepare(
        'INSERT IGNORE INTO refer_friends (link_id, friend_subscription_id, friend_user_id, joined_at, free_month_ends_at, environment)
         VALUES (?, ?, ?, NOW(), ?, ?)'
    )->execute([
        $link['id'], $row['subscription_id'], $row['user_id'] !== null ? (int) $row['user_id'] : null, $row['end_date'], current_environment(),
    ]);
}

/** SQL for a friend's first payment that went through and was not refunded, given the alias of refer_friends. */
function refer_first_paid_sql(string $alias = 'f'): string
{
    return "(SELECT MIN(p.created_at) FROM premium_subscription_payments p
              WHERE p.subscription_id = {$alias}.friend_subscription_id AND p.environment = {$alias}.environment
                AND p.status = 'completed' AND (p.amount > 0 OR p.charged_amount > 0))";
}

/** Whether a friend is really the sharer: the same account, or a key used on the sharer's own computer. */
function refer_is_self(PDO $pdo, array $link, array $friend): bool
{
    if ($friend['friend_user_id'] !== null && $link['user_id'] !== null && (int) $friend['friend_user_id'] === (int) $link['user_id']) {
        return true;
    }
    $stmt = $pdo->prepare('SELECT device_id FROM premium_subscription_keys WHERE subscription_key = ?');
    $stmt->execute([$friend['friend_subscription_id']]);
    $deviceId = $stmt->fetchColumn();
    if (!is_string($deviceId) || $deviceId === '') {
        return false;
    }
    $family = refer_link_family($pdo, $link);
    $in = implode(',', array_fill(0, count($family), '?'));
    $stmt = $pdo->prepare("SELECT 1 FROM refer_links WHERE id IN ($in) AND device_hash = ? LIMIT 1");
    $stmt->execute([...$family, hash('sha256', $deviceId)]);
    return (bool) $stmt->fetchColumn();
}

/** Marks a free month earned for every friend whose first payment has gone the hold period without a refund, and refuses it for a friend who is the sharer; returns the counts. */
function refer_earn_months(PDO $pdo, ?int $holdDays = null): array
{
    $holdDays ??= affiliate_hold_days();
    $stmt = $pdo->prepare(
        'SELECT * FROM (
            SELECT f.*, ' . refer_first_paid_sql('f') . ' AS first_paid_at
              FROM refer_friends f
             WHERE f.environment = ? AND f.earned_at IS NULL AND f.refused IS NULL
         ) due
         WHERE due.first_paid_at IS NOT NULL AND due.first_paid_at <= NOW() - INTERVAL ? DAY
         ORDER BY due.first_paid_at, due.id'
    );
    $stmt->execute([current_environment(), $holdDays]);

    $counts = ['earned' => 0, 'self' => 0];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $friend) {
        $link = refer_link_by_id($pdo, (int) $friend['link_id']);
        if ($link === null) {
            continue;
        }
        if (refer_is_self($pdo, $link, $friend)) {
            $pdo->prepare("UPDATE refer_friends SET refused = 'self' WHERE id = ? AND earned_at IS NULL")->execute([$friend['id']]);
            $counts['self']++;
            continue;
        }
        $update = $pdo->prepare('UPDATE refer_friends SET earned_at = NOW(), paid_at = ? WHERE id = ? AND earned_at IS NULL AND refused IS NULL');
        $update->execute([$friend['first_paid_at'], $friend['id']]);
        $counts['earned'] += $update->rowCount();
    }
    return $counts;
}

/** A timestamp moved on by whole calendar months, landing on the last day of a shorter month, in UTC. */
function refer_add_months(int $timestamp, int $months): int
{
    $date = (new DateTimeImmutable('@' . $timestamp))->setTimezone(new DateTimeZone('UTC'));
    $monthIndex = (int) $date->format('Y') * 12 + (int) $date->format('n') - 1 + $months;
    $year = intdiv($monthIndex, 12);
    $month = $monthIndex % 12 + 1;
    $lastDay = (int) (new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month), new DateTimeZone('UTC')))->format('t');
    return $date->setDate($year, $month, min((int) $date->format('j'), $lastDay))->getTimestamp();
}

/** When a Stripe subscription next charges: the end of its free days if it has some, else the end of its period. */
function refer_next_payment(array $subscription): int
{
    $periodEnd = (int) ($subscription['items']['data'][0]['current_period_end'] ?? 0);
    return max((int) ($subscription['trial_end'] ?? 0), $periodEnd);
}

/** Whether Stripe can move a subscription's next payment now: it is running, not set to end, and no plan change is waiting on it. */
function refer_stripe_can_move(array $subscription): bool
{
    return in_array($subscription['status'] ?? '', ['active', 'trialing'], true)
        && empty($subscription['cancel_at_period_end'])
        && empty($subscription['cancel_at'])
        && premium_stripe_id($subscription['schedule'] ?? '') === ''
        && refer_next_payment($subscription) > time();
}

/** The sharer's Premium as ['stripe' => the row of an auto-renewing Stripe subscription or null, 'other' => whether Premium of another kind is running]; the rows for free months don't count. */
function refer_sharer_premium(PDO $pdo, array $link): array
{
    $result = ['stripe' => null, 'other' => false];
    if ($link['user_id'] === null && empty($link['subscription_id'])) {
        return $result;
    }
    $stmt = $pdo->prepare(
        "SELECT *, " . premium_entitlement_columns() . " FROM premium_subscriptions
          WHERE environment = ? AND (user_id = ? OR subscription_id = ?) AND COALESCE(payment_method, '') <> 'referral'
          ORDER BY end_date DESC"
    );
    $stmt->execute([current_environment(), $link['user_id'], (string) ($link['subscription_id'] ?? '')]);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        if (!premium_subscription_entitled($row)) {
            continue;
        }
        if ($result['stripe'] === null && $row['payment_method'] === 'stripe' && $row['status'] === 'active'
            && (int) $row['auto_renew'] === 1 && !empty($row['stripe_subscription_id'])) {
            $result['stripe'] = $row;
        } else {
            $result['other'] = true;
        }
    }
    return $result;
}

/** Gives a link's waiting free months to its sharer: a paying sharer's next payment moves back, and a sharer on the Free plan gets Premium with no card, which needs this computer's id the first time. Returns stripe, free, waiting, busy or none. */
function refer_apply_months(PDO $pdo, array $link, ?string $deviceId = null): string
{
    $lockName = 'refer_apply_' . current_environment() . '_' . (int) $link['id'];
    $locked = $pdo->prepare('SELECT GET_LOCK(?, 0)');
    $locked->execute([$lockName]);
    if ((int) $locked->fetchColumn() !== 1) {
        return 'busy';
    }
    try {
        return refer_apply_months_locked($pdo, $link, $deviceId);
    } finally {
        $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lockName]);
    }
}

function refer_apply_months_locked(PDO $pdo, array $link, ?string $deviceId): string
{
    $link = refer_link_by_id($pdo, (int) $link['id']) ?? $link;
    $family = refer_link_family($pdo, $link);
    $in = implode(',', array_fill(0, count($family), '?'));
    $stmt = $pdo->prepare(
        "SELECT id, UNIX_TIMESTAMP(moved_from) AS moved_from_ts, UNIX_TIMESTAMP(moved_to) AS moved_to_ts
           FROM refer_friends
          WHERE link_id IN ($in) AND environment = ? AND earned_at IS NOT NULL AND refused IS NULL AND applied_at IS NULL
          ORDER BY earned_at, id"
    );
    $stmt->execute([...$family, current_environment()]);
    $months = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if ($months === []) {
        return 'none';
    }
    $ids = array_map(fn(array $m) => (int) $m['id'], $months);

    $premium = refer_sharer_premium($pdo, $link);
    if ($premium['stripe'] !== null) {
        return refer_apply_to_stripe($pdo, $premium['stripe'], $months) ? 'stripe' : 'waiting';
    }
    if ($premium['other']) {
        return 'waiting';
    }

    $count = count($ids);
    $freeId = (string) ($link['free_subscription_id'] ?? '');
    $free = null;
    if ($freeId !== '') {
        $stmt = $pdo->prepare('SELECT * FROM premium_subscriptions WHERE subscription_id = ? AND environment = ?');
        $stmt->execute([$freeId, current_environment()]);
        $free = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    $pdo->beginTransaction();
    try {
        if ($free !== null) {
            // A run that starts after the last one ended starts today, so the months it brings are the ones the app counts.
            $pdo->prepare(
                "UPDATE premium_subscriptions
                    SET start_date = IF(end_date > NOW(), start_date, NOW()),
                        end_date = GREATEST(end_date, NOW()) + INTERVAL ? MONTH,
                        status = 'active', cancelled_at = NULL, updated_at = NOW()
                  WHERE id = ?"
            )->execute([$count, $free['id']]);
        } elseif ($deviceId !== null && $deviceId !== '') {
            $freeId = refer_create_free_months($pdo, $link, $deviceId, $count);
        } else {
            $pdo->rollBack();
            return 'waiting';
        }
        refer_mark_applied($pdo, $ids, 'free', $freeId);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
    return 'free';
}

/** Makes the Premium a sharer on the Free plan gets from free months: a subscription row with no payment and a key already bound to their computer, which the app switches on. */
function refer_create_free_months(PDO $pdo, array $link, string $deviceId, int $months): string
{
    $key = generate_license_key('premium');
    $pdo->prepare(
        "INSERT INTO premium_subscriptions (
            subscription_id, billing_cycle, amount, currency, start_date, end_date, status, payment_method, transaction_id,
            auto_renew, plan_tier, environment, created_at
         ) VALUES (?, 'monthly', 0.00, 'CAD', NOW(), NOW() + INTERVAL ? MONTH, 'active', 'referral', NULL, 0, 'premium', ?, NOW())"
    )->execute([$key, $months, current_environment()]);
    $pdo->prepare(
        "INSERT INTO premium_subscription_keys (subscription_key, duration_months, plan_tier, redeemed_at, device_id, subscription_id, notes)
         VALUES (?, ?, 'premium', NOW(), ?, ?, ?)"
    )->execute([$key, $months, $deviceId, $key, 'Refer a friend free months, link #' . (int) $link['id']]);
    $pdo->prepare('UPDATE refer_links SET free_subscription_id = ? WHERE id = ?')->execute([$key, $link['id']]);
    return $key;
}

function refer_mark_applied(PDO $pdo, array $ids, string $appliedTo, string $subscriptionId): void
{
    $in = implode(',', array_fill(0, count($ids), '?'));
    $pdo->prepare("UPDATE refer_friends SET applied_at = NOW(), applied_to = ?, applied_subscription_id = ? WHERE id IN ($in) AND applied_at IS NULL")
        ->execute([$appliedTo, $subscriptionId, ...$ids]);
}

/** Moves a paying sharer's next payment back one month per waiting month, through a free trial on their Stripe subscription with nothing charged for the days between; false when Stripe can't move it yet. */
function refer_apply_to_stripe(PDO $pdo, array $row, array $months): bool
{
    require_once __DIR__ . '/premium_stripe.php';
    $subscription = premium_stripe('subscription.retrieve', (string) $row['stripe_subscription_id']);
    if (!premium_stripe_mode_matches($subscription) || !refer_stripe_can_move($subscription)) {
        return false;
    }
    $ids = array_map(fn(array $m) => (int) $m['id'], $months);
    $in = implode(',', array_fill(0, count($ids), '?'));
    $next = refer_next_payment($subscription);

    // A run that stopped after Stripe moved the date left that date on these months, so it is finished here instead of moved a second time.
    $plannedTo = max(array_map(fn(array $m) => (int) ($m['moved_to_ts'] ?? 0), $months));
    if ($plannedTo > 0 && $next >= $plannedTo) {
        $from = min(array_map(fn(array $m) => (int) ($m['moved_from_ts'] ?? $next), $months));
        $to = $plannedTo;
    } else {
        $from = $next;
        $to = refer_add_months($next, count($ids));
        $pdo->prepare("UPDATE refer_friends SET moved_from = FROM_UNIXTIME(?), moved_to = FROM_UNIXTIME(?) WHERE id IN ($in)")
            ->execute([$from, $to, ...$ids]);
        premium_stripe('subscription.push_back', [
            'id' => (string) $row['stripe_subscription_id'],
            'trial_end' => $to,
            'idempotency_key' => 'argo-refer-' . $row['stripe_subscription_id'] . '-' . implode('-', $ids) . '-' . $to,
        ]);
    }

    $pdo->beginTransaction();
    try {
        $pdo->prepare("UPDATE refer_friends SET moved_from = FROM_UNIXTIME(?), moved_to = FROM_UNIXTIME(?) WHERE id IN ($in)")
            ->execute([$from, $to, ...$ids]);
        refer_mark_applied($pdo, $ids, 'stripe', (string) $row['subscription_id']);
        $pdo->prepare('UPDATE premium_subscriptions SET end_date = GREATEST(end_date, FROM_UNIXTIME(?)), updated_at = NOW() WHERE id = ?')
            ->execute([$to, $row['id']]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    return true;
}

/** How one friend shows in the list, from their refer_friends row with first_paid_at, as the app and My Account read it. */
function refer_friend_view(array $friend, int $holdDays, string $now): array
{
    $day = fn($value): ?string => ($value === null || $value === '') ? null : substr((string) $value, 0, 10);
    $view = [
        'joined' => $day($friend['joined_at']),
        'status' => 'not_paying',
        'free_month_until' => $day($friend['free_month_ends_at'] ?? null),
        'paying_since' => null,
        'month_on' => null,
    ];
    if (!empty($friend['refused'])) {
        $view['status'] = 'no_month';
        $view['free_month_until'] = null;
    } elseif (!empty($friend['earned_at'])) {
        $view['status'] = 'month_earned';
        $view['paying_since'] = $day($friend['paid_at'] ?? $friend['first_paid_at'] ?? null) ?? $view['free_month_until'];
        $view['month_on'] = $day($friend['earned_at']);
    } elseif (!empty($friend['first_paid_at'])) {
        $view['status'] = 'paying';
        $view['paying_since'] = $day($friend['first_paid_at']);
        $view['month_on'] = gmdate('Y-m-d', strtotime(substr((string) $friend['first_paid_at'], 0, 10) . ' UTC') + $holdDays * 86400);
    } elseif (!empty($friend['free_month_ends_at']) && (string) $friend['free_month_ends_at'] > $now) {
        $view['status'] = 'free_month';
    }
    return $view;
}

/** The free months that moved a paying sharer's next payment and are still ahead, as [count, from, to]: a later batch that moved the date again carries the earlier ones with it. */
function refer_moved_chain(array $rows, int $now): array
{
    $batches = [];
    foreach ($rows as $row) {
        $to = (int) $row['moved_to_ts'];
        $batches[$to] ??= ['from' => (int) $row['moved_from_ts'], 'count' => 0];
        $batches[$to]['count']++;
        $batches[$to]['from'] = min($batches[$to]['from'], (int) $row['moved_from_ts']);
    }
    krsort($batches);
    $latest = array_key_first($batches);
    if ($latest === null || $latest <= $now) {
        return [0, null, null];
    }
    $count = 0;
    $from = $latest;
    $to = $latest;
    while (isset($batches[$to])) {
        $count += $batches[$to]['count'];
        $from = $batches[$to]['from'];
        if ($from === $to) {
            break;
        }
        $to = $from;
    }
    return [$count, $from, $latest];
}

/** What the window and My Account say about free months: state none, moved, premium_on or saved, with the count and dates. */
function refer_months_view(PDO $pdo, array $link, array $family): array
{
    $view = ['state' => 'none', 'count' => 0, 'moved_from' => null, 'moved_to' => null, 'premium_until' => null];
    $in = implode(',', array_fill(0, count($family), '?'));
    $now = (int) $pdo->query('SELECT UNIX_TIMESTAMP()')->fetchColumn();
    // Dates are read on the database's clock, the same as every other date in the summary.
    $day = function (int $ts) use ($pdo): string {
        $stmt = $pdo->prepare('SELECT DATE(FROM_UNIXTIME(?))');
        $stmt->execute([$ts]);
        return (string) $stmt->fetchColumn();
    };

    $stmt = $pdo->prepare(
        "SELECT UNIX_TIMESTAMP(moved_from) AS moved_from_ts, UNIX_TIMESTAMP(moved_to) AS moved_to_ts
           FROM refer_friends
          WHERE link_id IN ($in) AND environment = ? AND applied_to = 'stripe' AND applied_at IS NOT NULL AND moved_to IS NOT NULL"
    );
    $stmt->execute([...$family, current_environment()]);
    [$count, $from, $to] = refer_moved_chain($stmt->fetchAll(PDO::FETCH_ASSOC), $now);
    if ($count > 0) {
        return ['state' => 'moved', 'count' => $count, 'moved_from' => $day($from), 'moved_to' => $day($to), 'premium_until' => null] + $view;
    }

    if (!empty($link['free_subscription_id'])) {
        $stmt = $pdo->prepare('SELECT start_date, end_date, ' . premium_entitlement_columns() . ' FROM premium_subscriptions WHERE subscription_id = ? AND environment = ?');
        $stmt->execute([$link['free_subscription_id'], current_environment()]);
        $free = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($free !== false && premium_subscription_entitled($free)) {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM refer_friends WHERE link_id IN ($in) AND environment = ? AND applied_subscription_id = ? AND applied_at >= ?");
            $stmt->execute([...$family, current_environment(), $link['free_subscription_id'], $free['start_date']]);
            return ['state' => 'premium_on', 'count' => max(1, (int) $stmt->fetchColumn()), 'premium_until' => substr((string) $free['end_date'], 0, 10)] + $view;
        }
    }

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM refer_friends WHERE link_id IN ($in) AND environment = ? AND earned_at IS NOT NULL AND refused IS NULL AND applied_at IS NULL");
    $stmt->execute([...$family, current_environment()]);
    $waiting = (int) $stmt->fetchColumn();
    if ($waiting > 0) {
        return ['state' => 'saved', 'count' => $waiting] + $view;
    }
    return $view;
}

/** Everything the window and My Account show for a link: the counts, the friends newest first and the free months. */
function refer_summary(PDO $pdo, array $link): array
{
    $family = refer_link_family($pdo, $link);
    $in = implode(',', array_fill(0, count($family), '?'));
    $stmt = $pdo->prepare(
        "SELECT f.*, " . refer_first_paid_sql('f') . " AS first_paid_at
           FROM refer_friends f
          WHERE f.link_id IN ($in) AND f.environment = ?
          ORDER BY f.joined_at DESC, f.id DESC"
    );
    $stmt->execute([...$family, current_environment()]);
    $now = (string) $pdo->query('SELECT NOW()')->fetchColumn();
    $holdDays = affiliate_hold_days();

    $friends = array_map(fn(array $f) => refer_friend_view($f, $holdDays, $now), $stmt->fetchAll(PDO::FETCH_ASSOC));
    $statuses = array_column($friends, 'status');
    return [
        'code' => $link['code'],
        'link' => refer_display_link($link['code']),
        'url' => refer_full_url($link['code']),
        'terms_url' => refer_terms_url(),
        'joined' => count($friends),
        'paying' => count(array_filter($statuses, fn(string $s) => in_array($s, ['paying', 'month_earned'], true))),
        'months_earned' => count(array_filter($statuses, fn(string $s) => $s === 'month_earned')),
        'months' => refer_months_view($pdo, $link, $family),
        'friends' => $friends,
    ];
}

/** The key for a link's running free months when it is bound to this computer, with its plan, for a copy of the app that holds no key yet. */
function refer_free_key_for_device(PDO $pdo, array $link, string $deviceId): ?array
{
    if (empty($link['free_subscription_id'])) {
        return null;
    }
    $stmt = $pdo->prepare(
        'SELECT k.subscription_key, s.plan_tier, ' . premium_entitlement_columns('s.') . '
           FROM premium_subscriptions s
           JOIN premium_subscription_keys k ON k.subscription_key = s.subscription_id
          WHERE s.subscription_id = ? AND s.environment = ? AND k.device_id = ? AND k.disabled_at IS NULL'
    );
    $stmt->execute([$link['free_subscription_id'], current_environment(), $deviceId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($row === false || !premium_subscription_entitled($row)) {
        return null;
    }
    return ['key' => (string) $row['subscription_key'], 'plan' => premium_plan_tier($row['plan_tier'])];
}

/** Makes sure the referral admin page has the row it groups friend's link visits under. */
function refer_ensure_source_link(PDO $pdo): void
{
    $check = $pdo->prepare('SELECT 1 FROM referral_links WHERE source_code = ? LIMIT 1');
    $check->execute([REFER_SOURCE_CODE]);
    if ($check->fetchColumn()) {
        return;
    }
    $pdo->prepare('INSERT INTO referral_links (source_code, name, category, description, target_url, is_active) VALUES (?, ?, ?, ?, ?, 1)')
        ->execute([REFER_SOURCE_CODE, 'Refer a friend', 'loop', 'Links people share from the Refer a friend window', site_url('/')]);
}
