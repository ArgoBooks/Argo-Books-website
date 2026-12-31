<?php
// How affiliates and Argo accountants are paid: PayPal, or Wise by email or to encrypted details, following the Wise pages in read-me/sources/wise-payouts/.

require_once __DIR__ . '/../../db_connect.php';

// BDT, COP and PKR are left out because Wise sends them no business payments, and CNY because Wise sends it from only a few countries.
/** @return array<string, array{name: string, fields?: list<string>, note?: string}> each currency Wise can pay a partner in, with the details it needs where it cannot pay by email */
function wise_payout_currencies(): array
{
    return [
        'AED' => ['name' => 'UAE dirham'],
        'ARS' => ['name' => 'Argentine peso'],
        'AUD' => ['name' => 'Australian dollar'],
        'BRL' => ['name' => 'Brazilian real'],
        'CAD' => ['name' => 'Canadian dollar'],
        'CHF' => ['name' => 'Swiss franc'],
        'CLP' => ['name' => 'Chilean peso'],
        'CRC' => ['name' => 'Costa Rican colón'],
        'CZK' => ['name' => 'Czech koruna'],
        'DKK' => ['name' => 'Danish krone'],
        'EGP' => ['name' => 'Egyptian pound'],
        'EUR' => ['name' => 'Euro'],
        'GBP' => ['name' => 'British pound'],
        'GEL' => ['name' => 'Georgian lari'],
        'GHS' => ['name' => 'Ghanaian cedi', 'fields' => ['account_name', 'mobile_network', 'mobile_number']],
        'HKD' => ['name' => 'Hong Kong dollar'],
        'HUF' => ['name' => 'Hungarian forint'],
        'IDR' => ['name' => 'Indonesian rupiah'],
        'ILS' => ['name' => 'Israeli shekel'],
        'INR' => ['name' => 'Indian rupee'],
        'JPY' => ['name' => 'Japanese yen'],
        'KES' => ['name' => 'Kenyan shilling'],
        'KRW' => ['name' => 'South Korean won'],
        'LKR' => ['name' => 'Sri Lankan rupee', 'fields' => ['account_name', 'bank_name', 'branch', 'account_number']],
        'MAD' => ['name' => 'Moroccan dirham'],
        'MXN' => ['name' => 'Mexican peso'],
        'MYR' => ['name' => 'Malaysian ringgit'],
        'NGN' => ['name' => 'Nigerian naira'],
        'NOK' => ['name' => 'Norwegian krone'],
        'NPR' => ['name' => 'Nepalese rupee'],
        'NZD' => ['name' => 'New Zealand dollar'],
        'PHP' => ['name' => 'Philippine peso'],
        'PLN' => ['name' => 'Polish złoty'],
        'RON' => ['name' => 'Romanian leu'],
        'SEK' => ['name' => 'Swedish krona'],
        'SGD' => ['name' => 'Singapore dollar'],
        'THB' => ['name' => 'Thai baht'],
        'TRY' => ['name' => 'Turkish lira'],
        'TZS' => ['name' => 'Tanzanian shilling'],
        'UAH' => ['name' => 'Ukrainian hryvnia', 'fields' => ['account_name', 'iban', 'address']],
        'UGX' => ['name' => 'Ugandan shilling'],
        'USD' => ['name' => 'US dollar', 'note' => 'Wise pays US dollars by email into a Wise account or a bank account in the US.'],
        'UYU' => ['name' => 'Uruguayan peso'],
        'VND' => ['name' => 'Vietnamese dong'],
        'ZAR' => ['name' => 'South African rand'],
    ];
}

