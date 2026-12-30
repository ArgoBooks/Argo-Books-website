<?php
// Selling a finished job: the Stripe payment page, unlocking the books once Stripe says the money arrived, and the emails that follow.

require_once __DIR__ . '/jobs.php';
require_once __DIR__ . '/../../premium_stripe.php';
require_once __DIR__ . '/../../email_sender.php';

// A sandbox server can take pretend payments, which is how the page is worked on without a Stripe key.
if (($_ENV['CATCHUP_FAKE_PAY'] ?? '') === '1' && current_environment() === 'sandbox' && ($GLOBALS['premium_stripe_fake'] ?? null) === null) {
    require_once __DIR__ . '/fake_pay.php';
    premium_stripe_fake('cu_fake_pay_answer');
}

/** How long a Stripe payment page stays open. The job is kept an hour past it, so a payment made at the last minute still finds the books. */
const CU_CHECKOUT_MINUTES = 120;

/** The page a visitor's books live on. The token in the address is the only key to them. */
function cu_books_url(string $token): string
{
    return site_url('catch-up-bookkeeping/books/') . '?job=' . $token;
}

function cu_checkout_params(array $job, string $token): array
{
    $price = cu_price();
    $meta = array_filter([
        'argo_product' => 'catchup',
        'catchup_job' => (string) $job['id'],
        'environment' => current_environment(),
        'source_code' => (string) ($job['source_code'] ?? ''),
    ], fn($value) => $value !== '');
    $lines = number_format((int) $job['line_count']);

    // Stripe asks for the email itself, so a buyer can correct an address mistyped on this site.
    return [
        'mode' => 'payment',
        'line_items' => [[
            'quantity' => 1,
            'price_data' => [
                'currency' => strtolower($price['currency']),
                'unit_amount' => $price['cents'],
                'product_data' => [
                    'name' => 'Argo Books catch-up bookkeeping',
                    'description' => "Your finished books: {$lines} transactions sorted, checked and ready to download.",
                    // Stripe sells as merchant of record only for products with an eligible tax code, the same one Premium uses.
                    'tax_code' => PREMIUM_STRIPE_TAX_CODE,
                ],
            ],
        ]],
        'customer_creation' => 'if_required',
        'managed_payments' => ['enabled' => true],
        'metadata' => $meta,
        'payment_intent_data' => ['metadata' => $meta],
        'expires_at' => time() + CU_CHECKOUT_MINUTES * 60,
        'success_url' => cu_books_url($token) . '&paid={CHECKOUT_SESSION_ID}',
        'cancel_url' => cu_books_url($token),
    ];
}

function cu_job_by_id(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM catchup_jobs WHERE id = ? AND environment = ?');
    $stmt->execute([$id, current_environment()]);
    $job = $stmt->fetch();
    return $job === false ? null : $job;
}

/** Keeps a job until an hour after a payment page closes, so the books are still there when the payment lands. */
function cu_keep_job_past(PDO $pdo, int $jobId, int $sessionEndsAt): void
{
    $pdo->prepare('UPDATE catchup_jobs SET expires_at = GREATEST(expires_at, FROM_UNIXTIME(?) + INTERVAL 1 HOUR) WHERE id = ? AND environment = ?')
        ->execute([$sessionEndsAt, $jobId, current_environment()]);
}

/** Starts a payment for a job and returns the address to send the visitor to: Stripe's page, or the books when they turn out to be paid already. */
function cu_start_checkout(PDO $pdo, array $job, string $token): string
{
    // Two clicks or two tabs at once would otherwise each open a payment page, and both could be paid.
    $lock = 'catchup_checkout_' . (int) $job['id'];
    $take = $pdo->prepare('SELECT GET_LOCK(?, 15)');
    $take->execute([$lock]);
    $take->fetchColumn();
    try {
        $job = cu_job_by_id($pdo, (int) $job['id']) ?? $job;
        if (cu_is_paid($job)) {
            return cu_books_url($token);
        }
        $open = cu_open_checkout($pdo, $job, $token);
        if ($open !== null) {
            return $open;
        }
        $session = premium_stripe('checkout.create', cu_checkout_params($job, $token));
        $pdo->prepare('UPDATE catchup_jobs SET stripe_session_id = ? WHERE id = ? AND environment = ? AND paid_at IS NULL')
            ->execute([(string) ($session['id'] ?? ''), $job['id'], current_environment()]);
        cu_keep_job_past($pdo, (int) $job['id'], is_int($session['expires_at'] ?? null) ? $session['expires_at'] : time() + CU_CHECKOUT_MINUTES * 60);
        return (string) $session['url'];
    } finally {
        $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);
    }
}

