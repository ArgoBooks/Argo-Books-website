<?php
// Argo accountants: the licence, levels, clients, the reward choice and the transfer store, shared by the pages, the admin and the app's endpoints (read-me/Accountants.md).

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/env_helper.php';
require_once __DIR__ . '/premium_entitlement.php';
require_once __DIR__ . '/community/affiliate/affiliate_functions.php';

const ACCOUNTANT_SILVER_CLIENTS = 5;
const ACCOUNTANT_GOLD_CLIENTS = 20;
const ACCOUNTANT_MAX_COMPUTERS = 3;
const ACCOUNTANT_DECLINED_GRACE_DAYS = 30;
const ACCOUNTANT_CREDIT_DAYS = 30;
const ACCOUNTANT_DISCOUNT_PERCENT = 50;
const ACCOUNTANT_DISCOUNT_MONTHS = 12;
const ACCOUNTANT_PLAN_PASS_GRACE_DAYS = 14;
const ACCOUNTANT_TRANSFER_DAYS = 14;
const ACCOUNTANT_TRANSFER_MAX_BYTES = 524288000;
const ACCOUNTANT_TRANSFER_CHUNK_BYTES = 8388608;
const ACCOUNTANT_SOURCE_PREFIX = 'acct-';
const ACCOUNTANT_KEPT_DEVICE_PREFIX = 'company:';
const ACCOUNTANT_CODE_COOKIE = 'argo_accountant_code';

/** Every country's bodies from config/accountant_bodies.php. */
function accountant_bodies(): array
{
    static $bodies = null;
    return $bodies ??= require __DIR__ . '/config/accountant_bodies.php';
}

/** The body a stored body_code names, with its country, or null for a typed-in body or a bookkeeping business. */
function accountant_body(?string $code): ?array
{
    if ($code === null || $code === '') {
        return null;
    }
    foreach (accountant_bodies() as $country => $entry) {
        if (isset($entry['bodies'][$code])) {
            return $entry['bodies'][$code] + ['code' => $code, 'country' => $country];
        }
    }
    return null;
}

/** The body as a reader sees it, such as "CPA Ontario", "CPA, Texas" or the name the accountant typed. */
function accountant_body_label(array $affiliate): string
{
    $code = (string) ($affiliate['body_code'] ?? '');
    if ($code === 'bookkeeping-business') {
        return 'Registered bookkeeping business';
    }
    $body = accountant_body($code);
    if ($body === null) {
        return trim((string) ($affiliate['body_name'] ?? '')) ?: 'Professional body';
    }
    if (!empty($body['with_region']) && !empty($affiliate['region'])) {
        return $body['name'] . ', ' . accountant_region_name((string) ($affiliate['country'] ?? ''), (string) $affiliate['region']);
    }
    return $body['name'];
}

/** A province or state code as its name, or the text itself when the country has no list. */
function accountant_region_name(string $country, string $region): string
{
    return accountant_bodies()[$country]['regions'][$region] ?? $region;
}

/** "Toronto, Ontario" for a card, from whatever parts the accountant gave. */
function accountant_place_label(array $affiliate): string
{
    $parts = array_filter([
        trim((string) ($affiliate['city'] ?? '')),
        accountant_region_name((string) ($affiliate['country'] ?? ''), trim((string) ($affiliate['region'] ?? ''))),
    ], fn($part) => $part !== '');
    return implode(', ', array_unique($parts));
}

/** The level a verified accountant has with this many paying clients; null before they are verified. */
function accountant_level_for(int $payingClients, bool $verified): ?string
{
    if (!$verified) {
        return null;
    }
    if ($payingClients >= ACCOUNTANT_GOLD_CLIENTS) {
        return 'gold';
    }
    return $payingClients >= ACCOUNTANT_SILVER_CLIENTS ? 'silver' : 'verified';
}

function accountant_level_label(?string $level): string
{
    return match ($level) {
        'gold' => 'Gold',
        'silver' => 'Silver',
        'verified' => 'Verified',
        default => 'Not verified yet',
    };
}

/** Where an accountant stands, in the words the app and the dashboard use: pending, verified, declined or ended. */
function accountant_state_for(?array $affiliate, ?string $now = null): array
{
    $state = ['state' => 'pending', 'declined_until' => null];
    if ($affiliate === null) {
        return $state;
    }
    $status = (string) ($affiliate['status'] ?? 'pending');
    if ($status === 'approved') {
        return ['state' => 'verified', 'declined_until' => null];
    }
    if ($status === 'rejected') {
        $reviewed = strtotime((string) ($affiliate['reviewed_at'] ?? '')) ?: strtotime($now ?? 'now');
        $until = strtotime('+' . ACCOUNTANT_DECLINED_GRACE_DAYS . ' days', $reviewed);
        $nowTs = strtotime($now ?? 'now');
        return ['state' => $until > $nowTs ? 'declined' : 'ended', 'declined_until' => date('Y-m-d', $until)];
    }
    return $state;
}

/** A requested referral code as stored: lowercase letters and digits only. */
function accountant_normalize_code(string $raw): string
{
    return preg_replace('/[^a-z0-9]/', '', strtolower(trim($raw))) ?? '';
}

function accountant_code_valid(string $code): bool
{
    return preg_match('/^[a-z0-9]{4,20}$/', $code) === 1;
}

