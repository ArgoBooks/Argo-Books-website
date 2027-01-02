<?php
/**
 * Payment Portal Helper Functions
 *
 * Shared functionality for the customer payment portal.
 * Handles token management, database operations, rate limiting,
 * and payment processing for published invoices.
 */

require_once __DIR__ . '/../../db_connect.php';
require_once __DIR__ . '/../../smtp_mailer.php';
require_once __DIR__ . '/../../rate_limit_helper.php';
require_once __DIR__ . '/../../config/pricing.php';
require_once __DIR__ . '/../../premium_entitlement.php';
require_once __DIR__ . '/../../shared/currencies.php';
require_once __DIR__ . '/_provider_amounts.php';
require_once __DIR__ . '/_razorpay.php';
require_once __DIR__ . '/../../made_with_argo.php';

/**
 * Generate a cryptographically secure token (48-character hex string = 192 bits of entropy)
 *
 * @return string 48-character hex token
 */
function generate_portal_token(): string
{
    return bin2hex(random_bytes(24));
}

/**
 * Generate a human-readable payment reference number
 *
 * @return string Reference number (e.g., "PAY-20250213-A3B7C9")
 */
function generate_reference_number(): string
{
    $date = date('Ymd');
    $random = strtoupper(bin2hex(random_bytes(3)));
    return "PAY-{$date}-{$random}";
}

/**
 * Authenticate an API request using the portal API key.
 * Supports both X-Api-Key and Authorization: Bearer headers.
 *
 * @return array|null Returns company data if valid, null otherwise
 */
function authenticate_portal_request(): ?array
{
    $providedApiKey = '';
    if (!empty($_SERVER['HTTP_X_API_KEY'])) {
        $providedApiKey = $_SERVER['HTTP_X_API_KEY'];
    } elseif (!empty($_SERVER['HTTP_AUTHORIZATION'])) {
        $authHeader = $_SERVER['HTTP_AUTHORIZATION'];
        if (preg_match('/Bearer\s+(.+)/i', $authHeader, $matches)) {
            $providedApiKey = $matches[1];
        }
    }

    if (empty($providedApiKey)) {
        return null;
    }

    $apiKeyHash = hash('sha256', $providedApiKey);
    global $pdo;
    if ($pdo === null) {
        error_log('authenticate_portal_request: database connection unavailable');
        return null;
    }

    try {
        $stmt = $pdo->prepare('SELECT * FROM portal_companies WHERE api_key_hash = ? LIMIT 1');
        $stmt->execute([$apiKeyHash]);
        $company = $stmt->fetch();
    } catch (PDOException $e) {
        error_log('authenticate_portal_request: DB error: ' . $e->getMessage());
        return null;
    }

    return $company ?: null;
}

/**
 * Authenticate an API request using a premium license key.
 * Supports X-License-Key header and Authorization: Bearer header.
 *
 * @return array|null Returns ['license_key_hash' => string, 'subscription_id' => string] if valid, null otherwise
 */
function authenticate_license_request(): ?array
{
    $licenseKey = '';
    if (!empty($_SERVER['HTTP_X_LICENSE_KEY'])) {
        $licenseKey = $_SERVER['HTTP_X_LICENSE_KEY'];
    } elseif (!empty($_SERVER['HTTP_AUTHORIZATION'])) {
        $authHeader = $_SERVER['HTTP_AUTHORIZATION'];
        if (preg_match('/Bearer\s+(.+)/i', $authHeader, $matches)) {
            $licenseKey = $matches[1];
        }
    }

    if (empty($licenseKey)) {
        return null;
    }

    global $pdo;
    if ($pdo === null) {
        error_log("License authentication failed: database connection unavailable");
        return null;
    }
    try {
        $stmt = $pdo->prepare("
            SELECT subscription_key, subscription_id, redeemed_at
            FROM premium_subscription_keys
            WHERE subscription_key = ?
        ");
        $stmt->execute([$licenseKey]);
        $premiumKey = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$premiumKey || $premiumKey['redeemed_at'] === null) {
            return null;
        }

        $stmt = $pdo->prepare("
            SELECT status, end_date, auto_renew, " . premium_entitlement_columns() . "
            FROM premium_subscriptions
            WHERE subscription_id = ? AND environment = ?
        ");
        $stmt->execute([$premiumKey['subscription_id'], current_environment()]);
        $subscription = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$subscription || !premium_subscription_entitled($subscription)) {
            return null;
        }

        return [
            'license_key_hash' => hash('sha256', $licenseKey),
            'subscription_id' => $premiumKey['subscription_id'],
        ];
    } catch (PDOException $e) {
        error_log("License authentication error: " . $e->getMessage());
        return null;
    }
}

/**
 * Authenticate a request using a device ID (for free features like Google Sheets).
 * Uses X-Device-Id header.
 *
 * @return string|null Device ID hash if present, null otherwise
 */
function authenticate_device_request(): ?string
{
    $deviceId = $_SERVER['HTTP_X_DEVICE_ID'] ?? '';
    if (empty($deviceId)) {
        return null;
    }
    return hash('sha256', $deviceId);
}

/**
 * Records a failed token lookup against the caller's IP.
 * Used by portal/invoice.php and portal/index.php for failed token lookups.
 */
function record_failed_lookup(string $ip): void
{
    rate_limit_record('portal_lookup', $ip, 'portal');
}

/**
 * Check and enforce rate limiting for payment endpoints, per IP (RL_PAYMENT_* in .env).
 * Atomically checks the limit and records the attempt in one statement so
 * concurrent requests can't bypass the limit.
 * Sends a 429 response and exits if rate limited.
 */
function enforce_payment_rate_limit(): void
{
    if (rate_limit_hit('payment', get_client_ip())) {
        send_rate_limited_response(
            'payment',
            'Too many payment attempts. Please try again in ' . rate_limit_wait_phrase('payment') . '.'
        );
    }
}

