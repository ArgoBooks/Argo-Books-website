<?php
// What the admin partners page saves: partners, the accounts that open their dashboards, and checkout codes, each checked before it is written.

require_once __DIR__ . '/partners.php';

const PARTNER_ADMIN_PLANS = ['premium' => 'Premium', 'premium_payroll' => 'Premium with payroll'];

/** Whether a form checkbox was ticked. */
function partner_admin_ticked(array $post, string $name): int
{
    return !empty($post[$name]) ? 1 : 0;
}

/** A comma-separated list of email domains as the domain check stores it, or null with any domain that can't be one. */
function partner_admin_domains(string $raw): ?string
{
    $domains = [];
    foreach (preg_split('/[\s,;]+/', strtolower($raw)) as $domain) {
        $domain = ltrim(trim($domain), '@');
        if ($domain === '') {
            continue;
        }
        if (!preg_match('/^(?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,}$/', $domain)) {
            return null;
        }
        $domains[$domain] = true;
    }
    return implode(',', array_keys($domains));
}

/**
 * A partner form's values as the partners table stores them, and every problem with them.
 * @return array{values: array, errors: list<string>}
 */
function partner_admin_clean_partner(array $post): array
{
    $errors = [];
    $slug = strtolower(trim((string) ($post['slug'] ?? '')));
    if (!partner_slug_valid($slug) || strlen($slug) > 40) {
        $errors[] = in_array($slug, PARTNER_RESERVED_SLUGS, true)
            ? "The address can't be \"$slug\", because that folder is part of the site."
            : 'The address is 1 to 40 lowercase letters, digits or hyphens, starting and ending with a letter or digit.';
    }
    $name = trim((string) ($post['name'] ?? ''));
    if ($name === '' || mb_strlen($name) > 150) {
        $errors[] = 'Give the partner a name of up to 150 characters.';
    }
    $badgeText = strtoupper(trim((string) ($post['badge_text'] ?? '')));
    if (mb_strlen($badgeText) > 6) {
        $errors[] = 'The badge holds up to 6 letters.';
    }
    $badgeColor = (string) ($post['badge_color'] ?? 'emerald');
    if (!in_array($badgeColor, PARTNER_BADGE_COLORS, true)) {
        $badgeColor = 'emerald';
    }
    $source = strtolower(trim((string) ($post['source_code'] ?? '')));
    if ($source === '') {
        $source = $slug;
    }
    if (!preg_match('/^[a-z0-9_-]{2,100}$/', $source)) {
        $errors[] = 'The tracking code is 2 to 100 lowercase letters, digits, hyphens or underscores.';
    }
    $offer = ($post['offer'] ?? '') === 'code' ? 'code' : 'free_year';
    $discountId = (int) ($post['discount_id'] ?? 0) ?: null;
    if ($offer === 'code' && $discountId === null) {
        $errors[] = "Pick the checkout code this partner's offer uses.";
    }
    $months = filter_var($post['offer_months'] ?? 12, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 36]]);
    if ($months === false) {
        $errors[] = 'A member key gives 1 to 36 months.';
        $months = 12;
    }
    $plan = ($post['plan_tier'] ?? '') === 'premium_payroll' ? 'premium_payroll' : 'premium';
    $status = in_array($post['status'] ?? '', ['draft', 'live', 'ended'], true) ? $post['status'] : 'draft';

    $checkList = partner_admin_ticked($post, 'check_list');
    $checkNumber = partner_admin_ticked($post, 'check_number');
    $checkDomain = partner_admin_ticked($post, 'check_domain');
    $domains = partner_admin_domains((string) ($post['email_domains'] ?? ''));
    if ($domains === null) {
        $errors[] = 'Email domains are written like prairiebookkeepers.ca, separated by commas.';
        $domains = '';
    }
    if ($checkDomain === 1 && $domains === '') {
        $errors[] = 'The email domain check needs at least one domain.';
    }
    if ($offer === 'free_year' && $checkList + $checkNumber + $checkDomain === 0) {
        $errors[] = 'Turn on at least one member check, so the claim form can tell who is a member.';
    }
    $numberLabel = trim((string) ($post['number_label'] ?? '')) ?: 'Membership number';
    if (mb_strlen($numberLabel) > 60) {
        $errors[] = 'The membership number label is up to 60 characters.';
    }
    $numberExample = trim((string) ($post['number_example'] ?? ''));
    if (mb_strlen($numberExample) > 40) {
        $errors[] = 'The sample membership number is up to 40 characters.';
    }
    $reportName = trim((string) ($post['report_name'] ?? ''));
    $reportEmail = strtolower(trim((string) ($post['report_email'] ?? '')));
    if ($reportEmail !== '' && (!filter_var($reportEmail, FILTER_VALIDATE_EMAIL) || strlen($reportEmail) > 255)) {
        $errors[] = "The report contact's email isn't a valid address.";
    }
    if (mb_strlen($reportName) > 100) {
        $errors[] = "The report contact's name is up to 100 characters.";
    }

    return [
        'values' => [
            'slug' => $slug,
            'name' => $name,
            'badge_text' => $badgeText,
            'badge_color' => $badgeColor,
            'source_code' => $source,
            'offer' => $offer,
            'discount_id' => $offer === 'code' ? $discountId : null,
            'offer_months' => (int) $months,
            'plan_tier' => $plan,
            'status' => $status,
            'check_list' => $checkList,
            'check_number' => $checkNumber,
            'check_domain' => $checkDomain,
            'email_domains' => $domains === '' ? null : $domains,
            'number_label' => $numberLabel,
            'number_example' => $numberExample === '' ? null : $numberExample,
            'report_name' => $reportName === '' ? null : $reportName,
            'report_email' => $reportEmail === '' ? null : $reportEmail,
            'report_enabled' => partner_admin_ticked($post, 'report_enabled'),
        ],
        'errors' => $errors,
    ];
}