/** A first suggestion for the code, from the firm's distinctive words: "Shah & Co. Bookkeeping" gives "shahco". */
function accountant_suggest_code(string $firm, string $name = ''): string
{
    $filler = ['bookkeeping', 'bookkeepers', 'bookkeeper', 'accounting', 'accountants', 'accountant', 'tax', 'taxes',
        'services', 'service', 'ltd', 'limited', 'inc', 'llc', 'llp', 'pc', 'pllc', 'cpa', 'cpas', 'professional',
        'corporation', 'corp', 'group', 'the', 'and', 'of', 'firm', 'practice', 'chartered', 'associates', 'pty', 'plc'];
    $words = preg_split('/[^a-z0-9]+/', strtolower($firm), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $kept = array_values(array_filter($words, fn($w) => !in_array($w, $filler, true)));
    $code = substr(implode('', $kept), 0, 20);
    if (strlen($code) < 4) {
        $code = substr($code . accountant_normalize_code($name), 0, 20);
    }
    if (strlen($code) < 4) {
        $code = substr(implode('', $words) . $code, 0, 20);
    }
    return strlen($code) >= 4 ? $code : 'acct' . random_int(1000, 9999);
}

function accountant_source_code(string $code): string
{
    return ACCOUNTANT_SOURCE_PREFIX . $code;
}

/** The code inside an accountant's source code, or null for any other source. */
function accountant_code_from_source(?string $source): ?string
{
    if ($source === null || strncmp($source, ACCOUNTANT_SOURCE_PREFIX, strlen(ACCOUNTANT_SOURCE_PREFIX)) !== 0) {
        return null;
    }
    $code = substr($source, strlen(ACCOUNTANT_SOURCE_PREFIX));
    return accountant_code_valid($code) ? $code : null;
}

function accountant_referral_url(string $code): string
{
    return 'https://argorobots.com/a/' . rawurlencode($code);
}

/** The link as it is shown and typed, without the scheme. */
function accountant_referral_display(string $code): string
{
    return 'argorobots.com/a/' . $code;
}

/** A profile address from the firm and city: "shah-co-bookkeeping-toronto". */
function accountant_slugify(string $firm, string $city = ''): string
{
    $slug = strtolower(trim($firm . ' ' . $city));
    $slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?? '';
    $slug = trim(substr(trim($slug, '-'), 0, 100), '-');
    return $slug !== '' ? $slug : 'accountant';
}

/** The company ID as the app hashes it (lowercase hex SHA-256 of its UTF-8 bytes), so the server can match a company without keeping its ID. */
function accountant_company_hash(string $companyId): string
{
    return hash('sha256', $companyId);
}

function accountant_company_hash_valid(string $hash): bool
{
    return preg_match('/^[a-f0-9]{64}$/', $hash) === 1;
}

/** A country as a two-letter code, from a code or a name such as "Canada". */
function accountant_resolve_country(string $country): string
{
    $country = trim($country);
    if (preg_match('/^[A-Za-z]{2}$/', $country)) {
        return strtoupper($country);
    }
    foreach (accountant_bodies() as $code => $entry) {
        if (strcasecmp($entry['name'], $country) === 0) {
            return $code;
        }
    }
    require_once __DIR__ . '/country_names.php';
    foreach ($GLOBALS['__COUNTRY_NAME_MAP'] as $code => $name) {
        if (strcasecmp($name, $country) === 0) {
            return $code;
        }
    }
    return '';
}

/** A province or state as its code when the country has a list and the name is on it, otherwise as given. */
function accountant_resolve_region(string $country, string $region): string
{
    $region = trim($region);
    $regions = accountant_bodies()[$country]['regions'] ?? [];
    if ($region === '' || isset($regions[strtoupper($region)])) {
        return isset($regions[strtoupper($region)]) ? strtoupper($region) : $region;
    }
    $accents = ['á' => 'a', 'à' => 'a', 'â' => 'a', 'ä' => 'a', 'ã' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'í' => 'i', 'î' => 'i', 'ï' => 'i',
        'ó' => 'o', 'ô' => 'o', 'ö' => 'o', 'õ' => 'o', 'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'ñ' => 'n', 'É' => 'e', 'Î' => 'i', 'Ô' => 'o'];
    $plain = fn(string $text) => strtolower(preg_replace('/[^A-Za-z0-9]+/', '', strtr($text, $accents)) ?? $text);
    foreach ($regions as $code => $name) {
        if ($plain($name) === $plain($region)) {
            return $code;
        }
    }
    return $region;
}

/**
 * The body code for a body as the app names it ("CPA", "ICAI", a typed name, or null for a bookkeeping business).
 * @return array{0: string, 1: string} the code, and the typed name when the code is other
 */
function accountant_resolve_body(string $country, string $region, ?string $body): array
{
    $body = trim((string) $body);
    if ($body === '') {
        return ['bookkeeping-business', ''];
    }
    if ($country === 'CA' && strcasecmp($body, 'CPA') === 0) {
        $province = strtolower($region === 'NU' ? 'NT' : $region);
        if (isset(accountant_bodies()['CA']['bodies']['ca-cpa-' . $province])) {
            return ['ca-cpa-' . $province, ''];
        }
    }
    foreach (accountant_bodies()[$country]['bodies'] ?? [] as $code => $entry) {
        $short = trim(explode(' (', $entry['name'])[0]);
        if (strcasecmp($entry['name'], $body) === 0 || strcasecmp($short, $body) === 0 || strcasecmp($code, $body) === 0) {
            return [$code, ''];
        }
    }
    return ['other', mb_substr($body, 0, 150)];
}

/** The reward choice in force at $when, from the accountant's changes in any order; payout before the first one. */
function accountant_reward_mode_at(array $changes, string $when): string
{
    $at = strtotime($when);
    $mode = 'payout';
    $latest = null;
    foreach ($changes as $change) {
        $ts = strtotime((string) $change['changed_at']);
        if ($ts !== false && $ts <= $at && ($latest === null || $ts >= $latest)) {
            $latest = $ts;
            $mode = (string) $change['reward_mode'];
        }
    }
    return $mode;
}

/** Whether a linked client earns the reward and whether they already paid when linked, from when their subscription started. */
function accountant_client_credit(string $linkedVia, string $linkedAt, ?string $subscriptionStart): array
{
    if ($linkedVia === 'link') {
        return ['credited' => 1, 'paying_before_link' => 0];
    }
    if ($subscriptionStart === null || $subscriptionStart === '') {
        return ['credited' => 0, 'paying_before_link' => 0];
    }
    $start = strtotime($subscriptionStart);
    $linked = strtotime($linkedAt);
    if ($start < $linked) {
        return ['credited' => 0, 'paying_before_link' => 1];
    }
    $withinWindow = $start <= strtotime('+' . ACCOUNTANT_CREDIT_DAYS . ' days', $linked);
    return ['credited' => $withinWindow ? 1 : 0, 'paying_before_link' => 0];
}

/** What checkout gives a referred customer of an accountant with this reward choice: the affiliate free days, or half price for a year. */
function accountant_offer_for_mode(string $mode, int $trialDays): ?array
{
    if ($mode === 'client_discount') {
        return ['type' => 'percent_off', 'percent' => ACCOUNTANT_DISCOUNT_PERCENT, 'months' => ACCOUNTANT_DISCOUNT_MONTHS];
    }
    return $trialDays > 0 ? ['type' => 'trial', 'days' => $trialDays] : null;
}

/** The source checkout should credit: an accountant's code typed in the app wins, then the session or first-visit source it already has. */
function accountant_checkout_source(?string $source): ?string
{
    $typed = (string) ($_COOKIE[ACCOUNTANT_CODE_COOKIE] ?? '');
    return accountant_code_from_source($typed) !== null ? $typed : $source;
}

/**
 * What a checkout from this source gives the buyer when the source is a verified accountant's: the affiliate free month,
 * or 50% off the first 12 months with no free month. Null for any other source, for the accountant themselves,
 * and for a buyer who has had Premium before, the same rule premium_affiliate_trial_days() applies.
 * @return array{type: string, days?: int, percent?: int, months?: int, affiliate_id: int, source_code: string}|null
 */
function accountant_checkout_offer(PDO $pdo, ?int $userId, ?string $sourceCode): ?array
{
    if (accountant_code_from_source($sourceCode) === null) {
        return null;
    }
    $stmt = $pdo->prepare("SELECT id, user_id, reward_mode FROM affiliates WHERE source_code = ? AND kind = 'accountant' AND status = 'approved' AND environment = ? LIMIT 1");
    $stmt->execute([$sourceCode, current_environment()]);
    $accountant = $stmt->fetch();
    if (!$accountant || ($userId !== null && (int) $accountant['user_id'] === $userId)) {
        return null;
    }
    if ($userId !== null) {
        $stmt = $pdo->prepare('SELECT 1 FROM premium_subscriptions WHERE user_id = ? AND environment = ? LIMIT 1');
        $stmt->execute([$userId, current_environment()]);
        if ($stmt->fetchColumn()) {
            return null;
        }
    }
    $offer = accountant_offer_for_mode((string) $accountant['reward_mode'], affiliate_customer_trial_days());
    return $offer === null ? null : $offer + ['affiliate_id' => (int) $accountant['id'], 'source_code' => (string) $sourceCode];
}

/** A comma separated list as clean items, at most $max of them. */
function accountant_list(?string $csv, int $max = 12): array
{
    $items = array_map(fn($item) => trim(preg_replace('/\s+/', ' ', $item) ?? ''), explode(',', (string) $csv));
    return array_slice(array_values(array_unique(array_filter($items, fn($item) => $item !== '' && mb_strlen($item) <= 60))), 0, $max);
}

// ---------------------------------------------------------------------------
// Lookups
// ---------------------------------------------------------------------------

function accountant_by_licence_key(string $key): ?array
{
    global $pdo;
    $stmt = $pdo->prepare("SELECT * FROM affiliates WHERE licence_key = ? AND kind = 'accountant' AND environment = ? LIMIT 1");
    $stmt->execute([$key, current_environment()]);
    return $stmt->fetch() ?: null;
}

function accountant_by_code(string $code): ?array
{
    global $pdo;
    $code = accountant_normalize_code($code);
    if (!accountant_code_valid($code)) {
        return null;
    }
    $stmt = $pdo->prepare("SELECT * FROM affiliates WHERE source_code = ? AND kind = 'accountant' AND environment = ? LIMIT 1");
    $stmt->execute([accountant_source_code($code), current_environment()]);
    return $stmt->fetch() ?: null;
}

/** The accountant whose account uses this email, in this environment. */
function accountant_by_email(string $email): ?array
{
    global $pdo;
    $stmt = $pdo->prepare("SELECT a.* FROM affiliates a JOIN community_users cu ON cu.id = a.user_id
        WHERE cu.email = ? AND a.kind = 'accountant' AND a.environment = ? LIMIT 1");
    $stmt->execute([trim($email), current_environment()]);
    return $stmt->fetch() ?: null;
}

function accountant_by_slug(string $slug): ?array
{
    global $pdo;
    $stmt = $pdo->prepare("SELECT * FROM affiliates WHERE directory_slug = ? AND kind = 'accountant' AND environment = ? LIMIT 1");
    $stmt->execute([$slug, current_environment()]);
    return $stmt->fetch() ?: null;
}

/** Whether a code is in use by any affiliate or referral link, in either environment, since source codes are shared. */
function accountant_code_taken(string $code, ?int $ignoreAffiliateId = null): bool
{
    return affiliate_source_code_taken(accountant_source_code($code), $ignoreAffiliateId);
}

/** The code if free, otherwise the code with the lowest number after it that is free. */
function accountant_free_code(string $code, ?callable $taken = null): string
{
    $taken ??= fn(string $c) => accountant_code_taken($c);
    $code = substr($code, 0, 20);
    if (!$taken($code)) {
        return $code;
    }
    for ($n = 2; $n < 1000; $n++) {
        $candidate = substr($code, 0, 20 - strlen((string) $n)) . $n;
        if (!$taken($candidate)) {
            return $candidate;
        }
    }
    return 'acct' . bin2hex(random_bytes(6));
}

function accountant_free_slug(string $slug, ?int $ignoreAffiliateId = null): string
{
    global $pdo;
    $stmt = $pdo->prepare('SELECT 1 FROM affiliates WHERE directory_slug = ? AND environment = ? AND id <> ? LIMIT 1');
    for ($n = 1; $n < 1000; $n++) {
        $candidate = $n === 1 ? $slug : $slug . '-' . $n;
        $stmt->execute([$candidate, current_environment(), $ignoreAffiliateId ?? 0]);
        if (!$stmt->fetchColumn()) {
            return $candidate;
        }
    }
    return $slug . '-' . bin2hex(random_bytes(3));
}

// ---------------------------------------------------------------------------
// Joining
// ---------------------------------------------------------------------------

/**
 * Checks a sign-up from the website form or the app and returns [clean fields, error message or null].
 * The form sends body_code; the app sends body as a name ("CPA", "ICAEW", a typed name, or empty for a bookkeeping business).
 * @param array $in full_name, firm_name, email, phone, country, region, city, body_code or body, body_name, membership_number, website, directory_listed, agree_terms, reward_mode, code
 */
function accountant_validate_application(array $in): array
{
    $clean = fn(string $key, int $max) => mb_substr(trim(preg_replace('/[[:cntrl:]]+/', ' ', (string) ($in[$key] ?? '')) ?? ''), 0, $max);
    $country = accountant_resolve_country($clean('country', 100));
    $region = accountant_resolve_region($country, $clean('region', 100));
    $f = [
        'full_name' => $clean('full_name', 150),
        'firm_name' => $clean('firm_name', 200),
        'email' => strtolower($clean('email', 255)),
        'phone' => $clean('phone', 40),
        'country' => $country,
        'region' => $region,
        'city' => $clean('city', 100),
        'body_code' => $clean('body_code', 40),
        'body_name' => $clean('body_name', 150),
        'membership_number' => $clean('membership_number', 100),
        'website' => $clean('website', 500),
        'directory_listed' => !empty($in['directory_listed']) ? 1 : 0,
        'reward_mode' => ($in['reward_mode'] ?? '') === 'client_discount' ? 'client_discount' : 'payout',
        'code' => accountant_normalize_code((string) ($in['code'] ?? '')),
    ];
    if ($f['body_code'] === '' && array_key_exists('body', $in)) {
        [$f['body_code'], $f['body_name']] = accountant_resolve_body($country, $region, $in['body'] === null ? null : $clean('body', 150));
    }

    if ($f['website'] !== '' && !preg_match('#^https?://#i', $f['website'])) {
        $f['website'] = 'https://' . $f['website'];
    }

    $body = accountant_body($f['body_code']);
    $typed = in_array($f['body_code'], ['other', 'bookkeeping-business'], true);

    $error = match (true) {
        $f['full_name'] === '' => 'Enter your full name.',
        $f['firm_name'] === '' => 'Enter your firm name.',
        !filter_var($f['email'], FILTER_VALIDATE_EMAIL) => 'Enter a valid work email.',
        $f['country'] === '' => 'Choose your country.',
        $f['body_code'] === '' => 'Choose your professional body.',
        $f['body_code'] === 'other' && $f['body_name'] === '' => 'Enter the name of your professional body.',
        !$typed && ($body === null || $body['country'] !== $f['country']) => 'Choose a professional body from the list for your country.',
        $f['membership_number'] === '' => $f['body_code'] === 'bookkeeping-business' ? 'Enter your business registration number.' : 'Enter your membership number.',
        $f['website'] !== '' && !filter_var($f['website'], FILTER_VALIDATE_URL) => 'The website address does not look right.',
        $f['code'] !== '' && !accountant_code_valid($f['code']) => 'Your code must be 4 to 20 letters and digits.',
        empty($in['agree_terms']) => 'Please agree to the Accountant Programme Terms.',
        default => null,
    };
    if ($f['body_code'] !== 'other') {
        $f['body_name'] = '';
    }
    return [$f, $error];
}

/**
 * The website account for an applicant: theirs when the email already has one, otherwise a new
 * one with no usable password and a 7-day link to set it.
 * @return array{user_id:int, created:bool, set_password_url:?string, username:string}
 */
function accountant_find_or_create_user(string $email, string $fullName): array
{
    global $pdo;
    $stmt = $pdo->prepare('SELECT id, username FROM community_users WHERE email = ?');
    $stmt->execute([$email]);
    if ($row = $stmt->fetch()) {
        return ['user_id' => (int) $row['id'], 'created' => false, 'set_password_url' => null, 'username' => (string) $row['username']];
    }

    $base = preg_replace('/[^a-z0-9_]/', '', strtolower(str_replace(' ', '_', $fullName))) ?: 'accountant';
    $base = substr($base, 0, 24);
    $username = $base;
    $exists = $pdo->prepare('SELECT 1 FROM community_users WHERE username = ?');
    for ($n = 2; $n < 500; $n++) {
        $exists->execute([$username]);
        if (!$exists->fetchColumn()) {
            break;
        }
        $username = $base . $n;
    }

    $token = bin2hex(random_bytes(32));
    // The account is reachable only through the set-password link sent to this address, so the address counts as checked once that link is used.
    $pdo->prepare("INSERT INTO community_users (username, email, password_hash, email_verified, reset_token, reset_token_expiry)
        VALUES (?, ?, ?, 1, ?, NOW() + INTERVAL 7 DAY)")
        ->execute([$username, $email, password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT), $token]);

    return [
        'user_id' => (int) $pdo->lastInsertId(),
        'created' => true,
        'set_password_url' => site_url('/community/users/reset_password.php?token=' . $token),
        'username' => $username,
    ];
}

/** Creates the free accountant licence key, which works on up to three computers and never runs out while the accountant is verified. */
function accountant_create_licence_key(int $affiliateId, string $email): ?string
{
    require_once __DIR__ . '/license_functions.php';
    $key = generate_premium_subscription_key($email, 0, 'Argo accountants licence for affiliate #' . $affiliateId, 'accountant');
    return $key === false ? null : $key;
}

/**
 * Joins Argo accountants for a website account: the affiliate row, the licence key and the first reward choice, plus the invite it came from.
 * @return array{affiliate: array, licence_key: ?string}
 * @throws RuntimeException with a message for the applicant when the account already belongs to the programme
 */
function accountant_join(int $userId, array $f, ?string $inviteCode = null): array
{
    global $pdo;
    $env = current_environment();

    $existing = get_affiliate_for_user($userId, $env);
    if ($existing !== null) {
        throw new RuntimeException(($existing['kind'] ?? '') === 'accountant'
            ? 'This account is already in Argo accountants. Sign in on the website to see your accountant dashboard.'
            : 'This account is already in the affiliate programme. Contact us and we will move it to Argo accountants.');
    }

    $code = $f['code'] !== '' && !accountant_code_taken($f['code']) ? $f['code'] : accountant_free_code(accountant_suggest_code($f['firm_name'], $f['full_name']));
    $slug = accountant_free_slug(accountant_slugify($f['firm_name'], $f['city']));

    $pdo->beginTransaction();
    try {
        $pdo->prepare("INSERT INTO affiliates (user_id, source_code, status, commission_rate, commission_window_months, payout_method, payout_email,
                kind, full_name, firm_name, phone, country, region, city, body_code, body_name, membership_number, website,
                directory_listed, directory_slug, reward_mode, terms_accepted_at, last_active_at, environment)
            VALUES (?, ?, 'pending', ?, ?, 'paypal', ?, 'accountant', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW(), ?)")
            ->execute([
                $userId, accountant_source_code($code), affiliate_commission_rate(), affiliate_commission_months(), $f['email'],
                $f['full_name'], $f['firm_name'], $f['phone'] ?: null, $f['country'], $f['region'] ?: null, $f['city'],
                $f['body_code'], $f['body_name'] ?: null, $f['membership_number'], $f['website'] ?: null,
                $f['directory_listed'], $slug, $f['reward_mode'], $env,
            ]);
        $affiliateId = (int) $pdo->lastInsertId();
        $pdo->prepare('INSERT INTO accountant_reward_changes (affiliate_id, reward_mode, environment) VALUES (?, ?, ?)')
            ->execute([$affiliateId, $f['reward_mode'], $env]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    $key = accountant_create_licence_key($affiliateId, $f['email']);
    if ($key !== null) {
        $pdo->prepare('UPDATE affiliates SET licence_key = ? WHERE id = ?')->execute([$key, $affiliateId]);
    }

    $affiliate = get_affiliate_by_id($affiliateId, $env);
    if ($inviteCode !== null && $inviteCode !== '') {
        accountant_accept_invite($affiliate, $inviteCode);
    }
    accountant_accept_invites_for_email($affiliate, $f['email']);

    return ['affiliate' => $affiliate, 'licence_key' => $key];
}

/**
 * A sign-up from the website or the app, from checking the fields to the emails.
 * $userId is the signed-in account on the website; the app has none, so the work email finds or makes one.
 * @return array{ok: bool, message: string, affiliate?: array, licence_key?: ?string, created_account?: bool}
 */
function accountant_apply(array $in, ?int $userId = null, ?string $deviceId = null): array
{
    [$f, $error] = accountant_validate_application($in);
    if ($error !== null) {
        return ['ok' => false, 'message' => $error];
    }
    if (accountant_by_email($f['email']) !== null) {
        return ['ok' => false, 'message' => 'This email is already in Argo accountants. Sign in on the website to see your accountant dashboard.'];
    }

    $account = $userId !== null
        ? ['user_id' => $userId, 'created' => false, 'set_password_url' => null]
        : accountant_find_or_create_user($f['email'], $f['full_name']);
    try {
        $joined = accountant_join((int) $account['user_id'], $f, ($in['invite_code'] ?? '') !== '' ? (string) $in['invite_code'] : null);
    } catch (RuntimeException $e) {
        return ['ok' => false, 'message' => $e->getMessage()];
    }

    if ($deviceId !== null && $deviceId !== '' && $joined['licence_key'] !== null) {
        require_once __DIR__ . '/license_functions.php';
        $redeemed = redeem_premium_key($joined['licence_key'], $deviceId);
        if (empty($redeemed['success'])) {
            error_log('Accountant licence redeem failed for affiliate #' . $joined['affiliate']['id'] . ': ' . ($redeemed['message'] ?? ''));
        }
    }

    require_once __DIR__ . '/accountant_emails.php';
    send_accountant_welcome_email($joined['affiliate'], $f['email'], $joined['licence_key'], $account['set_password_url']);
    send_accountant_admin_notification_email($joined['affiliate'], $f['email']);

    return ['ok' => true, 'message' => 'Accountant mode is on.', 'affiliate' => $joined['affiliate'],
        'licence_key' => $joined['licence_key'], 'created_account' => $account['created']];
}

/** The address the accountant's website account uses, where their emails go. */
function accountant_account_email(array $affiliate): string
{
    global $pdo;
    $stmt = $pdo->prepare('SELECT email FROM community_users WHERE id = ?');
    $stmt->execute([$affiliate['user_id']]);
    return (string) ($stmt->fetchColumn() ?: $affiliate['payout_email']);
}

/** Links the client behind an invite code to the accountant who joined with it. */
function accountant_accept_invite(array $affiliate, string $inviteCode): bool
{
    global $pdo;
    $stmt = $pdo->prepare('SELECT * FROM accountant_invites WHERE invite_code = ? AND environment = ? AND accepted_at IS NULL');
    $stmt->execute([$inviteCode, current_environment()]);
    $invite = $stmt->fetch();
    if (!$invite) {
        return false;
    }
    $pdo->prepare('UPDATE accountant_invites SET accepted_at = NOW(), affiliate_id = ? WHERE id = ?')->execute([$affiliate['id'], $invite['id']]);
    accountant_link_client((int) $affiliate['id'], $invite['company_hash'], $invite['company_name'], $invite['owner_name'], 'invite', $invite['client_subscription_id'] ?: null);
    return true;
}

/** An accountant who joins without the code still gets every client who invited their address. */
function accountant_accept_invites_for_email(array $affiliate, string $email): int
{
    global $pdo;
    $stmt = $pdo->prepare('SELECT invite_code FROM accountant_invites WHERE accountant_email = ? AND environment = ? AND accepted_at IS NULL');
    $stmt->execute([strtolower(trim($email)), current_environment()]);
    $accepted = 0;
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $code) {
        $accepted += accountant_accept_invite($affiliate, (string) $code) ? 1 : 0;
    }
    return $accepted;
}

/** Records a new reward choice; it applies to referred customers who subscribe from now on. */
function accountant_set_reward_mode(array $affiliate, string $mode): void
{
    global $pdo;
    $mode = $mode === 'client_discount' ? 'client_discount' : 'payout';
    if (($affiliate['reward_mode'] ?? 'payout') === $mode) {
        return;
    }
    $pdo->prepare('UPDATE affiliates SET reward_mode = ? WHERE id = ? AND environment = ?')->execute([$mode, $affiliate['id'], current_environment()]);
    $pdo->prepare('INSERT INTO accountant_reward_changes (affiliate_id, reward_mode, environment) VALUES (?, ?, ?)')
        ->execute([$affiliate['id'], $mode, current_environment()]);
}

/** Moves the accountant to a new code, taking past clicks and attribution with it as the admin's rename does. */
function accountant_change_code(array $affiliate, string $code): ?string
{
    global $pdo;
    $code = accountant_normalize_code($code);
    $old = (string) $affiliate['source_code'];
    $new = accountant_source_code($code);
    if (!accountant_code_valid($code)) {
        return 'Your code must be 4 to 20 letters and digits.';
    }
    if ($new === $old) {
        return null;
    }
    if (accountant_code_taken($code, (int) $affiliate['id'])) {
        return 'That code is taken. Please choose another.';
    }
    $pdo->beginTransaction();
    try {
        $pdo->prepare('UPDATE affiliates SET source_code = ? WHERE id = ?')->execute([$new, $affiliate['id']]);
        $pdo->prepare('UPDATE referral_links SET source_code = ? WHERE source_code = ?')->execute([$new, $old]);
        $pdo->prepare('UPDATE referral_events SET source_code = ? WHERE source_code = ?')->execute([$new, $old]);
        $pdo->prepare('UPDATE referral_visits SET source_code = ? WHERE source_code = ?')->execute([$new, $old]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    return null;
}

/** Makes the referral_links row that turns the accountant's link on; dashboards join on it. */
function accountant_ensure_referral_link(array $affiliate): void
{
    global $pdo;
    $exists = $pdo->prepare('SELECT 1 FROM referral_links WHERE source_code = ? LIMIT 1');
    $exists->execute([$affiliate['source_code']]);
    if ($exists->fetchColumn()) {
        $pdo->prepare('UPDATE referral_links SET is_active = 1 WHERE source_code = ?')->execute([$affiliate['source_code']]);
        return;
    }
    $pdo->prepare('INSERT INTO referral_links (source_code, name, category, description, target_url, is_active) VALUES (?, ?, ?, ?, ?, 1)')
        ->execute([$affiliate['source_code'], (string) ($affiliate['firm_name'] ?: $affiliate['full_name']), 'affiliate', 'Argo accountants referral link', 'https://argorobots.com/downloads/']);
}

// ---------------------------------------------------------------------------
// Clients, levels and money
// ---------------------------------------------------------------------------

/** Adds or updates a client of an accountant, working out the credit once the client's subscription is known. */
function accountant_link_client(int $affiliateId, ?string $companyHash, ?string $companyName, ?string $ownerName, string $via, ?string $subscriptionId = null): void
{
    global $pdo;
    $env = current_environment();
    $row = null;
    if ($companyHash !== null) {
        $stmt = $pdo->prepare('SELECT * FROM accountant_clients WHERE affiliate_id = ? AND company_hash = ? AND environment = ?');
        $stmt->execute([$affiliateId, $companyHash, $env]);
        $row = $stmt->fetch() ?: null;
    }
    if ($row === null && $subscriptionId !== null) {
        $stmt = $pdo->prepare('SELECT * FROM accountant_clients WHERE affiliate_id = ? AND subscription_id = ? AND environment = ?');
        $stmt->execute([$affiliateId, $subscriptionId, $env]);
        $row = $stmt->fetch() ?: null;
    }

    if ($row === null) {
        $pdo->prepare('INSERT INTO accountant_clients (affiliate_id, company_hash, company_name, owner_name, linked_via, environment) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$affiliateId, $companyHash, $companyName ?: null, $ownerName ?: null, $via, $env]);
        $stmt = $pdo->prepare('SELECT * FROM accountant_clients WHERE id = ?');
        $stmt->execute([(int) $pdo->lastInsertId()]);
        $row = $stmt->fetch();
    } else {
        // A client kept by the accountant stays "kept", since that is what decides who holds the books.
        $pdo->prepare('UPDATE accountant_clients SET company_hash = COALESCE(company_hash, ?), company_name = COALESCE(?, company_name), owner_name = COALESCE(?, owner_name),
                linked_via = IF(? = \'kept\', \'kept\', linked_via) WHERE id = ?')
            ->execute([$companyHash, $companyName ?: null, $ownerName ?: null, $via, $row['id']]);
    }

    if ($subscriptionId !== null && empty($row['subscription_id'])) {
        accountant_attach_client_subscription($row, $subscriptionId);
    }
}

/** Ties a client row to the subscription that pays for it and works out whether it earns the reward. */
function accountant_attach_client_subscription(array $client, string $subscriptionId): void
{
    global $pdo;
    $stmt = $pdo->prepare('SELECT start_date FROM premium_subscriptions WHERE subscription_id = ? AND environment = ?');
    $stmt->execute([$subscriptionId, current_environment()]);
    $start = $stmt->fetchColumn();
    if ($start === false) {
        return;
    }
    $credit = accountant_client_credit((string) $client['linked_via'], (string) $client['linked_at'], (string) $start);
    try {
        $pdo->prepare('UPDATE accountant_clients SET subscription_id = ?, credited = ?, paying_before_link = ? WHERE id = ? AND subscription_id IS NULL')
            ->execute([$subscriptionId, $credit['credited'], $credit['paying_before_link'], $client['id']]);
    } catch (PDOException $e) {
        // The subscription already has its own row for this accountant, from the link.
        if ($e->getCode() !== '23000') {
            throw $e;
        }
    }
}

/** What a passing licence check tells us about a company file: which client rows its subscription pays for. */
function accountant_note_company_plan(string $companyHash, string $subscriptionId, ?string $companyName = null): void
{
    global $pdo;
    $env = current_environment();
    $stmt = $pdo->prepare('SELECT * FROM accountant_clients WHERE company_hash = ? AND environment = ? AND subscription_id IS NULL');
    $stmt->execute([$companyHash, $env]);
    foreach ($stmt->fetchAll() as $client) {
        accountant_attach_client_subscription($client, $subscriptionId);
    }
    // A client who came through the link is known by subscription first, and the company file fills in the name.
    $pdo->prepare('UPDATE accountant_clients SET company_hash = ?, company_name = COALESCE(company_name, ?)
        WHERE subscription_id = ? AND environment = ? AND company_hash IS NULL')
        ->execute([$companyHash, $companyName ?: null, $subscriptionId, $env]);
}

/** Adds a client row for every subscription that came through the accountant's link or code. */
function accountant_sync_referred_clients(array $affiliate): void
{
    global $pdo;
    $env = current_environment();
    $stmt = $pdo->prepare("SELECT e.subscription_id, MIN(e.created_at) AS linked_at
        FROM referral_events e
        WHERE e.event_type = 'premium_signup' AND e.source_code = ? AND e.environment = ? AND e.subscription_id IS NOT NULL
          AND NOT EXISTS (SELECT 1 FROM accountant_clients c WHERE c.affiliate_id = ? AND c.subscription_id = e.subscription_id AND c.environment = ?)
        GROUP BY e.subscription_id");
    $stmt->execute([$affiliate['source_code'], $env, $affiliate['id'], $env]);
    $insert = $pdo->prepare("INSERT IGNORE INTO accountant_clients (affiliate_id, linked_via, linked_at, subscription_id, credited, environment)
        VALUES (?, 'link', ?, ?, 1, ?)");
    foreach ($stmt->fetchAll() as $row) {
        $insert->execute([$affiliate['id'], $row['linked_at'], $row['subscription_id'], $env]);
    }
}

/**
 * Every client of an accountant with their plan and what each has earned the accountant or saved,
 * newest first. money is commission in payout mode and the client's saving in discount mode.
 */
function accountant_clients(array $affiliate): array
{
    global $pdo;
    $env = current_environment();
    accountant_sync_referred_clients($affiliate);

    $stmt = $pdo->prepare("SELECT c.*, ps.plan_tier, ps.billing_cycle, ps.start_date, ps.end_date, ps.user_id AS subscriber_id, " . premium_entitlement_columns('ps.') . ",
            cu.username AS subscriber_name,
            (SELECT MIN(p.created_at) FROM premium_subscription_payments p WHERE p.subscription_id = c.subscription_id AND p.environment = ? AND p.amount > 0) AS first_paid_at,
            (SELECT r.reward_mode FROM accountant_reward_changes r WHERE r.affiliate_id = c.affiliate_id AND r.environment = ? AND r.changed_at <= ps.start_date ORDER BY r.changed_at DESC, r.id DESC LIMIT 1) AS reward_mode_at_start
        FROM accountant_clients c
        LEFT JOIN premium_subscriptions ps ON ps.subscription_id = c.subscription_id AND ps.environment = c.environment
        LEFT JOIN community_users cu ON cu.id = ps.user_id
        WHERE c.affiliate_id = ? AND c.environment = ?
        ORDER BY c.linked_at DESC, c.id DESC");
    $stmt->execute([$env, $env, $affiliate['id'], $env]);
    $clients = $stmt->fetchAll();

    $sum = $pdo->prepare("SELECT COALESCE(SUM(GREATEST(amount, 0)), 0) FROM premium_subscription_payments
        WHERE subscription_id = ? AND environment = ? AND status = 'completed' AND created_at >= ? AND created_at < ?");
    $window = (int) $affiliate['commission_window_months'];
    foreach ($clients as &$client) {
        $client['on_premium'] = $client['subscription_id'] !== null && !empty($client['premium_entitled']);
        $client['reward_mode_at_start'] = $client['reward_mode_at_start'] ?? 'payout';
        $client['money'] = null;
        $client['money_until'] = null;
        $selfReferred = (int) ($client['subscriber_id'] ?? 0) === (int) $affiliate['user_id'];
        if ((int) $client['credited'] === 1 && $client['first_paid_at'] !== null && !$selfReferred) {
            $until = date('Y-m-d H:i:s', strtotime('+' . $window . ' months', strtotime($client['first_paid_at'])));
            $sum->execute([$client['subscription_id'], $env, $client['start_date'], $until]);
            $paid = (float) $sum->fetchColumn();
            $client['money'] = $client['reward_mode_at_start'] === 'client_discount'
                ? round($paid * ACCOUNTANT_DISCOUNT_PERCENT / (100 - ACCOUNTANT_DISCOUNT_PERCENT), 2)
                : round($paid * (float) $affiliate['commission_rate'], 2);
            $client['money_until'] = $until;
        }
    }
    return $clients;
}

/** Counts for the dashboard and the app: clients linked, on Premium, installs and joins through the link. */
function accountant_counts(array $affiliate, ?array $clients = null): array
{
    global $pdo;
    $clients ??= accountant_clients($affiliate);
    $onPremium = count(array_filter($clients, fn($c) => $c['on_premium']));
    $joined = count(array_filter($clients, fn($c) => $c['linked_via'] === 'link'));

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM referral_events WHERE source_code = ? AND environment = ? AND event_type = 'app_first_run'");
    $stmt->execute([$affiliate['source_code'], current_environment()]);
    $installs = (int) $stmt->fetchColumn();

    return [
        'clients_linked' => count($clients),
        'clients_on_premium' => $onPremium,
        'installs' => $installs,
        'joined_through_link' => $joined,
    ];
}

/** Works out the accountant's level from their paying clients and stores it when it changed. */
function accountant_refresh_level(array $affiliate, ?int $payingClients = null): ?string
{
    global $pdo;
    $payingClients ??= accountant_counts($affiliate)['clients_on_premium'];
    $level = accountant_level_for($payingClients, ($affiliate['status'] ?? '') === 'approved');
    if ($level !== ($affiliate['level'] ?? null)) {
        $pdo->prepare('UPDATE affiliates SET level = ? WHERE id = ? AND environment = ?')->execute([$level, $affiliate['id'], current_environment()]);
    }
    return $level;
}

/**
 * Commission for an accountant, split as affiliate_earnings_breakdown() splits it, over every client
 * who came through the link or code or is credited by invite or copy, leaving out the customers who
 * subscribed while the accountant gave the reward to clients.
 * @return array{eligible: float, pending: float}
 */
function accountant_earnings_breakdown(array $affiliate, string $environment): array
{
    global $pdo;
    $sql = "
        SELECT
          COALESCE(SUM(CASE WHEN t.seasoned = 1 THEN t.base ELSE 0 END), 0) AS eligible_base,
          COALESCE(SUM(CASE WHEN t.seasoned = 0 THEN t.base ELSE 0 END), 0) AS pending_base
        FROM (
            SELECT GREATEST(p.amount, 0) AS base,
                   CASE WHEN p.created_at <= DATE_SUB(NOW(), INTERVAL :hold DAY) THEN 1 ELSE 0 END AS seasoned
            FROM (
                SELECT subscription_id FROM referral_events
                WHERE event_type = 'premium_signup' AND source_code = :src AND environment = :env1 AND subscription_id IS NOT NULL
                UNION
                SELECT subscription_id FROM accountant_clients
                WHERE affiliate_id = :aid1 AND environment = :env2 AND credited = 1 AND subscription_id IS NOT NULL
            ) sub
            JOIN premium_subscriptions ps
              ON ps.subscription_id = sub.subscription_id AND ps.environment = :env3
             AND (ps.user_id IS NULL OR ps.user_id <> :aff_user)
            JOIN (
                SELECT subscription_id, MIN(created_at) AS first_paid_at FROM premium_subscription_payments
                WHERE environment = :env4 AND amount > 0 GROUP BY subscription_id
            ) fp ON fp.subscription_id = sub.subscription_id
            JOIN premium_subscription_payments p
              ON p.subscription_id = sub.subscription_id AND p.status = 'completed' AND p.environment = :env5
             AND p.created_at >= ps.start_date
             AND p.created_at < DATE_ADD(fp.first_paid_at, INTERVAL :win MONTH)
            WHERE COALESCE((SELECT r.reward_mode FROM accountant_reward_changes r
                            WHERE r.affiliate_id = :aid2 AND r.environment = :env6 AND r.changed_at <= ps.start_date
                            ORDER BY r.changed_at DESC, r.id DESC LIMIT 1), 'payout') = 'payout'
        ) t";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':hold' => affiliate_hold_days(), ':src' => $affiliate['source_code'], ':aid1' => $affiliate['id'], ':aid2' => $affiliate['id'],
        ':env1' => $environment, ':env2' => $environment, ':env3' => $environment, ':env4' => $environment, ':env5' => $environment, ':env6' => $environment,
        ':aff_user' => (int) $affiliate['user_id'], ':win' => (int) $affiliate['commission_window_months'],
    ]);
    $row = $stmt->fetch() ?: ['eligible_base' => 0, 'pending_base' => 0];
    $rate = (float) $affiliate['commission_rate'];
    return [
        'eligible' => round((float) $row['eligible_base'] * $rate, 2),
        'pending' => round((float) $row['pending_base'] * $rate, 2),
    ];
}

/** Money for the dashboard and the app: commission in payout mode, plus what referred customers saved in discount mode. */
function accountant_money(array $affiliate, ?array $clients = null): array
{
    $money = affiliate_money_summary($affiliate, current_environment());
    $clients ??= accountant_clients($affiliate);
    $saved = 0.0;
    foreach ($clients as $client) {
        if ($client['reward_mode_at_start'] === 'client_discount' && $client['money'] !== null) {
            $saved += $client['money'];
        }
    }
    return $money + ['saved_by_clients' => round($saved, 2), 'next_payout_date' => accountant_next_payout_date()];
}

/** The profile address in Find an Argo accountant. */
function accountant_profile_url(array $affiliate): string
{
    return site_url('/accountants/find/' . rawurlencode((string) $affiliate['directory_slug']) . '/');
}

/** Whether the accountant shows in Find an Argo accountant now. */
function accountant_is_listed(array $affiliate): bool
{
    return ($affiliate['status'] ?? '') === 'approved' && (int) ($affiliate['directory_listed'] ?? 0) === 1 && !empty($affiliate['directory_slug']);
}

/** Everything the licence screen shows, for status.php and the dashboard's own reads. */
function accountant_status_payload(array $affiliate, ?string $key = null): array
{
    $clients = accountant_clients($affiliate);
    $counts = accountant_counts($affiliate, $clients);
    $level = accountant_refresh_level($affiliate, $counts['clients_on_premium']);
    $money = accountant_money($affiliate, $clients);
    $state = accountant_state_for($affiliate);
    $code = accountant_code_from_source($affiliate['source_code']);
    $key ??= (string) $affiliate['licence_key'];
    $nextLevel = match ($level) {
        'verified' => ['silver', ACCOUNTANT_SILVER_CLIENTS],
        'silver' => ['gold', ACCOUNTANT_GOLD_CLIENTS],
        default => [null, null],
    };
    accountant_touch($affiliate);
    return [
        'status' => $state['state'],
        'declined_until' => $state['declined_until'],
        'level' => $level,
        'next_level' => $nextLevel[0],
        'next_level_clients' => $nextLevel[1],
        'name' => $affiliate['full_name'],
        'firm' => $affiliate['firm_name'],
        'email' => accountant_account_email($affiliate),
        'body' => accountant_body_label($affiliate),
        'membership_number' => $affiliate['membership_number'],
        'verified_on' => $affiliate['verified_at'] ? date('Y-m-d', strtotime((string) $affiliate['verified_at'])) : null,
        'code' => $code,
        'link' => $code !== null ? accountant_referral_display($code) : null,
        'link_url' => $code !== null ? accountant_referral_url($code) : null,
        'link_live' => $state['state'] === 'verified',
        'payout_email' => $affiliate['payout_email'],
        'payout_method' => payout_is_wise($affiliate) ? 'wise' : 'paypal',
        'payout_to' => payout_summary($affiliate),
        'reward_mode' => $affiliate['reward_mode'] === 'client_discount' ? 'give_to_clients' : 'pay_me',
        'clients_linked' => $counts['clients_linked'],
        'clients_on_premium' => $counts['clients_on_premium'],
        'referred_customers' => $counts['joined_through_link'],
        'installs' => $counts['installs'],
        'earned' => $money['earned'],
        'paid' => $money['paid'],
        'available' => max(0, $money['owed']),
        'pending' => $money['pending'],
        'saved_by_clients' => $money['saved_by_clients'],
        'next_payout' => $affiliate['reward_mode'] === 'client_discount' ? null : $money['next_payout_date'],
        'devices_used' => $key !== '' ? count(accountant_devices($key)) : 0,
        'device_limit' => ACCOUNTANT_MAX_COMPUTERS,
        'listed' => accountant_is_listed($affiliate),
        'listing' => accountant_profile_url($affiliate),
        'dashboard_url' => site_url('/community/affiliate/'),
    ];
}

/** Payouts go out on the first of each month. */
function accountant_next_payout_date(?string $today = null): string
{
    return date('Y-m-01', strtotime('first day of next month', strtotime($today ?? 'today')));
}

function accountant_touch(array $affiliate): void
{
    global $pdo;
    $pdo->prepare('UPDATE affiliates SET last_active_at = NOW() WHERE id = ?')->execute([$affiliate['id']]);
}

/** A licence check counts as activity for the directory order, at most once an hour so launches stay cheap. */
function accountant_touch_licence(string $key): void
{
    global $pdo;
    $pdo->prepare("UPDATE affiliates SET last_active_at = NOW() WHERE licence_key = ? AND kind = 'accountant' AND environment = ?
        AND (last_active_at IS NULL OR last_active_at < NOW() - INTERVAL 1 HOUR)")
        ->execute([$key, current_environment()]);
}

// ---------------------------------------------------------------------------
// The licence in the app
// ---------------------------------------------------------------------------

/** Whether the licence may run on this computer, keeping up to three and letting a fourth take the place of the one used longest ago. */
function accountant_device_admit(string $key, string $deviceId): void
{
    global $pdo;
    $stmt = $pdo->prepare('SELECT 1 FROM accountant_licence_devices WHERE subscription_key = ? AND device_id = ?');
    $stmt->execute([$key, $deviceId]);
    if ($stmt->fetchColumn()) {
        $pdo->prepare('UPDATE accountant_licence_devices SET last_seen_at = NOW() WHERE subscription_key = ? AND device_id = ?')->execute([$key, $deviceId]);
        return;
    }
    $count = $pdo->prepare('SELECT id FROM accountant_licence_devices WHERE subscription_key = ? ORDER BY last_seen_at ASC, id ASC');
    $count->execute([$key]);
    $ids = $count->fetchAll(PDO::FETCH_COLUMN);
    foreach (array_slice($ids, 0, max(0, count($ids) - ACCOUNTANT_MAX_COMPUTERS + 1)) as $id) {
        $pdo->prepare('DELETE FROM accountant_licence_devices WHERE id = ?')->execute([$id]);
    }
    $pdo->prepare('INSERT IGNORE INTO accountant_licence_devices (subscription_key, device_id) VALUES (?, ?)')->execute([$key, $deviceId]);
}

/** Whether a licence check from this computer passes; the computer the key was last activated on always does. */
function accountant_device_allowed(string $key, string $deviceId, ?string $lastActivated): bool
{
    global $pdo;
    $stmt = $pdo->prepare('SELECT 1 FROM accountant_licence_devices WHERE subscription_key = ? AND device_id = ?');
    $stmt->execute([$key, $deviceId]);
    if ($stmt->fetchColumn() || $lastActivated === $deviceId) {
        accountant_device_admit($key, $deviceId);
        return true;
    }
    return false;
}

function accountant_devices(string $key): array
{
    global $pdo;
    $stmt = $pdo->prepare('SELECT device_id, device_name, first_seen_at, last_seen_at FROM accountant_licence_devices WHERE subscription_key = ? ORDER BY last_seen_at DESC');
    $stmt->execute([$key]);
    return $stmt->fetchAll();
}

/** The accountant part of a licence check's answer. */
function accountant_licence_summary(string $key, ?array $affiliate = null): array
{
    $affiliate ??= accountant_by_licence_key($key);
    $state = accountant_state_for($affiliate);
    return [
        'state' => $state['state'],
        'declined_until' => $state['declined_until'],
        'level' => $affiliate['level'] ?? null,
        'code' => $affiliate !== null ? accountant_code_from_source($affiliate['source_code']) : null,
        'computers_max' => ACCOUNTANT_MAX_COMPUTERS,
        'computers_used' => count(accountant_devices($key)),
    ];
}

/**
 * The licence behind an app request, or null: the key must be redeemed, carry Premium now and be on
 * this computer. Accountant keys check their list of computers; a key a kept file holds answers only
 * to that file's marker.
 */
function accountant_api_licence(string $key, string $deviceId): ?array
{
    global $pdo;
    if ($key === '' || $deviceId === '') {
        return null;
    }
    $stmt = $pdo->prepare('SELECT subscription_key, device_id, subscription_id, redeemed_at, disabled_at FROM premium_subscription_keys WHERE subscription_key = ?');
    $stmt->execute([$key]);
    $row = $stmt->fetch();
    if (!$row || $row['redeemed_at'] === null || $row['disabled_at'] !== null) {
        return null;
    }
    $stmt = $pdo->prepare('SELECT subscription_id, plan_tier, status, end_date, start_date, user_id, email, auto_renew, ' . premium_entitlement_columns() . '
        FROM premium_subscriptions WHERE subscription_id = ? AND environment = ?');
    $stmt->execute([$row['subscription_id'], current_environment()]);
    $subscription = $stmt->fetch();
    if (!$subscription || !premium_subscription_entitled($subscription)) {
        return null;
    }
    $isAccountant = $subscription['plan_tier'] === 'accountant';
    $onDevice = $isAccountant ? accountant_device_allowed($key, $deviceId, $row['device_id']) : $row['device_id'] === $deviceId;
    if (!$onDevice) {
        return null;
    }
    $affiliate = $isAccountant ? accountant_by_licence_key($key) : null;
    if ($isAccountant && accountant_state_for($affiliate)['state'] === 'ended') {
        return null;
    }
    return ['key' => $key, 'subscription' => $subscription, 'is_accountant' => $isAccountant, 'affiliate' => $affiliate];
}

/**
 * The plan pass for a company file whose owner's Premium key just passed its check, and the date it runs to.
 * Also ties the company to any accountant who has it as a client, which is how invite and copy clients are credited.
 * @return array{plan_pass: ?string, plan_valid_until: string}|array{}
 */
function accountant_plan_pass_for_key(string $key, string $companyId, ?string $companyName = null): array
{
    global $pdo;
    require_once __DIR__ . '/plan_pass.php';
    $stmt = $pdo->prepare('SELECT s.subscription_id, s.plan_tier, s.end_date FROM premium_subscription_keys k
        JOIN premium_subscriptions s ON s.subscription_id = k.subscription_id AND s.environment = ?
        WHERE k.subscription_key = ?');
    $stmt->execute([current_environment(), $key]);
    $subscription = $stmt->fetch();
    if (!$subscription || $subscription['plan_tier'] === PREMIUM_ACCOUNTANT_TIER) {
        return [];
    }
    $companyName = $companyName !== null ? mb_substr(trim($companyName), 0, 200) : null;
    accountant_note_company_plan(accountant_company_hash($companyId), (string) $subscription['subscription_id'], $companyName ?: null);
    $plan = premium_plan_tier($subscription['plan_tier']);
    $validUntil = plan_pass_valid_until((string) $subscription['end_date'], ACCOUNTANT_PLAN_PASS_GRACE_DAYS);
    return ['plan_pass' => plan_pass_sign($companyId, $plan, $validUntil), 'plan_valid_until' => $validUntil];
}

// ---------------------------------------------------------------------------
// The directory
// ---------------------------------------------------------------------------

/** Listed, verified accountants matching the filters, Gold first, then Silver, then nearest to the place asked for, then the most recently active. */
function accountant_directory(array $filters = [], int $limit = 60): array
{
    global $pdo;
    $where = ["a.kind = 'accountant'", "a.status = 'approved'", 'a.directory_listed = 1', 'a.environment = ?'];
    $params = [current_environment()];
    foreach (['country' => 'a.country = ?', 'region' => 'a.region = ?'] as $field => $sql) {
        if (!empty($filters[$field])) {
            $where[] = $sql;
            $params[] = $filters[$field];
        }
    }
    foreach (['service' => 'a.services', 'language' => 'a.languages'] as $field => $column) {
        if (!empty($filters[$field])) {
            $where[] = "$column LIKE ?";
            $params[] = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $filters[$field]) . '%';
        }
    }
    $city = trim((string) ($filters['city'] ?? ''));
    $params[] = $city;
    $limit = max(1, min(200, $limit));
    $stmt = $pdo->prepare('SELECT a.* FROM affiliates a WHERE ' . implode(' AND ', $where) . "
        ORDER BY FIELD(a.level, 'gold', 'silver', 'verified') = 0, FIELD(a.level, 'gold', 'silver', 'verified'),
                 (a.city = ?) DESC, a.last_active_at DESC, a.id ASC
        LIMIT $limit");
    $stmt->execute($params);
    return $stmt->fetchAll();
}

// ---------------------------------------------------------------------------
// Transfers
// ---------------------------------------------------------------------------

function accountant_transfer_dir(): string
{
    return __DIR__ . '/storage/accountant-transfers';
}

function accountant_transfer_path(string $storedName): string
{
    return accountant_transfer_dir() . '/' . preg_replace('/[^a-f0-9]/', '', $storedName) . '.bin';
}

/** A download name without anything a file system or a header would choke on. */
function accountant_transfer_file_name(string $companyName, string $kind, string $date): string
{
    $name = trim(preg_replace('/[^\p{L}\p{N} &.,()\'-]+/u', ' ', $companyName) ?? '');
    $name = trim(preg_replace('/\s+/', ' ', $name) ?? '') ?: 'Argo Books';
    $extension = match ($kind) {
        'changes' => '.argochanges',
        'template' => '.argotemplate',
        'report' => '.argoreport',
        default => '.argocopy',
    };
    return mb_substr($name, 0, 80) . ' ' . $date . $extension;
}

function accountant_transfer_by_public_id(string $publicId): ?array
{
    global $pdo;
    $stmt = $pdo->prepare('SELECT * FROM accountant_transfers WHERE public_id = ? AND environment = ?');
    $stmt->execute([$publicId, current_environment()]);
    return $stmt->fetch() ?: null;
}

/** A transfer's state for the app, never with the file or its token. */
function accountant_transfer_public(array $t): array
{
    return [
        'transfer_id' => $t['public_id'],
        'kind' => $t['kind'],
        'copy_id' => $t['copy_id'],
        'company_name' => $t['company_name'],
        'owner_name' => $t['owner_name'],
        'file_name' => $t['file_name'],
        'size_bytes' => (int) $t['size_bytes'],
        'state' => $t['state'],
        'created_at' => $t['completed_at'] ?? $t['created_at'],
        'expires_at' => $t['expires_at'],
        'downloaded_at' => $t['downloaded_at'],
        'accepted_at' => $t['accepted_at'],
        'download_url' => $t['state'] === 'ready' && $t['download_token'] ? site_url('/api/accountant/transfer/download.php?token=' . $t['download_token']) : null,
    ];
}