/** The plan the business was on when it last published the invoice, read only while the line is switched on; null when the app named none. */
function portal_invoice_free_plan(PDO $pdo, int $invoiceRowId): ?bool
{
    if (!made_with_line_enabled()) {
        return null;
    }
    try {
        $stmt = $pdo->prepare('SELECT free_plan FROM portal_invoices WHERE id = ? LIMIT 1');
        $stmt->execute([$invoiceRowId]);
        $row = $stmt->fetch();
    } catch (PDOException $e) {
        // An email still goes out with its usual footer when the plan cannot be read.
        error_log('portal_invoice_free_plan: ' . $e->getMessage());
        return null;
    }
    return $row ? made_with_line_stored_plan($row) : null;
}

/**
 * Get invoice data by invoice token (for customer-facing page)
 *
 * @param string $token Invoice token
 * @return array|null Invoice data or null if not found
 */
function get_invoice_by_token(string $token): ?array
{
    global $pdo;
    if ($pdo === null) {
        error_log('get_invoice_by_token: database connection unavailable');
        return null;
    }
    $stmt = $pdo->prepare(
        'SELECT pi.*, pc.company_name, pc.company_logo_url,
                pc.stripe_account_id, pc.paypal_merchant_id,
                pc.square_merchant_id, pc.razorpay_account_id, pc.razorpay_mode
         FROM portal_invoices pi
         JOIN portal_companies pc ON pi.company_id = pc.id
         WHERE pi.invoice_token = ?
         LIMIT 1'
    );
    $stmt->execute([$token]);
    $invoice = $stmt->fetch();

    if ($invoice && !empty($invoice['invoice_data'])) {
        $invoice['invoice_data'] = json_decode($invoice['invoice_data'], true);
    }

    return $invoice ?: null;
}

/**
 * Get all invoices for a customer by customer token
 *
 * @param string $customerToken Customer portal token
 * @return array Array with 'company' and 'invoices' keys
 */
function get_invoices_by_customer_token(string $customerToken): array
{
    global $pdo;
    if ($pdo === null) {
        error_log('get_invoices_by_customer_token: database connection unavailable');
        return ['company' => null, 'invoices' => []];
    }

    // Get company info from the first matching invoice
    $stmt = $pdo->prepare(
        'SELECT pi.company_id, pc.company_name, pc.company_logo_url,
                pc.stripe_account_id, pc.paypal_merchant_id,
                pc.square_merchant_id, pc.razorpay_account_id, pc.razorpay_mode
         FROM portal_invoices pi
         JOIN portal_companies pc ON pi.company_id = pc.id
         WHERE pi.customer_token = ?
         LIMIT 1'
    );
    $stmt->execute([$customerToken]);
    $company = $stmt->fetch();

    if (!$company) {
        return ['company' => null, 'invoices' => []];
    }

    // Get all invoices for this customer token
    $stmt = $pdo->prepare(
        'SELECT id, invoice_id, invoice_token, customer_name, customer_email,
                invoice_data, status, total_amount, balance_due, currency,
                due_date, created_at, updated_at
         FROM portal_invoices
         WHERE customer_token = ?
         ORDER BY due_date ASC'
    );
    $stmt->execute([$customerToken]);

    $invoices = [];
    while ($row = $stmt->fetch()) {
        if (!empty($row['invoice_data'])) {
            $row['invoice_data'] = json_decode($row['invoice_data'], true);
        }
        $invoices[] = $row;
    }

    return [
        'company' => $company,
        'invoices' => $invoices
    ];
}

/**
 * Record a portal payment and update the invoice balance
 *
 * @param array $params Payment parameters
 * @return array Result with success status
 */
