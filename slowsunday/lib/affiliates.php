<?php
require_once __DIR__ . '/store.php';

const SLOWSUNDAY_AFFILIATE_DEFAULT_PERCENT = 50;

// A sale can be refunded for this long, so its commission is not paid out before then.
const SLOWSUNDAY_PAYOUT_WAIT_DAYS = 30;

const SLOWSUNDAY_PAYOUT_MINIMUM_CENTS = 2000;

/**
 * The share of a sale an affiliate earns, 50 unless SLOWSUNDAY_AFFILIATE_PERCENT in .env says otherwise.
 */
function slowsunday_affiliate_percent(): int
{
    $percent = $_ENV['SLOWSUNDAY_AFFILIATE_PERCENT'] ?? null;
    if (!is_numeric($percent)) {
        return SLOWSUNDAY_AFFILIATE_DEFAULT_PERCENT;
    }
    return max(0, min(100, (int) $percent));
}

/**
 * What one sale of a game or of the bundle earns in CAD cents, from its list price, or 0 for anything else.
 */
function slowsunday_commission_cents(string $product): int
{
    $price = $product === SLOWSUNDAY_BUNDLE['id'] ? SLOWSUNDAY_BUNDLE['price_cents'] : (SLOWSUNDAY_GAMES[$product]['price_cents'] ?? 0);
    return (int) round($price * slowsunday_affiliate_percent() / 100);
}

/**
 * A code no other affiliate has, made from the name's letters and digits.
 */
function slowsunday_affiliate_code_for(PDO $pdo, string $name): string
{
    // Cut to 20 of the 24 characters a code may have, so a number still fits on the end.
    $base = substr((string) preg_replace('/[^a-z0-9]+/', '', strtolower($name)), 0, 20);
    if (strlen($base) < 2) {
        $base = 'creator';
    }
    $stmt = $pdo->prepare('SELECT 1 FROM slowsunday_affiliates WHERE environment = ? AND code = ?');
    $code = $base;
    for ($n = 2; ; $n++) {
        $stmt->execute([current_environment(), $code]);
        if ($stmt->fetchColumn() === false) {
            return $code;
        }
        $code = $base . $n;
    }
}

/**
 * The code when it looks like an affiliate code, else null.
 */
function slowsunday_valid_ref(mixed $code): ?string
{
    return is_string($code) && preg_match('/^[a-z0-9]{2,24}\z/', $code) === 1 ? $code : null;
}

function slowsunday_active_affiliate(PDO $pdo, mixed $code): ?array
{
    $code = slowsunday_valid_ref($code);
    if ($code === null) {
        return null;
    }
    $stmt = $pdo->prepare("SELECT * FROM slowsunday_affiliates WHERE environment = ? AND code = ? AND status = 'active'");
    $stmt->execute([current_environment(), $code]);
    return $stmt->fetch() ?: null;
}

/**
 * The first of the codes that belongs to an active affiliate, or an empty string.
 */
function slowsunday_active_ref(PDO $pdo, mixed ...$codes): string
{
    foreach ($codes as $code) {
        $affiliate = slowsunday_active_affiliate($pdo, $code);
        if ($affiliate !== null) {
            return $affiliate['code'];
        }
    }
    return '';
}

/**
 * The header that remembers a creator's link for 30 days, or null when the visit came through no active creator's link.
 */
function slowsunday_ref_cookie_header(PDO $pdo, mixed $from, mixed $ref = null): ?string
{
    // The emailed download link is tagged "emailed", so its creator code arrives apart from the tag.
    $code = $from === 'emailed' ? $ref : (is_string($from) && str_starts_with($from, 'ref-') ? substr($from, 4) : null);
    $code = slowsunday_active_ref($pdo, $code);
    if ($code === '') {
        return null;
    }
    $secure = slowsunday_request_is_https() ? ' Secure;' : '';
    return "Set-Cookie: ssg_ref=$code; Max-Age=2592000; Path=/;$secure SameSite=Lax; HttpOnly";
}

/**
 * Adds an affiliate, or gives back the one already on that email, unchanged.
 *
 * @param array{name:string, email:string, channel_url?:?string, pitch?:?string, creator_id?:?int} $fields
 * @param string $status pending, active or declined
 */