/** Every detail field the bank form can ask for, with its label and the hint under it. */
function wise_payout_fields(): array
{
    return [
        'account_name' => ['label' => 'Full name on the account', 'hint' => ''],
        'bank_name' => ['label' => 'Bank', 'hint' => ''],
        'branch' => ['label' => 'Branch', 'hint' => ''],
        'account_number' => ['label' => 'Account number', 'hint' => '6 to 15 digits.'],
        'iban' => ['label' => 'IBAN', 'hint' => 'Starts with UA, 29 characters.'],
        'address' => ['label' => 'Your address', 'hint' => 'Street, city and postcode.'],
        'mobile_network' => ['label' => 'Mobile wallet', 'hint' => ''],
        'mobile_number' => ['label' => 'Mobile number', 'hint' => 'The number of the wallet, such as 024 123 4567.'],
    ];
}

/** Wise pays Ghanaian cedis only to these mobile wallets. */
const WISE_GHS_NETWORKS = ['MTN', 'Airtel-Tigo', 'Telecel'];

/** The detail fields Wise needs for a currency, or an empty list when Wise pays it by email. */
function wise_payout_detail_fields(string $currency): array
{
    return wise_payout_currencies()[strtoupper($currency)]['fields'] ?? [];
}

function wise_payout_by_email(string $currency): bool
{
    return isset(wise_payout_currencies()[strtoupper($currency)]) && wise_payout_detail_fields($currency) === [];
}

/** The detail whose last four characters stand for the saved details everywhere after saving. */
function wise_payout_key_field(string $currency): ?string
{
    foreach (['account_number', 'iban', 'mobile_number'] as $field) {
        if (in_array($field, wise_payout_detail_fields($currency), true)) {
            return $field;
        }
    }
    return null;
}

function payout_last4(string $value): string
{
    return mb_substr(preg_replace('/\s+/', '', $value) ?? '', -4);
}

/** True when a Ukrainian IBAN passes the ISO 13616 check digits. */
function payout_iban_valid(string $iban): bool
{
    if (!preg_match('/^UA\d{27}$/', $iban)) {
        return false;
    }
    $digits = '';
    foreach (str_split(substr($iban, 4) . substr($iban, 0, 4)) as $char) {
        $digits .= ctype_alpha($char) ? (string) (ord($char) - 55) : $char;
    }
    $remainder = 0;
    foreach (str_split($digits, 7) as $chunk) {
        $remainder = (int) ($remainder . $chunk) % 97;
    }
    return $remainder === 1;
}

/** A Ghana mobile number as +233 and nine digits, or null when it is not one. */
function payout_ghana_mobile(string $raw): ?string
{
    $digits = preg_replace('/\D+/', '', $raw) ?? '';
    if (preg_match('/^0(\d{9})$/', $digits, $m) || preg_match('/^233(\d{9})$/', $digits, $m)) {
        return '+233' . $m[1];
    }
    return null;
}

/** Cleans one posted detail field and returns [value, error message or null]. */
function payout_clean_detail(string $field, string $raw): array
{
    $text = trim(preg_replace('/[[:cntrl:]]+/', ' ', $raw) ?? '');
    switch ($field) {
        case 'account_name':
            $text = mb_substr($text, 0, 150);
            return [$text, $text === '' ? 'Enter the full name on the account.' : null];
        case 'bank_name':
            $text = mb_substr($text, 0, 150);
            return [$text, $text === '' ? 'Enter the name of your bank.' : null];
        case 'branch':
            $text = mb_substr($text, 0, 150);
            return [$text, $text === '' ? 'Enter your bank branch.' : null];
        case 'address':
            $text = mb_substr($text, 0, 300);
            return [$text, $text === '' ? 'Enter your address.' : null];
        case 'account_number':
            $digits = preg_replace('/[\s-]+/', '', $text) ?? '';
            return [$digits, preg_match('/^\d{6,15}$/', $digits) ? null : 'Your account number should be 6 to 15 digits.'];
        case 'iban':
            $iban = strtoupper(preg_replace('/\s+/', '', $text) ?? '');
            return [$iban, payout_iban_valid($iban) ? null : 'That IBAN does not look right. It starts with UA and has 29 characters.'];
        case 'mobile_network':
            $network = null;
            foreach (WISE_GHS_NETWORKS as $name) {
                if (strcasecmp($name, $text) === 0) {
                    $network = $name;
                }
            }
            return [$network ?? '', $network === null ? 'Choose your mobile wallet.' : null];
        case 'mobile_number':
            $number = payout_ghana_mobile($text);
            return [$number ?? $text, $number === null ? 'Enter a Ghana mobile number, such as 024 123 4567.' : null];
    }
    return ['', null];
}