function record_portal_payment(array $params): array
{
    if (!is_numeric($params['amount']) || $params['amount'] == 0) {
        return ['success' => false, 'error' => 'Invalid payment amount'];
    }
    $status = $params['status'] ?? 'completed';
    if ($params['amount'] < 0 && $status !== 'refunded') {
        return ['success' => false, 'error' => 'Negative amounts are only allowed for refunds'];
    }

    global $pdo;

    $companyId = $params['company_id'];
    $invoiceId = $params['invoice_id'];
    $customerName = $params['customer_name'] ?? '';
    $amount = $params['amount'];
    $processingFee = $params['processing_fee'] ?? 0.00;
    $currency = $params['currency'] ?? 'USD';
    $paymentMethod = $params['payment_method'];
    $providerPaymentId = $params['provider_payment_id'] ?? '';
    $providerTransactionId = $params['provider_transaction_id'] ?? '';
    $referenceNumber = $params['reference_number'] ?? generate_reference_number();
    $status = $params['status'] ?? 'completed';
    $paymentEnvironment = $params['payment_environment'] ?? null;

    // INSERT ... ON DUPLICATE KEY UPDATE needs the UNIQUE index on provider_payment_id to stop a duplicate payment.
    $stmt = $pdo->prepare(
        'INSERT INTO portal_payments
         (company_id, invoice_id, customer_name, amount, processing_fee,
          currency, payment_method, provider_payment_id, provider_transaction_id,
          reference_number, status, synced_to_argo, payment_environment, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, NOW())
         ON DUPLICATE KEY UPDATE
           processing_fee = GREATEST(processing_fee, VALUES(processing_fee))'
    );

    try {
        $stmt->execute([
            $companyId, $invoiceId, $customerName, $amount, $processingFee,
            $currency, $paymentMethod, $providerPaymentId, $providerTransactionId,
            $referenceNumber, $status, $paymentEnvironment
        ]);
    } catch (PDOException $e) {
        error_log('Portal payment DB error: ' . $e->getMessage());
        return [
            'success' => false,
            'message' => 'Failed to record payment'
        ];
    }

    // ON DUPLICATE KEY UPDATE sets rowCount() to 2 when a duplicate is found.
    // rowCount() == 1 means a new row was inserted.
    $affectedRows = $stmt->rowCount();
    $paymentId = $pdo->lastInsertId();

    if ($affectedRows !== 1 && !empty($providerPaymentId)) {
        // A duplicate: the existing reference comes back with 'inserted' => false, so a caller skips the follow-up updates that belong to a first insert.
        $stmt = $pdo->prepare(
            'SELECT reference_number FROM portal_payments WHERE provider_payment_id = ? LIMIT 1'
        );
        $stmt->execute([$providerPaymentId]);
        $existing = $stmt->fetch();
        return [
            'success' => true,
            'inserted' => false,
            'reference_number' => $existing['reference_number'] ?? $referenceNumber,
            'message' => 'Payment already recorded'
        ];
    }

    // Update invoice balance if payment completed. Subtract only the invoice portion (excluding processing fee) from the balance.
    if ($status === 'completed') {
        $invoiceAmount = max(0, $amount - $processingFee);

        // One atomic UPDATE so two concurrent payments cannot read the same balance and overwrite each other, with the SET order deciding what the CASE reads.
        $stmt = $pdo->prepare(
            'UPDATE portal_invoices
             SET status = CASE
                     WHEN balance_due - ? <= 0 THEN "paid"
                     WHEN balance_due - ? < total_amount THEN "partial"
                     ELSE status
                 END,
                 balance_due = GREATEST(0, balance_due - ?),
                 updated_at = NOW()
             WHERE company_id = ? AND invoice_id = ?'
        );
        $stmt->execute([$invoiceAmount, $invoiceAmount, $invoiceAmount, $companyId, $invoiceId]);

        // Only reachable on a genuine first insert, because the duplicate branch returns early and the UNIQUE index settles a race.
        if ($amount > 0) {
            try {
                send_owner_payment_notification([
                    'companyId' => $companyId,
                    'invoiceId' => $invoiceId,
                    'amount' => $amount,
                    'processingFee' => $processingFee,
                    'currency' => $currency,
                    'customerName' => $customerName,
                    'referenceNumber' => $referenceNumber,
                    'paymentMethod' => $paymentMethod,
                ]);
            } catch (\Throwable $e) {
                error_log('Owner payment notification failed: ' . $e->getMessage());
            }
        }
    }

    return [
        'success' => true,
        'inserted' => true,
        'payment_id' => $paymentId,
        'reference_number' => $referenceNumber,
        'message' => 'Payment recorded successfully'
    ];
}

/**
 * The payment row already recorded for this provider payment on this invoice,
 * or null. Scoped to the invoice so a payment made on one invoice can't be
 * presented as paying another.
 */
function find_recorded_portal_payment(string $providerPaymentId, int $companyId, string $invoiceId): ?array
{
    global $pdo;
    $stmt = $pdo->prepare(
        'SELECT reference_number, processing_fee FROM portal_payments
         WHERE provider_payment_id = ? AND company_id = ? AND invoice_id = ? AND amount > 0
         LIMIT 1'
    );
    $stmt->execute([$providerPaymentId, $companyId, $invoiceId]);
    return $stmt->fetch() ?: null;
}

/** Whether a PaymentIntent was created by checkout for this invoice, in its currency, so a payment for one invoice cannot be posted against another. */
function stripe_payment_intent_matches_invoice(array $metadata, string $paymentCurrency, array $invoice): bool
{
    return (string) ($metadata['portal_invoice_id'] ?? '') === (string) $invoice['invoice_id']
        && (string) ($metadata['portal_company_id'] ?? '') === (string) $invoice['company_id']
        && strtolower($paymentCurrency) === strtolower($invoice['currency'] ?: 'usd');
}

/**
 * The processing fee that checkout stamped on a Stripe PaymentIntent, or 0 when
 * it is missing (PaymentIntents created before the stamp) or can't be part of
 * $amount.
 *
 * @param array|\ArrayAccess $metadata PaymentIntent metadata
 */
function stripe_metadata_processing_fee($metadata, float $amount): float
{
    $fee = $metadata['processing_fee'] ?? null;
    if (!is_numeric($fee)) {
        return 0.00;
    }
    $fee = round((float) $fee, 2);
    return ($fee > 0 && $fee < $amount) ? $fee : 0.00;
}

/**
 * Convert a MySQL DATETIME to ISO 8601 for JSON responses.
 *
 * The desktop app parses these with System.Text.Json, which only accepts
 * ISO 8601. A raw "2026-09-02 15:59:00" throws and takes the whole response
 * down with it, not just the one field.
 *
 * @param string|null $value MySQL DATETIME value
 * @return string|null ISO 8601 string, or null when there is no value
 */
function portal_iso_datetime(?string $value): ?string
{
    if (empty($value)) {
        return null;
    }

    $timestamp = strtotime($value);

    return $timestamp === false ? null : date('c', $timestamp);
}

/** The extension to save a logo under, from the type its bytes show, or null when it is not a raster image a page can only display. */
function portal_logo_extension(string $path): ?string
{
    $extensions = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/gif' => 'gif', 'image/webp' => 'webp', 'image/bmp' => 'bmp', 'image/x-ms-bmp' => 'bmp'];
    $detected = (new finfo(FILEINFO_MIME_TYPE))->file($path);
    return is_string($detected) ? ($extensions[$detected] ?? null) : null;
}

/**
 * Get the available payment methods for a company
 *
 * @param array $company Company data from portal_companies
 * @return array Available payment methods
 */
function get_available_payment_methods(array $company): array
{
    $methods = [];

    if (!empty($company['stripe_account_id'])) {
        $methods[] = 'stripe';
    }
    // PayPal portal Connect is intentionally not exposed.
    if (!empty($company['square_merchant_id'])) {
        $methods[] = 'square';
    }
    if (razorpay_enabled() && razorpay_is_connected($company)) {
        $methods[] = 'razorpay';
    }

    return $methods;
}