function slowsunday_add_affiliate(PDO $pdo, array $fields, string $status): array
{
    $email = slowsunday_normalize_email($fields['email'] ?? null);
    if ($email === null) {
        throw new InvalidArgumentException('An affiliate needs a valid email address');
    }
    $env = current_environment();
    $find = $pdo->prepare('SELECT * FROM slowsunday_affiliates WHERE environment = ? AND email = ?');
    $find->execute([$env, $email]);
    $existing = $find->fetch();
    if ($existing) {
        return $existing;
    }

    $name = mb_substr(trim((string) ($fields['name'] ?? '')), 0, 120);
    $pdo->prepare(
        "INSERT INTO slowsunday_affiliates (environment, code, name, email, channel_url, pitch, creator_id, status, approved_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, IF(? = 'active', NOW(), NULL))"
    )->execute([
        $env,
        slowsunday_affiliate_code_for($pdo, $name),
        $name,
        $email,
        $fields['channel_url'] ?? null,
        $fields['pitch'] ?? null,
        $fields['creator_id'] ?? null,
        $status,
        $status,
    ]);
    $find->execute([$env, $email]);
    return $find->fetch();
}

/**
 * Records what a sale earns the affiliate, once per Checkout Session, and nothing when they bought it themselves.
 */
function slowsunday_credit_affiliate(PDO $pdo, int $affiliateId, string $sessionId, string $product, string $buyerEmail): void
{
    $env = current_environment();
    $stmt = $pdo->prepare('SELECT email, paypal_email FROM slowsunday_affiliates WHERE id = ? AND environment = ?');
    $stmt->execute([$affiliateId, $env]);
    $affiliate = $stmt->fetch();
    $amount = slowsunday_commission_cents($product);
    if (!$affiliate || $amount <= 0) {
        return;
    }
    $buyer = slowsunday_normalize_email($buyerEmail);
    if ($buyer !== null && ($buyer === $affiliate['email'] || $buyer === slowsunday_normalize_email($affiliate['paypal_email']))) {
        return;
    }
    $pdo->prepare('INSERT IGNORE INTO slowsunday_commissions (environment, affiliate_id, session_id, product, amount_cents) VALUES (?, ?, ?, ?, ?)')
        ->execute([$env, $affiliateId, $sessionId, $product, $amount]);
}

/**
 * Cancels the unpaid commissions of refunded sessions; one already paid out stays paid.
 *
 * @param string[] $sessionIds
 * @return int how many were cancelled
 */
function slowsunday_void_commissions(PDO $pdo, array $sessionIds): int
{
    if ($sessionIds === []) {
        return 0;
    }
    $marks = implode(', ', array_fill(0, count($sessionIds), '?'));
    $stmt = $pdo->prepare("UPDATE slowsunday_commissions SET status = 'void' WHERE environment = ? AND status = 'earned' AND session_id IN ($marks)");
    $stmt->execute([current_environment(), ...array_values($sessionIds)]);
    return $stmt->rowCount();
}

function slowsunday_affiliate_link(array $affiliate, string $path = '/'): string
{
    return slowsunday_site_url() . $path . '?ref=' . rawurlencode($affiliate['code']);
}

/**
 * Takes an application from the website as a pending affiliate and tells the owner. An email already on file answers ok and changes nothing, so the form never reveals who has applied.
 *
 * @return array{ok:true}|array{ok:false, error:string} error is bad_name, bad_email, bad_channel or bad_pitch
 */