/** The payment page already opened for a job when it can still be used, so a job never has two that could both be paid. */
function cu_open_checkout(PDO $pdo, array $job, string $token): ?string
{
    $id = (string) ($job['stripe_session_id'] ?? '');
    if ($id === '') {
        return null;
    }
    try {
        $session = premium_stripe('checkout.retrieve', $id);
    } catch (PremiumStripeUnavailable $e) {
        return null;
    }
    // A payment that went through before Stripe's notice arrived unlocks the books now, instead of being taken a second time.
    if (($session['status'] ?? '') === 'complete') {
        cu_fulfil_checkout($pdo, $session);
        return cu_books_url($token);
    }
    if (($session['status'] ?? '') !== 'open') {
        return null;
    }
    $endsAt = (int) ($session['expires_at'] ?? 0);
    if ($endsAt - time() >= 15 * 60 && is_string($session['url'] ?? null)) {
        cu_keep_job_past($pdo, (int) $job['id'], $endsAt);
        return $session['url'];
    }
    // A page about to close is closed now, so the visitor gets a fresh one rather than one that times out while they type.
    try {
        premium_stripe('checkout.expire', $id);
    } catch (PremiumStripeUnavailable $e) {
        error_log('catchup: could not close payment page ' . $id . ' for job ' . $job['id'] . ': ' . $e->getMessage());
    }
    return null;
}

/** A Stripe id that may arrive as a plain string or as an expanded object. */
function cu_stripe_id(mixed $value): ?string
{
    $id = is_array($value) ? ($value['id'] ?? null) : $value;
    return is_string($id) && $id !== '' ? $id : null;
}

/**
 * Unlocks the job a paid Stripe session is for. The success page and Stripe's notice both call it, and only the first sends the emails.
 * True when the session's job is paid. Only Stripe's notice, with $fromStripe, tells the admin about a payment that unlocked nothing.
 */
function cu_fulfil_checkout(PDO $pdo, array $session, bool $fromStripe = false): bool
{
    $meta = $session['metadata'] ?? [];
    $jobId = $meta['catchup_job'] ?? null;
    if (($meta['argo_product'] ?? '') !== 'catchup'
        || ($meta['environment'] ?? '') !== current_environment()
        || !premium_stripe_mode_matches($session)
        || ($session['mode'] ?? '') !== 'payment'
        || ($session['payment_status'] ?? '') !== 'paid'
        || !is_string($jobId) || !ctype_digit($jobId)) {
        return false;
    }

    $email = strtolower(trim((string) ($session['customer_details']['email'] ?? '')));
    $email = filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    $currency = is_string($session['currency'] ?? null) && preg_match('/^[A-Za-z]{3}\z/', $session['currency']) ? strtoupper($session['currency']) : null;
    $amount = is_int($session['amount_total'] ?? null) ? $session['amount_total'] : null;
    $sessionId = (string) ($session['id'] ?? '');

    $stmt = $pdo->prepare(
        'UPDATE catchup_jobs
         SET paid_at = NOW(), stripe_session_id = ?, stripe_payment_intent = ?, amount_cents = ?, paid_currency = ?, email = COALESCE(?, email),
             expires_at = DATE_ADD(NOW(), INTERVAL ? DAY)
         WHERE id = ? AND environment = ? AND paid_at IS NULL'
    );
    $stmt->execute([$sessionId, cu_stripe_id($session['payment_intent'] ?? null), $amount, $currency, $email, CU_PAID_DAYS, (int) $jobId, current_environment()]);
    if ($stmt->rowCount() === 1) {
        cu_mark_paid_files($pdo, (int) $jobId, is_int($session['created'] ?? null) ? $session['created'] : time());
        // The link is stored nowhere on this server, so it is read back from the address Stripe returns the buyer to.
        parse_str((string) parse_url((string) ($session['success_url'] ?? ''), PHP_URL_QUERY), $query);
        $token = $query['job'] ?? null;
        if ($email !== null && cu_valid_token($token)) {
            premium_mail('cu_send_books_email', $email, $token);
        }
        premium_mail('cu_notify_admin_of_sale', $email, $amount, $currency, (int) $jobId);
        return true;
    }

    $job = cu_job_by_id($pdo, (int) $jobId);
    $paid = $job !== null && cu_is_paid($job);
    if ($fromStripe && ($job === null || $job['stripe_session_id'] !== $sessionId)) {
        $reason = match (true) {
            $job === null => 'The books it was for have expired and been deleted.',
            $job['refunded_at'] !== null => 'These books were refunded earlier, so this payment did not unlock them again.',
            default => 'These books were already paid for by another payment, so this one is a second charge.',
        };
        premium_mail('cu_notify_admin_of_problem', $email, $amount, $currency, (int) $jobId, $sessionId, $reason);
    }
    return $paid;
}