/**
 * Send a JSON API response and exit
 *
 * @param int $statusCode HTTP status code
 * @param array $data Response data
 */
function send_json_response(int $statusCode, array $data): void
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data);
    exit;
}

/**
 * Send a JSON error response and exit
 *
 * @param int $statusCode HTTP status code
 * @param string $message Error message
 * @param string $errorCode Error code identifier
 */
function send_error_response(int $statusCode, string $message, string $errorCode = 'ERROR'): void
{
    send_json_response($statusCode, [
        'success' => false,
        'message' => $message,
        'errorCode' => $errorCode,
        'timestamp' => date('c')
    ]);
}

/**
 * The one 429 for JSON endpoints: the same body shape as every other error, a Retry-After
 * a client can act on, and a message that says how long the wait is rather than "later".
 */
function send_rate_limited_response(string $limitName, ?string $message = null): void
{
    header('Retry-After: ' . rate_limit_window($limitName));
    send_error_response(
        429,
        $message ?? ('Too many requests. Please try again in ' . rate_limit_wait_phrase($limitName) . '.'),
        'RATE_LIMITED'
    );
}

/**
 * Validate that the request method matches the expected method
 *
 * @param string|array $allowed Allowed HTTP method(s)
 */
function require_method($allowed): void
{
    if (is_string($allowed)) {
        $allowed = [$allowed];
    }

    // Handle preflight OPTIONS
    if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
        $parsed = parse_url(env('SITE_URL', 'https://argorobots.com'));
        $allowedOrigin = ($parsed['scheme'] ?? 'https') . '://' . ($parsed['host'] ?? 'argorobots.com');
        if (!empty($parsed['port'])) {
            $allowedOrigin .= ':' . $parsed['port'];
        }
        header('Access-Control-Allow-Origin: ' . $allowedOrigin);
        header('Access-Control-Allow-Methods: ' . implode(', ', $allowed) . ', OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, X-Api-Key, X-License-Key, X-Device-Id, Authorization');
        http_response_code(204);
        exit;
    }

    if (!in_array($_SERVER['REQUEST_METHOD'], $allowed)) {
        send_error_response(405, 'Method not allowed. Allowed: ' . implode(', ', $allowed), 'METHOD_NOT_ALLOWED');
    }
}

/**
 * Set standard CORS and security headers for portal API responses
 */
function set_portal_headers(): void
{
    $originSource = env('SITE_URL', 'https://argorobots.com');
    $parsed = parse_url($originSource);
    $allowedOrigin = ($parsed['scheme'] ?? 'https') . '://' . ($parsed['host'] ?? 'argorobots.com');
    if (!empty($parsed['port'])) {
        $allowedOrigin .= ':' . $parsed['port'];
    }
    header('Access-Control-Allow-Origin: ' . $allowedOrigin);
    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, X-Api-Key, X-License-Key, X-Device-Id, Authorization');
    header('X-Content-Type-Options: nosniff');
}

/**
 * Send a generic invoice notification email to a customer.
 * Uses PHPMailer with SMTP settings from environment variables.
 *
 * @param array $params Email parameters:
 *   - customerEmail: Recipient email
 *   - customerName: Recipient name
 *   - companyName: Sender business name
 *   - invoiceId: Invoice number for display
 *   - totalAmount: Invoice total
 *   - balanceDue: Current balance due
 *   - currency: Currency code (USD, CAD, etc.)
 *   - dueDate: Due date string (Y-m-d or similar)
 *   - invoiceUrl: Full URL to view/pay the invoice
 *   - portalUrl: Full URL to the customer's portal (optional)
 *   - canPay: bool, whether a provider is connected, which decides the button's wording
 *   - freePlan: ?bool, whether the business is on the free plan, which ends the email with the "Made with Argo Books" line
 * @return array Result with 'success' and 'message'
 */