function slowsunday_apply_affiliate(PDO $pdo, array $input): array
{
    $text = fn (string $key): string => is_string($input[$key] ?? null) ? trim($input[$key]) : '';
    // The name goes into an email subject, so line breaks and control characters become spaces.
    $name = trim((string) preg_replace('/[\s\p{C}]+/u', ' ', $text('name')));
    $email = slowsunday_normalize_email($input['email'] ?? null);
    $channel = $text('channel_url');
    $pitch = $text('pitch');

    if (mb_strlen($name) < 2 || mb_strlen($name) > 120) {
        return ['ok' => false, 'error' => 'bad_name'];
    }
    if ($email === null) {
        return ['ok' => false, 'error' => 'bad_email'];
    }
    if (preg_match('#^https://[^\s/]+\.[^\s]+\z#i', $channel) !== 1) {
        return ['ok' => false, 'error' => 'bad_channel'];
    }
    if (mb_strlen($pitch) > 500) {
        return ['ok' => false, 'error' => 'bad_pitch'];
    }

    $stmt = $pdo->prepare('SELECT 1 FROM slowsunday_affiliates WHERE environment = ? AND email = ?');
    $stmt->execute([current_environment(), $email]);
    if ($stmt->fetchColumn() !== false) {
        return ['ok' => true];
    }
    try {
        $affiliate = slowsunday_add_affiliate($pdo, [
            'name' => $name,
            'email' => $email,
            'channel_url' => mb_substr($channel, 0, 255),
            'pitch' => $pitch !== '' ? $pitch : null,
        ], 'pending');
    } catch (InvalidArgumentException $e) {
        return ['ok' => false, 'error' => 'bad_email'];
    }
    require_once __DIR__ . '/mail.php';
    slowsunday_send_affiliate_application($affiliate);
    return ['ok' => true];
}

/**
 * Approves or turns down a pending application and emails the applicant.
 *
 * @param bool|null $mailed set to whether that email was sent
 * @return bool false when there is no pending application with that id
 */
function slowsunday_decide_affiliate(PDO $pdo, int $id, bool $approve, ?bool &$mailed = null): bool
{
    $env = current_environment();
    $stmt = $pdo->prepare("UPDATE slowsunday_affiliates SET status = ?, approved_at = IF(? = 'active', NOW(), NULL) WHERE id = ? AND environment = ? AND status = 'pending'");
    $status = $approve ? 'active' : 'declined';
    $stmt->execute([$status, $status, $id, $env]);
    if ($stmt->rowCount() !== 1) {
        return false;
    }
    $find = $pdo->prepare('SELECT * FROM slowsunday_affiliates WHERE id = ? AND environment = ?');
    $find->execute([$id, $env]);
    $affiliate = $find->fetch();
    require_once __DIR__ . '/mail.php';
    $mailed = $approve ? slowsunday_send_affiliate_approved($affiliate) : slowsunday_send_affiliate_declined($affiliate);
    return true;
}

/**
 * Commission totals in CAD cents. Sales counts every commission that was not voided.
 *
 * @return array{pending:int, payable:int, paid:int, sales:int}
 */
function slowsunday_affiliate_totals(PDO $pdo, int $affiliateId): array
{
    $cutoff = 'NOW() - INTERVAL ' . SLOWSUNDAY_PAYOUT_WAIT_DAYS . ' DAY';
    $stmt = $pdo->prepare(
        "SELECT COALESCE(SUM(IF(status = 'earned' AND created_at > $cutoff, amount_cents, 0)), 0) AS pending,
                COALESCE(SUM(IF(status = 'earned' AND created_at <= $cutoff, amount_cents, 0)), 0) AS payable,
                COALESCE(SUM(IF(status = 'paid', amount_cents, 0)), 0) AS paid,
                COALESCE(SUM(status IN ('earned', 'paid')), 0) AS sales
         FROM slowsunday_commissions WHERE environment = ? AND affiliate_id = ?"
    );
    $stmt->execute([current_environment(), $affiliateId]);
    return array_map('intval', $stmt->fetch());
}

/**
 * Visitors who arrived through the affiliate's link, over the last $days days or, with 0, ever.
 */