/**
 * Checks a payout choice from a dashboard or the application form and returns [clean choice, error message or null].
 * @param array $in payout_method, paypal_email, wise_currency, wise_email, and wise_<field> for each detail field
 * @param ?array $current the partner's row, whose saved details stay when the detail fields come back empty for the same currency
 * @return array{0: ?array{payout_method: string, payout_email: ?string, payout_currency: ?string, details: ?array, keep_details: bool}, 1: ?string}
 */
function payout_validate(array $in, ?array $current = null): array
{
    $email = fn(string $key) => strtolower(trim((string) ($in[$key] ?? '')));
    if (($in['payout_method'] ?? 'paypal') !== 'wise') {
        $paypal = $email('paypal_email');
        if (!filter_var($paypal, FILTER_VALIDATE_EMAIL) || strlen($paypal) > 255) {
            return [null, 'Enter the PayPal email your payouts should go to.'];
        }
        return [['payout_method' => 'paypal', 'payout_email' => $paypal, 'payout_currency' => null, 'details' => null, 'keep_details' => false], null];
    }

    $currency = strtoupper(trim((string) ($in['wise_currency'] ?? '')));
    if (!isset(wise_payout_currencies()[$currency])) {
        return [null, 'Choose the currency you want Wise to pay you in.'];
    }
    if (wise_payout_by_email($currency)) {
        $wise = $email('wise_email');
        if (!filter_var($wise, FILTER_VALIDATE_EMAIL) || strlen($wise) > 255) {
            return [null, 'Enter the email address Wise should send your payouts to.'];
        }
        return [['payout_method' => 'wise', 'payout_email' => $wise, 'payout_currency' => $currency, 'details' => null, 'keep_details' => false], null];
    }

    $fields = wise_payout_detail_fields($currency);
    $given = array_filter($fields, fn($field) => trim((string) ($in['wise_' . $field] ?? '')) !== '');
    $contact = $current['payout_email'] ?? null;
    if ($given === [] && $current !== null && ($current['payout_method'] ?? '') === 'wise'
        && ($current['payout_currency'] ?? '') === $currency && !empty($current['payout_details'])) {
        return [['payout_method' => 'wise', 'payout_email' => $contact, 'payout_currency' => $currency, 'details' => null, 'keep_details' => true], null];
    }

    $details = [];
    foreach ($fields as $field) {
        [$value, $error] = payout_clean_detail($field, (string) ($in['wise_' . $field] ?? ''));
        if ($error !== null) {
            return [null, $error];
        }
        $details[$field] = $value;
    }
    return [['payout_method' => 'wise', 'payout_email' => $contact, 'payout_currency' => $currency, 'details' => $details, 'keep_details' => false], null];
}

/** The values for payout_method, payout_email, payout_currency, payout_details and payout_details_last4; a choice without details clears saved ones, which are no longer needed. */
function payout_columns(array $choice): array
{
    $details = $choice['details'];
    $key = $details !== null ? wise_payout_key_field((string) $choice['payout_currency']) : null;
    return [
        $choice['payout_method'],
        $choice['payout_email'],
        $choice['payout_currency'],
        $details !== null ? portal_encrypt(json_encode($details, JSON_UNESCAPED_UNICODE)) : null,
        $key !== null ? payout_last4((string) $details[$key]) : null,
    ];
}