function send_invoice_notification(array $params): array
{
    $customerEmail = $params['customerEmail'] ?? '';
    $customerName = $params['customerName'] ?? '';
    $companyName = $params['companyName'] ?? '';
    $invoiceId = $params['invoiceId'] ?? '';
    $balanceDue = $params['balanceDue'] ?? 0;
    $currency = $params['currency'] ?? 'USD';
    $dueDate = $params['dueDate'] ?? '';
    $invoiceUrl = $params['invoiceUrl'] ?? '';
    // A company with no provider connected shows the invoice without any way to pay it, so the button must not promise one.
    $canPay = !empty($params['canPay']);
    // Default to true to match the schema's column default (pass_processing_fee DEFAULT 1).
    $passProcessingFee = !array_key_exists('passProcessingFee', $params)
        ? true
        : !empty($params['passProcessingFee']);

    if (empty($customerEmail) || empty($invoiceUrl)) {
        return ['success' => false, 'message' => 'Missing customer email or invoice URL'];
    }

    // Sanitize inputs against email header injection (strip CRLF and control chars)
    $customerName = preg_replace('/[\r\n\x00-\x1F]/', '', $customerName);
    $customerEmail = preg_replace('/[\r\n\x00-\x1F]/', '', $customerEmail);
    $companyName = preg_replace('/[\r\n\x00-\x1F]/', '', $companyName);

    $currencySymbol = argo_currency_display_symbol($currency);

    // The headline amount has to match what the portal charges, balance plus processing fee, or the customer is surprised at checkout.
    $balanceFloat = floatval($balanceDue);
    $processingFee = ($passProcessingFee && $balanceFloat > 0)
        ? floatval(calculate_invoice_processing_fee($balanceFloat, $currency))
        : 0.0;
    $headlineAmount = $balanceFloat + $processingFee;
    $headlineLabel = $processingFee > 0 ? 'Amount to Pay' : 'Amount Due';
    $formattedAmount = $currencySymbol . argo_currency_number_format($headlineAmount, $currency) . ' ' . $currency;
    $formattedDueDate = $dueDate ? date('F j, Y', strtotime($dueDate)) : '';
    $subject = "Invoice {$invoiceId} from {$companyName}";

    $safeCompany = htmlspecialchars($companyName);
    $detailRows = [
        ['Invoice', htmlspecialchars($invoiceId), 'padding: 8px 0; text-align: right; font-size: 14px; font-weight: 600; color: #111827;'],
        [$headlineLabel, htmlspecialchars($formattedAmount), 'padding: 8px 0; text-align: right; font-size: 18px; font-weight: 700; color: #111827;'],
    ];
    if (!empty($formattedDueDate)) {
        $detailRows[] = ['Due Date', htmlspecialchars($formattedDueDate)];
    }

    $html = build_portal_email_html([
        'headerGradient' => 'linear-gradient(135deg, #2563eb, #1e40af)',
        'headerTitle' => $companyName,         // escaped by helper
        'greetingName' => $customerName,       // escaped by helper
        'introHtml' => 'You have a new invoice from <strong>' . $safeCompany . '</strong>.',
        'detailRows' => $detailRows,
        'ctaButton' => ['url' => $invoiceUrl, 'text' => $canPay ? 'View & Pay Invoice' : 'View Invoice', 'color' => '#2563eb'],
        'closingHtml' => 'If you have any questions about this invoice, please contact ' . $safeCompany . ' directly.',
        'madeWithLine' => made_with_line_for($params['freePlan'] ?? null),
    ]);

    try {
        $fromEmail = env('INVOICE_DEFAULT_FROM_EMAIL', 'noreply@argorobots.com');
        $fromName = env('INVOICE_DEFAULT_FROM_NAME', 'Argo Books');

        $sent = argo_send_html_email($customerEmail, $subject, $html, [
            'toName' => $customerName,
            'fromEmail' => $fromEmail,
            'fromName' => $fromName,
            'replyTo' => $fromEmail,
            'replyToName' => $fromName,
            'attachments' => !empty($params['pdfAttachment']) ? [$params['pdfAttachment']] : [],
        ]);
        return $sent['success']
            ? ['success' => true, 'message' => 'Email sent']
            : ['success' => false, 'message' => $sent['error'] ?? 'Failed to send email'];
    } catch (\Throwable $e) {
        error_log('Portal invoice notification email failed: ' . $e->getMessage());
        return ['success' => false, 'message' => 'Failed to send email: ' . $e->getMessage()];
    }
}

/**
 * Send an overdue-invoice reminder to a customer. Driven by
 * cron/portal_invoice_reminders.php on a fixed 3/7/14-day cadence.
 *
 * White-label, exactly like send_invoice_notification: the header carries the
 * merchant's name, never Argo Books. The customer has a relationship with the
 * merchant, not with us. Amber rather than blue so it is visually distinct
 * from the original invoice mail in a crowded inbox.
 *
 * @param array $params Email parameters:
 *   - customerEmail, customerName, companyName, invoiceId
 *   - balanceDue, currency, dueDate, invoiceUrl
 *   - passProcessingFee: bool, whether the fee is added at checkout
 *   - canPay: bool, whether a provider is connected, which decides the button's wording
 *   - stage: 1|2|3, controls the subject line and closing urgency
 *   - daysOverdue: int, shown as a detail row
 *   - replyToEmail: optional verified owner address, so "I already paid"
 *     replies reach the merchant instead of the noreply mailbox
 *   - freePlan: ?bool, the plan stored with the invoice, which ends the email with the "Made with Argo Books" line on the free plan
 * @return array Result with 'success' and 'message'
 */