function slowsunday_affiliate_clicks(PDO $pdo, string $code, int $days): int
{
    $sql = 'SELECT COUNT(*) FROM slowsunday_visits WHERE environment = ? AND source = ? AND landing = 1';
    $params = [current_environment(), 'ref-' . $code];
    if ($days > 0) {
        $sql .= ' AND created_at >= NOW() - INTERVAL ? DAY';
        $params[] = $days;
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (int) $stmt->fetchColumn();
}

/**
 * Every affiliate, waiting applications first, each with its clicks and totals.
 */
function slowsunday_affiliates_overview(PDO $pdo): array
{
    $stmt = $pdo->prepare("SELECT * FROM slowsunday_affiliates WHERE environment = ? ORDER BY status = 'pending' DESC, created_at DESC, id DESC");
    $stmt->execute([current_environment()]);
    return array_map(
        fn (array $a): array => $a + ['clicks' => slowsunday_affiliate_clicks($pdo, $a['code'], 0)] + slowsunday_affiliate_totals($pdo, (int) $a['id']),
        $stmt->fetchAll()
    );
}

/**
 * Records that the payable commissions were sent by hand, as one payout.
 *
 * @param int|null $expectedCents the amount that was sent; nothing is recorded when what is payable differs
 * @return array{ok:true, amount_cents:int}|array{ok:false, error:string} error is below_minimum or changed
 */
function slowsunday_mark_paid(PDO $pdo, int $affiliateId, string $note, ?int $expectedCents = null): array
{
    $env = current_environment();
    $own = !$pdo->inTransaction();
    $own && $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            "SELECT id, amount_cents FROM slowsunday_commissions
             WHERE environment = ? AND affiliate_id = ? AND status = 'earned' AND created_at <= NOW() - INTERVAL " . SLOWSUNDAY_PAYOUT_WAIT_DAYS . ' DAY
             FOR UPDATE'
        );
        $stmt->execute([$env, $affiliateId]);
        $rows = $stmt->fetchAll();
        $amount = (int) array_sum(array_column($rows, 'amount_cents'));
        $error = $amount < SLOWSUNDAY_PAYOUT_MINIMUM_CENTS ? 'below_minimum' : ($expectedCents !== null && $amount !== $expectedCents ? 'changed' : null);
        if ($error !== null) {
            $own && $pdo->rollBack();
            return ['ok' => false, 'error' => $error];
        }

        $note = mb_substr(trim($note), 0, 255);
        $pdo->prepare('INSERT INTO slowsunday_payouts (environment, affiliate_id, amount_cents, note) VALUES (?, ?, ?, ?)')
            ->execute([$env, $affiliateId, $amount, $note !== '' ? $note : null]);
        $payoutId = (int) $pdo->lastInsertId();
        $ids = array_column($rows, 'id');
        $marks = implode(', ', array_fill(0, count($ids), '?'));
        $pdo->prepare("UPDATE slowsunday_commissions SET status = 'paid', payout_id = ? WHERE environment = ? AND id IN ($marks)")
            ->execute([$payoutId, $env, ...$ids]);
        $own && $pdo->commit();
        return ['ok' => true, 'amount_cents' => $amount];
    } catch (Throwable $e) {
        $own && $pdo->inTransaction() && $pdo->rollBack();
        throw $e;
    }
}

function slowsunday_send_creator_code(PDO $pdo, string $email): void
{
    $email = slowsunday_normalize_email($email);
    if ($email === null || slowsunday_creator_sign_in_locked($email) || slowsunday_creator_by_email($pdo, $email) === null) {
        return;
    }
    require_once __DIR__ . '/restore.php';
    require_once __DIR__ . '/mail.php';
    slowsunday_send_creator_code_email($email, slowsunday_new_code($pdo, $email, 'creator'));
}

/**
 * Whether this address has had its day's worth of wrong sign-in codes, which stops sign-in and new codes until the day is over.
 */
function slowsunday_creator_sign_in_locked(string $email): bool
{
    require_once __DIR__ . '/../../rate_limit_helper.php';
    $email = slowsunday_normalize_email($email);
    return $email !== null && rate_limit_exceeded('slowsunday_creator_signin_email', $email);
}

/**
 * The affiliate's id when this is their live sign-in code, which then stops working. A wrong code counts against the address, and the one that reaches the day's limit burns the live code.
 */
function slowsunday_creator_sign_in(PDO $pdo, string $email, string $code): ?int
{
    require_once __DIR__ . '/restore.php';
    $email = slowsunday_normalize_email($email);
    if ($email === null) {
        return null;
    }
    if (!slowsunday_creator_sign_in_locked($email)) {
        $codeId = slowsunday_check_restore_code($pdo, $email, $code, 'creator');
        $affiliate = $codeId === null ? null : slowsunday_creator_by_email($pdo, $email);
        if ($affiliate !== null && slowsunday_use_code($pdo, $codeId)) {
            return (int) $affiliate['id'];
        }
        rate_limit_record('slowsunday_creator_signin_email', $email);
    }
    if (slowsunday_creator_sign_in_locked($email)) {
        slowsunday_retire_codes($pdo, $email, 'creator');
    }
    return null;
}

/**
 * The active affiliate with this lowercased email, or null.
 */
