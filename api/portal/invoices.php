<?php
/**
 * Portal Invoices API Endpoint
 *
 * POST /api/portal/invoices - Publish or update an invoice from Argo Books
 *
 * Requires API key authentication (Argo Books -> Server).
 */

require_once __DIR__ . '/portal-helper.php';
require_once __DIR__ . '/_email_once.php';

set_portal_headers();
require_method(['POST']);

handle_publish_invoice();

/**
 * POST: Publish or update an invoice from Argo Books
 */
function handle_publish_invoice(): void
{
    $company = authenticate_portal_request();
    if (!$company) {
        send_error_response(401, 'Invalid or missing API key.', 'UNAUTHORIZED');
    }

    // Parse request body
    $input = file_get_contents('php://input');
    $data = json_decode($input, true);

    if (json_last_error() !== JSON_ERROR_NONE) {
        send_error_response(400, 'Invalid JSON: ' . json_last_error_msg(), 'INVALID_JSON');
    }

    // Validate required fields
    $required = ['invoiceId', 'customerName', 'totalAmount', 'balanceDue'];
    $missing = [];
    foreach ($required as $field) {
        if (empty($data[$field]) && $data[$field] !== 0 && $data[$field] !== '0') {
            $missing[] = $field;
        }
    }
    if (!empty($missing)) {
        send_error_response(400, 'Missing required fields: ' . implode(', ', $missing), 'MISSING_FIELDS');
    }

    global $pdo;
    $companyId = $company['id'];
    $invoiceId = $data['invoiceId'];

    $emailKey = $data['emailKey'] ?? null;
    if ($emailKey !== null && (!is_string($emailKey) || !preg_match('/^[A-Za-z0-9-]{1,64}$/D', $emailKey))) {
        send_error_response(400, 'emailKey must be 1 to 64 letters, digits or hyphens.', 'INVALID_EMAIL_KEY');
    }

    // A desktop out of free sends asks only whether this key's email already went, changing nothing, so a repeat is neither refused nor counted again.
    if (filter_var($data['emailRepeatOnly'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
        $sent = $emailKey !== null && portal_email_key_was_sent($pdo, (int) $companyId, $emailKey);
        send_json_response(200, ['success' => true, 'emailSent' => $sent, 'emailRepeat' => $sent, 'timestamp' => date('c')]);
    }

    // Check if invoice already exists (update vs create)
    $stmt = $pdo->prepare(
        'SELECT id, invoice_token, customer_token, status FROM portal_invoices
         WHERE company_id = ? AND invoice_id = ? LIMIT 1'
    );
    $stmt->execute([$companyId, $invoiceId]);
    $existing = $stmt->fetch();

    $invoiceToken = $existing['invoice_token'] ?? generate_portal_token();
    $customerToken = $existing['customer_token'] ?? '';

    // Determine customer token: use existing or generate new based on customer email
    $customerEmail = $data['customerEmail'] ?? '';
    if (empty($customerToken) && !empty($customerEmail)) {
        // Check if this customer already has a token with this company
        $stmt = $pdo->prepare(
            'SELECT customer_token FROM portal_invoices
             WHERE company_id = ? AND customer_email = ? AND customer_token != ""
             LIMIT 1'
        );
        $stmt->execute([$companyId, $customerEmail]);
        $existingCustomer = $stmt->fetch();

        $customerToken = $existingCustomer['customer_token'] ?? generate_portal_token();
    } elseif (empty($customerToken)) {
        $customerToken = generate_portal_token();
    }

    // The PDF is only for the email, so it is taken out before the request is stored as the invoice.
    $pdfAttachment = portal_invoice_pdf_attachment($data);
    unset($data['pdfAttachment'], $data['pdfFilename']);

    // Prepare invoice_data JSON
    $invoiceData = json_encode($data['invoiceData'] ?? $data);
    $customerName = $data['customerName'];
    $totalAmount = floatval($data['totalAmount']);
    $balanceDue = floatval($data['balanceDue']);
    $currency = strtoupper(preg_replace('/[^A-Za-z]/', '', $data['currency'] ?? 'USD') ?: 'USD');
    $dueDate = $data['dueDate'] ?? null;
    $allowedStatuses = ['draft', 'pending', 'sent', 'viewed', 'partial', 'paid', 'overdue', 'cancelled'];
    $status = in_array(strtolower($data['status'] ?? 'pending'), $allowedStatuses) ? strtolower($data['status'] ?? 'pending') : 'pending';
    // Prevent callers from directly setting status to 'paid': that should only happen through payment processing.
    if ($status === 'paid') { $status = $existing['status'] ?? 'pending'; }
    $passProcessingFee = filter_var($data['passProcessingFee'] ?? true, FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
    $freePlan = made_with_line_plan_from($data);

    if ($existing) {
        // Update existing invoice
        $stmt = $pdo->prepare(
            'UPDATE portal_invoices SET
                customer_name = ?, customer_email = ?, invoice_data = ?,
                status = ?, total_amount = ?, balance_due = ?,
                currency = ?, due_date = ?, pass_processing_fee = ?,
                updated_at = NOW()
             WHERE company_id = ? AND invoice_id = ?'
        );
        $params = [
            $customerName, $customerEmail, $invoiceData,
            $status, $totalAmount, $balanceDue,
            $currency, $dueDate, $passProcessingFee,
            $companyId, $invoiceId
        ];
    } else {
        // Create new invoice
        $environment = ($_ENV['APP_ENV'] ?? 'sandbox') === 'production' ? 'production' : 'sandbox';
        $stmt = $pdo->prepare(
            'INSERT INTO portal_invoices
             (company_id, invoice_id, invoice_token, customer_token,
              customer_name, customer_email, invoice_data,
              status, total_amount, balance_due, currency, due_date,
              pass_processing_fee, environment, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())'
        );
        $params = [
            $companyId, $invoiceId, $invoiceToken, $customerToken,
            $customerName, $customerEmail, $invoiceData,
            $status, $totalAmount, $balanceDue, $currency, $dueDate,
            $passProcessingFee, $environment
        ];
    }

    try {
        $stmt->execute($params);
    } catch (\PDOException $e) {
        error_log('Portal invoice DB error: ' . $e->getMessage());
        send_error_response(500, 'Failed to save invoice. Please try again.', 'DB_ERROR');
    }

    // The plan is kept with the invoice so the reminders and payment confirmation sent later end the way this email does.
    if (made_with_line_enabled()) {
        try {
            $pdo->prepare('UPDATE portal_invoices SET free_plan = ? WHERE company_id = ? AND invoice_id = ?')
                ->execute([$freePlan === null ? null : (int) $freePlan, $companyId, $invoiceId]);
        } catch (\PDOException $e) {
            error_log('Portal invoice plan not saved: ' . $e->getMessage());
        }
    }

    $invoiceUrl = site_url('/invoice/' . $invoiceToken);
    $portalUrl = site_url('/portal/' . $customerToken);

    // Send notification email if requested (never let email failure block the publish)
    $emailSent = false;
    $emailRepeat = false;
    $sendEmail = filter_var($data['sendEmail'] ?? false, FILTER_VALIDATE_BOOLEAN);
    if ($sendEmail && !empty($customerEmail)) {
        $once = portal_send_invoice_email_once($pdo, (int) $companyId, (string) $invoiceId, $emailKey, fn (): bool => send_invoice_notification([
                'customerEmail' => $customerEmail,
                'customerName' => $customerName,
                'companyName' => $company['company_name'],
                'invoiceId' => $invoiceId,
                'totalAmount' => $totalAmount,
                'balanceDue' => $balanceDue,
                'currency' => $currency,
                'dueDate' => $dueDate,
                'invoiceUrl' => $invoiceUrl,
                'portalUrl' => $portalUrl,
                'passProcessingFee' => (bool)$passProcessingFee,
                'canPay' => count(get_available_payment_methods($company)) > 0,
                'freePlan' => $freePlan,
                'pdfAttachment' => $pdfAttachment,
            ])['success']);
        if ($once['emailSent'] === null) {
            send_error_response(409, 'This email is still being sent. Please try again in a minute.', 'EMAIL_IN_PROGRESS');
        }
        $emailSent = $once['emailSent'];
        $emailRepeat = $once['repeat'];
    }

    // Return currently connected payment methods so the desktop app stays in sync
    $paymentMethods = get_available_payment_methods($company);

    send_json_response(200, [
        'success' => true,
        'invoiceToken' => $invoiceToken,
        'customerToken' => $customerToken,
        'invoiceUrl' => $invoiceUrl,
        'portalUrl' => $portalUrl,
        'emailSent' => $emailSent,
        'emailRepeat' => $emailRepeat,
        'payment_methods' => $paymentMethods,
        'message' => $existing ? 'Invoice updated' : 'Invoice published',
        'timestamp' => date('c')
    ]);
}

/** Reads the optional invoice PDF the app sends with a Gulf invoice, or null when there is none or it is not a PDF. */
function portal_invoice_pdf_attachment(array $data): ?array
{
    if (empty($data['pdfAttachment']) || !is_string($data['pdfAttachment'])) {
        return null;
    }
    $content = base64_decode($data['pdfAttachment'], true);
    if ($content === false || strlen($content) > 5 * 1024 * 1024 || !str_starts_with($content, '%PDF-')) {
        return null;
    }
    $name = preg_replace('/[^a-zA-Z0-9._-]/', '_', (string) ($data['pdfFilename'] ?? ''));
    if ($name === null || strlen($name) > 120 || !str_ends_with(strtolower($name), '.pdf')) {
        $name = 'invoice.pdf';
    }
    return ['data' => $content, 'name' => $name, 'mime' => 'application/pdf'];
}