function send_invoice_reminder(array $params): array
{
    $customerEmail = $params['customerEmail'] ?? '';
    $customerName = $params['customerName'] ?? '';
    $companyName = $params['companyName'] ?? '';
    $invoiceId = $params['invoiceId'] ?? '';
    $balanceDue = $params['balanceDue'] ?? 0;
    $currency = $params['currency'] ?? 'USD';
    $dueDate = $params['dueDate'] ?? '';
    $invoiceUrl = $params['invoiceUrl'] ?? '';
    $stage = (int)($params['stage'] ?? 1);
    $daysOverdue = (int)($params['daysOverdue'] ?? 0);
    $replyToEmail = trim((string)($params['replyToEmail'] ?? ''));
    // As in send_invoice_notification: no provider connected means no way to pay, so the button says so.
    $canPay = !empty($params['canPay']);
    $passProcessingFee = !array_key_exists('passProcessingFee', $params)
        ? true
        : !empty($params['passProcessingFee']);

    if (empty($customerEmail) || empty($invoiceUrl)) {
        return ['success' => false, 'message' => 'Missing customer email or invoice URL'];
    }

    // Sanitize inputs against email header injection (strip CRLF and control chars)
    $customerName = preg_replace('/[\r\n\x00-\x1F]/', '', $customerName);
    $customerEmail = preg_replace('/[\r\n\x00-\x1F]/', '', $customerEmail);
    $companyName = preg_replace('/[\r\n\x00-\x1F]/', '', $companyName);

    $currencySymbol = argo_currency_display_symbol($currency);

    // The fee maths matches send_invoice_notification and has to, because a reminder quoting a different number than the checkout charges loses trust.
    $balanceFloat = floatval($balanceDue);
    $processingFee = ($passProcessingFee && $balanceFloat > 0)
        ? floatval(calculate_invoice_processing_fee($balanceFloat, $currency))
        : 0.0;
    $headlineAmount = $balanceFloat + $processingFee;
    $headlineLabel = $processingFee > 0 ? 'Amount to Pay' : 'Amount Due';
    $formattedAmount = $currencySymbol . argo_currency_number_format($headlineAmount, $currency) . ' ' . $currency;
    $formattedDueDate = $dueDate ? date('F j, Y', strtotime($dueDate)) : '';

    $subjects = [
        1 => "Reminder: invoice {$invoiceId} from {$companyName} is past due",
        2 => "Second reminder: invoice {$invoiceId} from {$companyName}",
        3 => "Final reminder: invoice {$invoiceId} from {$companyName}",
    ];
    $subject = $subjects[$stage] ?? $subjects[1];

    $safeCompany = htmlspecialchars($companyName);
    $detailRows = [
        ['Invoice', htmlspecialchars($invoiceId), 'padding: 8px 0; text-align: right; font-size: 14px; font-weight: 600; color: #111827;'],
        [$headlineLabel, htmlspecialchars($formattedAmount), 'padding: 8px 0; text-align: right; font-size: 18px; font-weight: 700; color: #111827;'],
    ];
    if (!empty($formattedDueDate)) {
        $detailRows[] = ['Due Date', htmlspecialchars($formattedDueDate)];
    }
    if ($daysOverdue > 0) {
        $dayWord = $daysOverdue === 1 ? 'day' : 'days';
        $detailRows[] = ['Overdue By', htmlspecialchars($daysOverdue . ' ' . $dayWord)];
    }

    $intro = $stage >= 3
        ? 'This is a final reminder that the invoice below from <strong>' . $safeCompany . '</strong> is still unpaid.'
        : 'This is a reminder that the invoice below from <strong>' . $safeCompany . '</strong> is now past due.';

    // The disregard line is the single most important sentence in a dunning email.
    $closing = 'If you have already paid, please disregard this reminder. '
        . 'If you have any questions about this invoice, please contact ' . $safeCompany . ' directly.';

    $html = build_portal_email_html([
        'headerGradient' => 'linear-gradient(135deg, #d97706, #b45309)',
        'headerTitle' => $companyName,         // escaped by helper
        'greetingName' => $customerName,       // escaped by helper
        'introHtml' => $intro,
        'detailRows' => $detailRows,
        'ctaButton' => ['url' => $invoiceUrl, 'text' => $canPay ? 'View & Pay Invoice' : 'View Invoice', 'color' => '#d97706'],
        'closingHtml' => $closing,
        'madeWithLine' => made_with_line_for($params['freePlan'] ?? null),
    ]);

    try {
        $fromEmail = env('INVOICE_DEFAULT_FROM_EMAIL', 'noreply@argorobots.com');
        $fromName = env('INVOICE_DEFAULT_FROM_NAME', 'Argo Books');

        // Point replies at the merchant when we have a verified address for them. A chase email that bounces replies into a noreply mailbox is worse than not sending it.
        $replyTo = ($replyToEmail !== '' && filter_var($replyToEmail, FILTER_VALIDATE_EMAIL))
            ? $replyToEmail
            : $fromEmail;
        $replyToName = $replyTo === $fromEmail ? $fromName : $companyName;

        $sent = argo_send_html_email($customerEmail, $subject, $html, [
            'toName' => $customerName,
            'fromEmail' => $fromEmail,
            'fromName' => $fromName,
            'replyTo' => $replyTo,
            'replyToName' => $replyToName,
        ]);
        return $sent['success']
            ? ['success' => true, 'message' => 'Email sent']
            : ['success' => false, 'message' => $sent['error'] ?? 'Failed to send email'];
    } catch (\Throwable $e) {
        error_log('Portal invoice reminder email failed: ' . $e->getMessage());
        return ['success' => false, 'message' => 'Failed to send email: ' . $e->getMessage()];
    }
}

/**
 * Send a payment confirmation email to the customer after a successful payment.
 *
 * @param array $params Email parameters:
 *   - customerEmail: Recipient email
 *   - customerName: Recipient name
 *   - companyName: Sender business name
 *   - invoiceId: Invoice number for display
 *   - amount: Payment amount (float)
 *   - currency: Currency code (USD, CAD, etc.)
 *   - referenceNumber: Payment reference number
 *   - paymentMethod: Payment method used (stripe, paypal, square)
 *   - freePlan: ?bool, the plan stored with the invoice, which ends the email with the "Made with Argo Books" line on the free plan
 * @return array Result with 'success' and 'message'
 */
function send_payment_confirmation(array $params): array
{
    $customerEmail = $params['customerEmail'] ?? '';
    $customerName = $params['customerName'] ?? '';
    $companyName = $params['companyName'] ?? '';
    $invoiceId = $params['invoiceId'] ?? '';
    $amount = $params['amount'] ?? 0;
    $currency = $params['currency'] ?? 'USD';
    $referenceNumber = $params['referenceNumber'] ?? '';
    $paymentMethod = $params['paymentMethod'] ?? '';

    if (empty($customerEmail)) {
        return ['success' => false, 'message' => 'Missing customer email'];
    }

    // Sanitize inputs against email header injection (strip CRLF and control chars)
    $customerName = preg_replace('/[\r\n\x00-\x1F]/', '', $customerName);
    $customerEmail = preg_replace('/[\r\n\x00-\x1F]/', '', $customerEmail);
    $companyName = preg_replace('/[\r\n\x00-\x1F]/', '', $companyName);

    $currencySymbol = argo_currency_display_symbol($currency);
    $formattedAmount = $currencySymbol . argo_currency_number_format(floatval($amount), $currency) . ' ' . $currency;
    $subject = "Payment Confirmation - Invoice {$invoiceId}";

    $methodLabels = [
        'stripe' => 'Credit Card (Stripe)',
        'paypal' => 'PayPal',
        'square' => 'Credit Card (Square)',
    ];
    $methodLabel = $methodLabels[$paymentMethod] ?? ucfirst($paymentMethod);

    $safeCompany = htmlspecialchars($companyName);
    $detailRows = [
        ['Invoice', htmlspecialchars($invoiceId), 'padding: 8px 0; text-align: right; font-size: 14px; font-weight: 600; color: #111827;'],
        ['Amount Paid', htmlspecialchars($formattedAmount), 'padding: 8px 0; text-align: right; font-size: 18px; font-weight: 700; color: #111827;'],
        ['Payment Method', htmlspecialchars($methodLabel)],
        ['Reference', htmlspecialchars($referenceNumber), 'padding: 8px 0; text-align: right; font-size: 14px; font-family: monospace; color: #111827;'],
        ['Date', date('F j, Y')],
    ];

    $html = build_portal_email_html([
        'headerGradient' => 'linear-gradient(135deg, #059669, #047857)',
        'headerTitle' => 'Payment Confirmed',
        'greetingName' => $customerName,       // escaped by helper
        'introHtml' => 'Your payment to <strong>' . $safeCompany . '</strong> has been received. Here are the details:',
        'detailRows' => $detailRows,
        'ctaButton' => null,
        'closingHtml' => 'If you have any questions about this payment, please contact ' . $safeCompany . ' directly.',
        'madeWithLine' => made_with_line_for($params['freePlan'] ?? null),
    ]);

    try {
        $fromEmail = env('INVOICE_DEFAULT_FROM_EMAIL', 'noreply@argorobots.com');
        $fromName = env('INVOICE_DEFAULT_FROM_NAME', 'Argo Books');

        $sent = argo_send_html_email($customerEmail, $subject, $html, [
            'toName' => $customerName,
            'fromEmail' => $fromEmail,
            'fromName' => $fromName,
            'replyTo' => $fromEmail,
            'replyToName' => $fromName,
        ]);
        return $sent['success']
            ? ['success' => true, 'message' => 'Email sent']
            : ['success' => false, 'message' => $sent['error'] ?? 'Failed to send email'];
    } catch (\Throwable $e) {
        error_log('Portal payment confirmation email failed: ' . $e->getMessage());
        return ['success' => false, 'message' => 'Failed to send email: ' . $e->getMessage()];
    }
}