/**
 * The launched_at and ended_at a partner gets on moving to $status: launch is the first time it goes live and never moves after, and the end is set while it is ended.
 * @return array{launched_at: ?string, ended_at: ?string}
 */
function partner_admin_status_dates(?array $existing, string $status, string $now): array
{
    $launched = $existing['launched_at'] ?? null;
    $ended = $existing['ended_at'] ?? null;
    if ($status === 'live' && $launched === null) {
        $launched = $now;
    }
    if ($status === 'ended') {
        $ended ??= $now;
    } else {
        $ended = null;
    }
    return ['launched_at' => $launched, 'ended_at' => $ended];
}

/** Problems saving a partner that only the database can find: a taken address or tracking code, or a code offer pointing at another environment's code. */
function partner_admin_partner_conflicts(PDO $pdo, array $values, ?int $partnerId): array
{
    $env = current_environment();
    $errors = [];
    $stmt = $pdo->prepare('SELECT 1 FROM partners WHERE slug = ? AND environment = ? AND id <> ? LIMIT 1');
    $stmt->execute([$values['slug'], $env, $partnerId ?? 0]);
    if ($stmt->fetchColumn()) {
        $errors[] = 'Another partner already has that address.';
    }
    $stmt = $pdo->prepare('SELECT 1 FROM partners WHERE source_code = ? AND environment = ? AND id <> ? LIMIT 1');
    $stmt->execute([$values['source_code'], $env, $partnerId ?? 0]);
    if ($stmt->fetchColumn()) {
        $errors[] = 'Another partner already has that tracking code.';
    }
    // Referral links are shared by both environments, so only a link made for a partner can be reused.
    $stmt = $pdo->prepare("SELECT category FROM referral_links WHERE source_code = ? LIMIT 1");
    $stmt->execute([$values['source_code']]);
    $category = $stmt->fetchColumn();
    if ($category !== false && $category !== 'partner') {
        $errors[] = 'That tracking code already belongs to another referral link.';
    }
    if ($values['discount_id'] !== null) {
        $stmt = $pdo->prepare('SELECT 1 FROM checkout_discounts WHERE id = ? AND environment = ? LIMIT 1');
        $stmt->execute([$values['discount_id'], $env]);
        if (!$stmt->fetchColumn()) {
            $errors[] = 'That checkout code no longer exists.';
        }
    }
    return $errors;
}