/** The files a payment covers are the ones uploaded before its payment page opened, and those can no longer be taken out of the job. */
function cu_mark_paid_files(PDO $pdo, int $jobId, int $sessionCreatedAt): void
{
    $pdo->prepare('UPDATE catchup_files SET paid_for = 1 WHERE job_id = ? AND created_at <= FROM_UNIXTIME(?)')->execute([$jobId, $sessionCreatedAt]);
    // Books built after the page opened may hold files the payment does not cover, so they are rebuilt and those files are checked.
    $pdo->prepare(
        "UPDATE catchup_jobs SET status = 'uploading'
         WHERE id = ? AND environment = ? AND EXISTS (SELECT 1 FROM catchup_files WHERE job_id = ? AND paid_for = 0 AND status = 'done')"
    )->execute([$jobId, current_environment(), $jobId]);
}

/** A full refund of the payment that unlocked the books locks them again. Refunding a second, mistaken payment leaves them open. */
function cu_record_refund(PDO $pdo, array $charge): void
{
    $meta = $charge['metadata'] ?? [];
    $jobId = $meta['catchup_job'] ?? null;
    if (($meta['argo_product'] ?? '') !== 'catchup'
        || ($meta['environment'] ?? '') !== current_environment()
        || ($charge['refunded'] ?? false) !== true
        || !premium_stripe_mode_matches($charge)
        || !is_string($jobId) || !ctype_digit($jobId)) {
        return;
    }
    $pdo->prepare(
        'UPDATE catchup_jobs SET refunded_at = COALESCE(refunded_at, NOW())
         WHERE id = ? AND environment = ? AND (stripe_payment_intent IS NULL OR stripe_payment_intent = ?)'
    )->execute([(int) $jobId, current_environment(), cu_stripe_id($charge['payment_intent'] ?? null) ?? '']);
}

function cu_send_books_email(string $email, string $token): bool
{
    $url = htmlspecialchars(cu_books_url($token), ENT_QUOTES, 'UTF-8');
    $days = CU_PAID_DAYS;
    $body = <<<HTML
        <h1>Your books are ready</h1>
        <p>Thank you for your purchase. Your finished books are unlocked and waiting at the link below.</p>
        <div class="button-container"><a class="button" href="{$url}">Open my books</a></div>
        <h3>What you can do there</h3>
        <ul>
            <li>See every transaction, sorted into categories, and change any that are not right.</li>
            <li>Download the books as an Excel file to send to your accountant.</li>
            <li>Download a file that opens in Argo Books, if you want to keep your books there from now on.</li>
        </ul>
        <p>Keep this email. The link is the only way back to your books, and anyone who has it can open them. Your books stay available for {$days} days, then they are deleted.</p>
        <p>Your receipt comes in a separate email from Stripe. If anything looks wrong, reply to this email and I will sort it out.</p>
        HTML;
    return send_styled_email($email, 'Your books are ready', $body, 'blue', null, null, null, [], 'Your finished books are unlocked. Open them with the link inside.');
}