/**
 * Tell the merchant (the Argo Books user) that one of their customers paid.
 *
 * Argo-branded rather than white-label: the recipient is an Argo customer, not
 * their customer, so this uses send_styled_email() with the purple portal
 * accent instead of build_portal_email_html().
 *
 * Three gates, all required:
 *   - notify_owner_on_payment, the per-company toggle set from Argo Books
 *   - a syntactically valid owner_email. It is NULL for any company that
 *     registered without one, which register.php treats as optional, so a
 *     missing address is a normal state rather than an error
 *   - email_verified_at, the same bar the refund endpoints enforce. A typo'd
 *     registration address must never receive someone's revenue data
 *
 * @param array $params Keys: companyId, invoiceId, amount, processingFee,
 *                      currency, customerName, referenceNumber, paymentMethod
 * @return array Result with 'success' and 'message'
 */
function send_owner_payment_notification(array $params): array
{
    global $pdo;

    $companyId = (int)($params['companyId'] ?? 0);
    if ($companyId <= 0) {
        return ['success' => false, 'message' => 'Missing company id'];
    }

    $stmt = $pdo->prepare(
        'SELECT company_name, owner_email, email_verified_at, notify_owner_on_payment
         FROM portal_companies WHERE id = ? LIMIT 1'
    );
    $stmt->execute([$companyId]);
    $company = $stmt->fetch();

    if (!$company) {
        return ['success' => false, 'message' => 'Company not found'];
    }
    if (empty($company['notify_owner_on_payment'])) {
        return ['success' => false, 'message' => 'Owner notifications disabled'];
    }
    if (empty($company['email_verified_at'])) {
        return ['success' => false, 'message' => 'Owner email not verified'];
    }

    $ownerEmail = trim((string)($company['owner_email'] ?? ''));
    if ($ownerEmail === '' || !filter_var($ownerEmail, FILTER_VALIDATE_EMAIL)) {
        return ['success' => false, 'message' => 'No valid owner email'];
    }

    // Required here rather than at file scope, because every portal page pulls in this helper and only this function needs the styled-email machinery.
    require_once __DIR__ . '/../../email_sender.php';

    $invoiceId = (string)($params['invoiceId'] ?? '');
    $amount = floatval($params['amount'] ?? 0);
    $processingFee = floatval($params['processingFee'] ?? 0);
    $currency = strtoupper((string)($params['currency'] ?? 'USD'));
    $customerName = (string)($params['customerName'] ?? '');
    $referenceNumber = (string)($params['referenceNumber'] ?? '');
    $paymentMethod = (string)($params['paymentMethod'] ?? '');

    $methodLabels = [
        'stripe' => 'Credit Card (Stripe)',
        'paypal' => 'PayPal',
        'square' => 'Credit Card (Square)',
    ];
    $methodLabel = $methodLabels[$paymentMethod] ?? ucfirst($paymentMethod);

    $currencySymbol = argo_currency_display_symbol($currency);
    // The invoice is credited with the payment minus the processing fee, the same split record_portal_payment applies to balance_due.
    $invoiceAmount = max(0, $amount - $processingFee);

    $amountSafe = htmlspecialchars($currencySymbol . argo_currency_number_format($invoiceAmount, $currency) . ' ' . $currency);
    $invoiceSafe = htmlspecialchars($invoiceId);
    $customerSafe = $customerName !== '' ? htmlspecialchars($customerName) : 'A customer';
    $referenceSafe = htmlspecialchars($referenceNumber);
    $methodSafe = htmlspecialchars($methodLabel);

    $feeLine = '';
    if ($processingFee > 0) {
        $feeSafe = htmlspecialchars($currencySymbol . argo_currency_number_format($processingFee, $currency));
        $feeLine = "<p>A processing fee of <strong>$feeSafe</strong> was collected on top of this and is not applied to the invoice balance.</p>";
    }

    $subject = "Payment received: $amountSafe for invoice $invoiceSafe";
    $body = <<<HTML
        <p><strong>$customerSafe</strong> paid <strong>$amountSafe</strong> on invoice <strong>$invoiceSafe</strong>.</p>
        <p>Paid by $methodSafe. Reference: $referenceSafe.</p>
        $feeLine
        <p>This payment will appear in Argo Books the next time it syncs with the payment portal.</p>
HTML;

    try {
        send_styled_email($ownerEmail, $subject, $body, 'purple');
        return ['success' => true, 'message' => 'Email sent'];
    } catch (\Throwable $e) {
        error_log('Portal owner payment notification failed: ' . $e->getMessage());
        return ['success' => false, 'message' => 'Failed to send email: ' . $e->getMessage()];
    }
}