/** Saves a partner, creating its referral link the first time, and returns its id. */
function partner_admin_save_partner(PDO $pdo, array $values, ?array $existing): int
{
    $env = current_environment();
    $dates = partner_admin_status_dates($existing, $values['status'], date('Y-m-d H:i:s'));
    $row = $values + $dates;
    $columns = array_keys($row);

    $pdo->beginTransaction();
    try {
        if ($existing === null) {
            $pdo->prepare('INSERT INTO partners (' . implode(', ', $columns) . ', environment) VALUES (' . implode(', ', array_fill(0, count($columns), '?')) . ', ?)')
                ->execute([...array_values($row), $env]);
            $id = (int) $pdo->lastInsertId();
        } else {
            $id = (int) $existing['id'];
            $set = implode(', ', array_map(fn($c) => "$c = ?", $columns));
            $pdo->prepare("UPDATE partners SET $set WHERE id = ? AND environment = ?")->execute([...array_values($row), $id, $env]);
        }
        $link = $pdo->prepare('SELECT 1 FROM referral_links WHERE source_code = ? LIMIT 1');
        $link->execute([$values['source_code']]);
        if (!$link->fetchColumn()) {
            $pdo->prepare("INSERT INTO referral_links (source_code, name, category, description, target_url, is_active) VALUES (?, ?, 'partner', ?, ?, 1)")
                ->execute([$values['source_code'], $values['name'], 'Partner page and tracking link', site_url('partners/' . $values['slug'] . '/')]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    return $id;
}

/** Links the account with this email or username to a partner's dashboard; returns a problem to show, or null once linked. */
function partner_admin_link_user(PDO $pdo, int $partnerId, string $login): ?string
{
    $login = trim($login);
    if ($login === '') {
        return 'Enter the email or username of an Argo account.';
    }
    if (partner_by_id($pdo, $partnerId) === null) {
        return 'That partner no longer exists.';
    }
    $stmt = $pdo->prepare('SELECT id FROM community_users WHERE email = ? OR username = ? LIMIT 2');
    $stmt->execute([$login, $login]);
    $ids = $stmt->fetchAll(PDO::FETCH_COLUMN);
    if (count($ids) !== 1) {
        return $ids === [] ? 'No Argo account has that email or username. They sign up on the site first.' : 'That matches more than one account. Use the email instead.';
    }
    $pdo->prepare('INSERT IGNORE INTO partner_users (partner_id, user_id) VALUES (?, ?)')->execute([$partnerId, (int) $ids[0]]);
    return null;
}

function partner_admin_unlink_user(PDO $pdo, int $partnerId, int $userId): void
{
    if (partner_by_id($pdo, $partnerId) !== null) {
        $pdo->prepare('DELETE FROM partner_users WHERE partner_id = ? AND user_id = ?')->execute([$partnerId, $userId]);
    }
}

/**
 * A checkout code form's values as checkout_discounts stores them, and every problem with them.
 * @return array{values: array, errors: list<string>}
 */
function partner_admin_clean_discount(array $post): array
{
    $errors = [];
    $code = checkout_discount_normalise_code((string) ($post['code'] ?? ''));
    if ($code === '') {
        $errors[] = 'A code is 2 to 40 letters, digits or hyphens.';
    }
    $type = (string) ($post['code_type'] ?? 'partner');
    if (!array_key_exists($type, checkout_discount_types())) {
        $errors[] = "That isn't a kind of code the checkout knows.";
        $type = 'partner';
    }
    $partnerId = (int) ($post['partner_id'] ?? 0) ?: null;
    if ($type === 'partner' && $partnerId === null) {
        $errors[] = 'Pick the partner this code belongs to.';
    }
    $ownerRef = trim((string) ($post['owner_ref'] ?? ''));
    if (mb_strlen($ownerRef) > 100) {
        $errors[] = 'The owner is up to 100 characters.';
    }
    $label = trim((string) ($post['label'] ?? ''));
    if ($label === '' || mb_strlen($label) > 150) {
        $errors[] = 'Give the code a label of up to 150 characters, such as the organisation whose offer it is.';
    }
    $free = filter_var($post['free_months'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 24]]);
    if ($free === false) {
        $errors[] = 'Free months are 0 to 24.';
        $free = 0;
    }
    $percentRaw = trim((string) ($post['percent_off'] ?? '0'));
    $percent = is_numeric($percentRaw) ? round((float) $percentRaw, 2) : -1.0;
    if ($percent < 0 || $percent > 100) {
        $errors[] = 'The percentage off is 0 to 100.';
        $percent = 0.0;
    }
    $monthsRaw = trim((string) ($post['percent_off_months'] ?? ''));
    $months = null;
    if ($monthsRaw !== '') {
        $months = filter_var($monthsRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 255]]);
        if ($months === false) {
            $errors[] = 'The percentage lasts 1 to 255 months, or leave it blank for as long as they subscribe.';
            $months = null;
        }
    }
    if ($free === 0 && $percent == 0.0) {
        $errors[] = 'A code needs free months, a percentage off, or both.';
    }
    if ($percent > 0 && $months !== null && $months <= $free) {
        $errors[] = 'The percentage would end before the free months do. Its months count from checkout, free months included.';
    }
    if ($percent >= 100 && $months === null) {
        $errors[] = '100% off for as long as they subscribe makes Premium free for good. Set how many months it lasts.';
    }
    $plans = array_values(array_intersect(array_keys(PARTNER_ADMIN_PLANS), (array) ($post['plans'] ?? [])));
    if ($plans === []) {
        $errors[] = 'Pick at least one plan the code works on.';
    }
    $expiresRaw = trim((string) ($post['expires_at'] ?? ''));
    $expires = null;
    if ($expiresRaw !== '') {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $expiresRaw);
        if ($date === false || $date->format('Y-m-d') !== $expiresRaw) {
            $errors[] = 'The end date is written as YYYY-MM-DD.';
        } else {
            $expires = $date->format('Y-m-d') . ' 23:59:59';
        }
    }

    return [
        'values' => [
            'code' => $code,
            'code_type' => $type,
            'partner_id' => $partnerId,
            'owner_ref' => $ownerRef === '' ? null : $ownerRef,
            'label' => $label,
            'free_months' => (int) $free,
            'percent_off' => $percent,
            'percent_off_months' => $months === null ? null : (int) $months,
            'plans' => implode(',', $plans),
            'new_customers_only' => partner_admin_ticked($post, 'new_customers_only'),
            'active' => partner_admin_ticked($post, 'active'),
            'expires_at' => $expires,
        ],
        'errors' => $errors,
    ];
}