function slowsunday_creator_by_email(PDO $pdo, string $email): ?array
{
    $stmt = $pdo->prepare("SELECT * FROM slowsunday_affiliates WHERE environment = ? AND email = ? AND status = 'active'");
    $stmt->execute([current_environment(), $email]);
    return $stmt->fetch() ?: null;
}

/**
 * The active affiliate with this id, or null.
 */
function slowsunday_creator_affiliate(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare("SELECT * FROM slowsunday_affiliates WHERE environment = ? AND id = ? AND status = 'active'");
    $stmt->execute([current_environment(), $id]);
    return $stmt->fetch() ?: null;
}

/**
 * What the affiliate's link brought over the last $days days or, with 0, ever. Earned is in CAD cents.
 *
 * @return array{clicks:int, downloads:int, sales:int, earned:int}
 */
function slowsunday_affiliate_stats(PDO $pdo, array $affiliate, int $days): array
{
    $since = $days > 0 ? ' AND created_at >= NOW() - INTERVAL ' . $days . ' DAY' : '';

    $downloads = $pdo->prepare('SELECT COUNT(*) FROM slowsunday_downloads WHERE environment = ? AND source = ?' . $since);
    $downloads->execute([current_environment(), 'ref-' . $affiliate['code']]);

    $sales = $pdo->prepare(
        "SELECT COUNT(*) AS sales, COALESCE(SUM(amount_cents), 0) AS earned FROM slowsunday_commissions
         WHERE environment = ? AND affiliate_id = ? AND status IN ('earned', 'paid')" . $since
    );
    $sales->execute([current_environment(), $affiliate['id']]);
    $row = $sales->fetch();

    return [
        'clicks' => slowsunday_affiliate_clicks($pdo, $affiliate['code'], $days),
        'downloads' => (int) $downloads->fetchColumn(),
        'sales' => (int) $row['sales'],
        'earned' => (int) $row['earned'],
    ];
}

/**
 * The newest sales, without anything about the buyer.
 *
 * @return array<int, array{date:string, product:string, amount_cents:int, state:string}> state is pending, payable, paid or void
 */
function slowsunday_affiliate_sales(PDO $pdo, int $affiliateId, int $limit = 50): array
{
    $stmt = $pdo->prepare(
        "SELECT created_at, product, amount_cents,
                IF(status <> 'earned', status, IF(created_at > NOW() - INTERVAL " . SLOWSUNDAY_PAYOUT_WAIT_DAYS . " DAY, 'pending', 'payable')) AS state
         FROM slowsunday_commissions WHERE environment = ? AND affiliate_id = ?
         ORDER BY created_at DESC, id DESC LIMIT " . max(0, $limit)
    );
    $stmt->execute([current_environment(), $affiliateId]);
    return array_map(fn (array $row): array => [
        'date' => $row['created_at'],
        'product' => $row['product'] === SLOWSUNDAY_BUNDLE['id'] ? SLOWSUNDAY_BUNDLE['name'] : (SLOWSUNDAY_GAMES[$row['product']]['name'] ?? $row['product']),
        'amount_cents' => (int) $row['amount_cents'],
        'state' => $row['state'],
    ], $stmt->fetchAll());
}

/**
 * @return bool false when that is not an email address, which leaves the saved one as it is
 */
function slowsunday_set_paypal(PDO $pdo, int $affiliateId, mixed $email): bool
{
    $email = slowsunday_normalize_email($email);
    if ($email === null) {
        return false;
    }
    $stmt = $pdo->prepare('SELECT * FROM slowsunday_affiliates WHERE id = ? AND environment = ?');
    $stmt->execute([$affiliateId, current_environment()]);
    $affiliate = $stmt->fetch();
    $pdo->prepare('UPDATE slowsunday_affiliates SET paypal_email = ? WHERE id = ? AND environment = ?')
        ->execute([$email, $affiliateId, current_environment()]);

    // The notice goes to the sign-in address, so a creator whose dashboard was taken over hears about the new payout address before it is paid.
    if ($affiliate !== false && $affiliate['paypal_email'] !== $email) {
        require_once __DIR__ . '/mail.php';
        if (!slowsunday_send_paypal_changed($affiliate, $email)) {
            error_log('slowsunday affiliate: affiliate ' . $affiliateId . ' was not told that their PayPal email changed');
        }
    }
    return true;
}