/** Emails a visitor the link to a preview they have not paid for, so they can come back to it. */
function cu_send_preview_email(string $email, string $token): bool
{
    $url = htmlspecialchars(cu_books_url($token), ENT_QUOTES, 'UTF-8');
    $days = CU_PREVIEW_DAYS;
    $price = htmlspecialchars(cu_price_label(), ENT_QUOTES, 'UTF-8');
    $body = <<<HTML
        <h1>Your books preview</h1>
        <p>Here is the link to the books we built from your files. It shows your totals and the first few transactions.</p>
        <div class="button-container"><a class="button" href="{$url}">Open my preview</a></div>
        <p>Unlocking the full books is a one-time {$price}. You get every transaction sorted, an Excel file for your accountant, and a file that opens in Argo Books.</p>
        <p>The preview is kept for {$days} days, then it is deleted along with everything read from your files.</p>
        HTML;
    return send_styled_email($email, 'Your books preview from Argo Books', $body, 'blue', null, null, null, [], 'The link to your books preview is inside.');
}

function cu_notify_admin_of_sale(?string $email, ?int $amountCents, ?string $currency, int $jobId): bool
{
    try {
        if (!admin_notification_enabled('notify_new_customer')) {
            return true;
        }
        $who = htmlspecialchars($email ?? 'no email given');
        $paid = $amountCents === null ? 'unknown' : number_format($amountCents / 100, 2) . ' ' . htmlspecialchars((string) $currency);
        $env = htmlspecialchars(current_environment());
        $body = <<<HTML
            <h2>Catch-up bookkeeping sale 🎉</h2>
            <p>Someone just paid to unlock their finished books.</p>
            <ul>
                <li><strong>Customer:</strong> {$who}</li>
                <li><strong>Paid (with tax):</strong> {$paid}</li>
                <li><strong>Job:</strong> {$jobId}</li>
                <li><strong>Environment:</strong> {$env}</li>
            </ul>
            HTML;
        return send_styled_email(admin_notification_email(), '[Argo Books] Catch-up bookkeeping sale', $body, 'premium', null, null, $email);
    } catch (Throwable $e) {
        error_log('catchup: admin sale notice failed: ' . $e->getMessage());
        return false;
    }
}

/** Tells the admin about money taken for books it did not unlock, which needs a refund or a look in Stripe. */
function cu_notify_admin_of_problem(?string $email, ?int $amountCents, ?string $currency, int $jobId, string $sessionId, string $reason): bool
{
    try {
        $who = htmlspecialchars($email ?? 'no email given');
        $paid = $amountCents === null ? 'unknown' : number_format($amountCents / 100, 2) . ' ' . htmlspecialchars((string) $currency);
        $why = htmlspecialchars($reason);
        $session = htmlspecialchars($sessionId);
        $env = htmlspecialchars(current_environment());
        $body = <<<HTML
            <h2>A catch-up payment unlocked nothing</h2>
            <p>{$why}</p>
            <p>Look the payment up in Stripe and refund it if it should not stand.</p>
            <ul>
                <li><strong>Customer:</strong> {$who}</li>
                <li><strong>Paid (with tax):</strong> {$paid}</li>
                <li><strong>Job:</strong> {$jobId}</li>
                <li><strong>Stripe session:</strong> {$session}</li>
                <li><strong>Environment:</strong> {$env}</li>
            </ul>
            HTML;
        return send_styled_email(admin_notification_email(), '[Argo Books] Catch-up payment needs a look', $body, 'red', null, null, $email);
    } catch (Throwable $e) {
        error_log('catchup: admin payment problem notice failed for job ' . $jobId . ': ' . $e->getMessage());
        return false;
    }
}