/** Saves a clean choice on the partner's row. */
function payout_save(array $affiliate, array $choice): void
{
    global $pdo;
    $env = current_environment();
    if ($choice['keep_details']) {
        $pdo->prepare("UPDATE affiliates SET payout_method = 'wise', payout_currency = ? WHERE id = ? AND environment = ?")
            ->execute([$choice['payout_currency'], $affiliate['id'], $env]);
        return;
    }
    $pdo->prepare('UPDATE affiliates SET payout_method = ?, payout_email = ?, payout_currency = ?, payout_details = ?, payout_details_last4 = ? WHERE id = ? AND environment = ?')
        ->execute([...payout_columns($choice), $affiliate['id'], $env]);
}

function payout_is_wise(array $affiliate): bool
{
    return ($affiliate['payout_method'] ?? '') === 'wise';
}

/** True when this partner is paid by Wise to saved details rather than to an email address. */
function payout_uses_details(array $affiliate): bool
{
    return payout_is_wise($affiliate) && !empty($affiliate['payout_details']);
}

/** "PayPal" or "Wise", for headings and the payout history. */
function payout_method_label(array $affiliate): string
{
    return payout_is_wise($affiliate) ? 'Wise' : 'PayPal';
}

/** Where the next payout goes, in words, with saved details shown only by their last four characters. Plain text for the caller to escape. */
function payout_destination(array $affiliate): string
{
    if (!payout_uses_details($affiliate)) {
        return (string) ($affiliate['payout_email'] ?? '');
    }
    $what = match (wise_payout_key_field((string) $affiliate['payout_currency'])) {
        'iban' => 'the IBAN',
        'mobile_number' => 'the mobile wallet',
        default => 'the bank account',
    };
    return $what . ' ending ' . (string) ($affiliate['payout_details_last4'] ?? '');
}

/** One line for dashboards and the admin, such as "Wise in EUR to ana@example.com" or "PayPal to ana@example.com". */
function payout_summary(array $affiliate): string
{
    $to = payout_destination($affiliate);
    $how = payout_is_wise($affiliate) ? 'Wise in ' . $affiliate['payout_currency'] : 'PayPal';
    return $to !== '' ? $how . ' to ' . $to : $how;
}

/** @return ?array<string, string> the saved details in full, labelled, for the owner to copy into Wise; null when there are none or they cannot be read */
function payout_reveal_details(array $affiliate): ?array
{
    if (!payout_uses_details($affiliate)) {
        return null;
    }
    try {
        $details = json_decode(portal_decrypt((string) $affiliate['payout_details']), true);
    } catch (RuntimeException $e) {
        error_log('Payout details for affiliate #' . ($affiliate['id'] ?? '?') . ' could not be read: ' . $e->getMessage());
        return null;
    }
    if (!is_array($details)) {
        return null;
    }
    $labels = wise_payout_fields();
    $out = [];
    foreach ($details as $field => $value) {
        $out[$labels[$field]['label'] ?? $field] = (string) $value;
    }
    return $out;
}

/** The values the payout form starts with: what was just posted after an error, otherwise the partner's saved choice. */
function payout_form_state(?array $affiliate, array $post, string $fallbackEmail): array
{
    $saved = $affiliate ?? [];
    $savedEmail = (string) ($saved['payout_email'] ?? '') ?: $fallbackEmail;
    $posted = isset($post['payout_method']);
    $state = [
        'method' => $posted ? (($post['payout_method'] ?? '') === 'wise' ? 'wise' : 'paypal') : (payout_is_wise($saved) ? 'wise' : 'paypal'),
        'paypal_email' => $posted ? (string) ($post['paypal_email'] ?? '') : $savedEmail,
        'wise_email' => $posted ? (string) ($post['wise_email'] ?? '') : $savedEmail,
        'currency' => $posted ? strtoupper((string) ($post['wise_currency'] ?? '')) : (string) ($saved['payout_currency'] ?? ''),
        'saved_currency' => payout_uses_details($saved) ? (string) $saved['payout_currency'] : null,
        'saved_destination' => payout_uses_details($saved) ? payout_destination($saved) : null,
        'details' => [],
    ];
    foreach (array_keys(wise_payout_fields()) as $field) {
        $state['details'][$field] = $posted ? (string) ($post['wise_' . $field] ?? '') : '';
    }
    return $state;
}