/** Problems saving a code that only the database can find: a code already in use, or a partner from the other environment. */
function partner_admin_discount_conflicts(PDO $pdo, array $values, ?int $discountId): array
{
    $errors = [];
    $stmt = $pdo->prepare('SELECT 1 FROM checkout_discounts WHERE code = ? AND environment = ? AND id <> ? LIMIT 1');
    $stmt->execute([$values['code'], current_environment(), $discountId ?? 0]);
    if ($stmt->fetchColumn()) {
        $errors[] = 'That code is already in use.';
    }
    if ($values['partner_id'] !== null && partner_by_id($pdo, (int) $values['partner_id']) === null) {
        $errors[] = 'That partner no longer exists.';
    }
    return $errors;
}

/** Saves a checkout code and returns its id. */
function partner_admin_save_discount(PDO $pdo, array $values, ?int $discountId): int
{
    $env = current_environment();
    $columns = array_keys($values);
    if ($discountId === null) {
        $pdo->prepare('INSERT INTO checkout_discounts (' . implode(', ', $columns) . ', environment) VALUES (' . implode(', ', array_fill(0, count($columns), '?')) . ', ?)')
            ->execute([...array_values($values), $env]);
        return (int) $pdo->lastInsertId();
    }
    $set = implode(', ', array_map(fn($c) => "$c = ?", $columns));
    $pdo->prepare("UPDATE checkout_discounts SET $set WHERE id = ? AND environment = ?")->execute([...array_values($values), $discountId, $env]);
    return $discountId;
}

/** What a code charges, monthly and yearly, at the Canadian Premium price, as the review page words it. */
function partner_admin_discount_preview(array $discount): array
{
    $preview = [];
    foreach (['monthly', 'yearly'] as $cycle) {
        $schedule = checkout_discount_schedule($discount, premium_plan_price('premium', $cycle), $cycle, 'CAD', time());
        $preview[$cycle] = checkout_discount_summary($schedule);
    }
    return $preview;
}
