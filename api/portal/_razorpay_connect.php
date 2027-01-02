<?php
// Connecting and disconnecting a business's Razorpay account, for connect.php and connect-callback.php.

require_once __DIR__ . '/_razorpay.php';

/** Finishes Razorpay's redirect back to the site and returns what to show: connected, access_denied, merchant_rejected, failed or expired. */
function razorpay_handle_callback(PDO $pdo, array $query): string
{
    $state = is_string($query['state'] ?? null) ? $query['state'] : '';
    if ($state === '') {
        return 'expired';
    }

    $stmt = $pdo->prepare(
        "SELECT id, company_id FROM portal_oauth_states
         WHERE state_token = ? AND provider = 'razorpay' AND expires_at > NOW()
         LIMIT 1"
    );
    $stmt->execute([$state]);
    $oauthState = $stmt->fetch();
    if (!$oauthState) {
        return 'expired';
    }

    $companyId = (int) $oauthState['company_id'];
    $pdo->prepare('DELETE FROM portal_oauth_states WHERE id = ?')->execute([$oauthState['id']]);
    $pdo->query('DELETE FROM portal_oauth_states WHERE expires_at <= NOW()');

    // Razorpay sends a refusal back together with the state, so the state is checked first and nobody else can set this business's error.
    $error = is_string($query['error'] ?? null) ? trim($query['error']) : '';
    if ($error !== '') {
        $errorCode = razorpay_callback_error_code($error);
        razorpay_set_connect_error($pdo, $companyId, $errorCode);
        return $errorCode;
    }

    try {
        $code = is_string($query['code'] ?? null) ? $query['code'] : '';
        if ($code === '') {
            throw new RazorpayException('Razorpay sent back neither a code nor an error.');
        }
        if (!razorpay_configured()) {
            throw new RazorpayException('Razorpay is switched off or has no client keys on this site.');
        }
        razorpay_save_connection($pdo, $companyId, razorpay_exchange_code($code));
        return 'connected';
    } catch (Throwable $e) {
        error_log("Razorpay connect for company $companyId: " . $e->getMessage());
        try {
            razorpay_set_connect_error($pdo, $companyId, RAZORPAY_ERROR_FAILED);
        } catch (Throwable $inner) {
            error_log("Razorpay connect for company $companyId: could not record the failure: " . $inner->getMessage());
        }
        return RAZORPAY_ERROR_FAILED;
    }
}

/** Ends the company's Razorpay connection at the owner's request, asking Razorpay to revoke the access token first. */
function razorpay_disconnect(PDO $pdo, int $companyId): void
{
    $company = razorpay_company($pdo, $companyId);
    if ($company && razorpay_configured() && razorpay_is_connected($company) && !empty($company['razorpay_access_token'])) {
        // The revoke is best effort, so an owner can always disconnect even when Razorpay cannot be reached.
        try {
            if (!razorpay_revoke(portal_decrypt($company['razorpay_access_token']), 'access_token')) {
                error_log("Razorpay disconnect for company $companyId: Razorpay did not confirm the token was revoked.");
            }
        } catch (Throwable $e) {
            error_log("Razorpay disconnect for company $companyId: revoking the token failed: " . $e->getMessage());
        }
    }
    razorpay_clear_connection($pdo, $companyId, null);
}