/**
 * Build the HTML shell for a portal customer email (invoice notification or
 * payment confirmation). Uses table-based layout with inline styles for
 * maximum email client compatibility.
 *
 * @param array $params Keys:
 *   - headerGradient: string  CSS gradient for the header bar
 *   - headerTitle:    string  Title shown in the header bar
 *   - greetingName:   string  Optional name to append after "Hi"
 *   - introHtml:      string  Intro paragraph HTML (after greeting)
 *   - detailRows:     array   List of [label, valueHtml, valueStyle?] rows
 *   - ctaButton:      array|null  ['url' => ..., 'text' => ..., 'color' => ...]
 *   - closingHtml:    string  Closing paragraph HTML (above footer)
 *   - madeWithLine:   bool    Ends the email with the "Made with Argo Books" line in place of "Powered by Argo Books"
 */
function build_portal_email_html(array $params): string
{
    // Plain-text params, escaped by the helper. Callers should pass raw values.
    $headerTitle  = htmlspecialchars((string)($params['headerTitle'] ?? ''), ENT_QUOTES, 'UTF-8');
    $greetingName = htmlspecialchars((string)($params['greetingName'] ?? ''), ENT_QUOTES, 'UTF-8');

    // HTML-by-design params: callers must sanitize/escape any interpolated
    // user data before passing in. Named with *Html to flag the contract.
    $introHtml   = (string)($params['introHtml'] ?? '');
    $closingHtml = (string)($params['closingHtml'] ?? '');

    // Controlled CSS values, not user input.
    $headerGradient = $params['headerGradient'] ?? 'linear-gradient(135deg, #2563eb, #1e40af)';

    $detailRows = $params['detailRows'] ?? [];
    $ctaButton  = $params['ctaButton'] ?? null;

    $rowsHtml = '';
    foreach ($detailRows as $row) {
        // Row label is semantically plain text, escape here.
        // Row value may be pre-formatted HTML (e.g., bold amounts), callers must escape.
        $label = htmlspecialchars((string)($row[0] ?? ''), ENT_QUOTES, 'UTF-8');
        $value = (string)($row[1] ?? '');
        $valueStyle = $row[2] ?? 'padding: 8px 0; text-align: right; font-size: 14px; color: #111827;';
        $rowsHtml .= '
                                            <tr>
                                                <td style="padding: 8px 0; color: #6b7280; font-size: 14px;">' . $label . '</td>
                                                <td style="' . $valueStyle . '">' . $value . '</td>
                                            </tr>';
    }

    $ctaHtml = '';
    if ($ctaButton && !empty($ctaButton['url']) && !empty($ctaButton['text'])) {
        $ctaColor = $ctaButton['color'] ?? '#2563eb';
        $ctaHtml = '
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
                                <tr>
                                    <td align="center">
                                        <a href="' . htmlspecialchars($ctaButton['url'], ENT_QUOTES, 'UTF-8') . '" style="display: inline-block; padding: 14px 40px; background-color: ' . $ctaColor . '; color: #ffffff; font-size: 16px; font-weight: 600; text-decoration: none; border-radius: 6px;">
                                            ' . htmlspecialchars($ctaButton['text'], ENT_QUOTES, 'UTF-8') . '
                                        </a>
                                    </td>
                                </tr>
                            </table>';
    }

    $greeting = 'Hi' . ($greetingName !== '' ? ' ' . $greetingName : '') . ',';

    $footerHtml = !empty($params['madeWithLine'])
        ? made_with_line_email_html()
        : 'Powered by <a href="' . site_url('downloads/?source=loop-portal-email') . '" style="color: #2563eb; text-decoration: none;">Argo Books</a>';

    return '<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
</head>
<body style="margin: 0; padding: 0; background-color: #f3f4f6; font-family: -apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, \'Helvetica Neue\', Arial, sans-serif;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color: #f3f4f6;">
        <tr>
            <td align="center" style="padding: 40px 20px;">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width: 520px; background-color: #ffffff; border-radius: 8px; overflow: hidden; box-shadow: 0 1px 3px rgba(0,0,0,0.1);">
                    <tr>
                        <td style="background: ' . $headerGradient . '; padding: 28px 32px; text-align: center;">
                            <h1 style="margin: 0; color: #ffffff; font-size: 20px; font-weight: 700;">' . $headerTitle . '</h1>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 32px;">
                            <p style="margin: 0 0 20px; font-size: 16px; color: #374151; line-height: 1.5;">
                                ' . $greeting . '
                            </p>
                            <p style="margin: 0 0 24px; font-size: 16px; color: #374151; line-height: 1.5;">
                                ' . $introHtml . '
                            </p>

                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color: #f9fafb; border: 1px solid #e5e7eb; border-radius: 6px; margin-bottom: 28px;">
                                <tr>
                                    <td style="padding: 20px;">
                                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0">' . $rowsHtml . '
                                        </table>
                                    </td>
                                </tr>
                            </table>
' . $ctaHtml . '
                            <p style="margin: 28px 0 0; font-size: 13px; color: #9ca3af; line-height: 1.5; text-align: center;">
                                ' . $closingHtml . '
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 20px 32px; border-top: 1px solid #e5e7eb; text-align: center;">
                            <p style="margin: 0; font-size: 12px; color: #9ca3af;">
                                ' . $footerHtml . '
                            </p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>';
}
