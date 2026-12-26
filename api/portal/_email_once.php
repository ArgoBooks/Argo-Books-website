<?php
/**
 * Sends an invoice email at most once per key, so a desktop retrying a phone's send never emails the customer twice.
 */

const PORTAL_EMAIL_KEY_DAYS = 30;
const PORTAL_EMAIL_PENDING_SECONDS = 600;

/**
 * Runs $send unless this company already used $key, answering emailSent (null while the first send is still running) and whether this was a repeat.
 *
 * @param callable(): bool $send
 * @return array{emailSent: ?bool, repeat: bool}
 */
function portal_send_invoice_email_once(PDO $pdo, int $companyId, string $invoiceId, ?string $key, callable $send): array
{
    if ($key === null) {
        return ['emailSent' => portal_try_send($send), 'repeat' => false];
    }

    $environment = current_environment();
    $pdo->prepare(
        'DELETE FROM portal_email_sends WHERE environment = ? AND company_id = ? AND send_key = ? AND created_at < NOW() - INTERVAL ' . PORTAL_EMAIL_KEY_DAYS . ' DAY'
    )->execute([$environment, $companyId, $key]);

    $claim = $pdo->prepare('INSERT IGNORE INTO portal_email_sends (environment, company_id, send_key, invoice_id) VALUES (?, ?, ?, ?)');
    $claim->execute([$environment, $companyId, $key, $invoiceId]);
    if ($claim->rowCount() === 0) {
        $stmt = $pdo->prepare(
            'SELECT email_sent, created_at < NOW() - INTERVAL ' . PORTAL_EMAIL_PENDING_SECONDS . ' SECOND AS abandoned
             FROM portal_email_sends WHERE environment = ? AND company_id = ? AND send_key = ?'
        );
        $stmt->execute([$environment, $companyId, $key]);
        $row = $stmt->fetch();
        if ($row === false) {
            return ['emailSent' => null, 'repeat' => true];
        }
        if ($row['email_sent'] !== null && (int) $row['email_sent'] === 0) {
            // A send that failed sent nothing, so the same key may try again; the update lets only one retry through.
            $retry = $pdo->prepare('UPDATE portal_email_sends SET email_sent = NULL, created_at = NOW() WHERE environment = ? AND company_id = ? AND send_key = ? AND email_sent = 0');
            $retry->execute([$environment, $companyId, $key]);
            if ($retry->rowCount() === 1) {
                return portal_finish_send($pdo, $environment, $companyId, $key, $send);
            }
            return ['emailSent' => null, 'repeat' => true];
        }
        if ($row['email_sent'] !== null) {
            return ['emailSent' => (bool) $row['email_sent'], 'repeat' => true];
        }
        // A send that never recorded its result may have reached the customer, so it counts as sent rather than risking a second email.
        return ['emailSent' => (bool) $row['abandoned'] ? true : null, 'repeat' => true];
    }

    return portal_finish_send($pdo, $environment, $companyId, $key, $send);
}

/**
 * @param callable(): bool $send
 * @return array{emailSent: bool, repeat: bool}
 */
function portal_finish_send(PDO $pdo, string $environment, int $companyId, string $key, callable $send): array
{
    $sent = portal_try_send($send);
    $pdo->prepare('UPDATE portal_email_sends SET email_sent = ? WHERE environment = ? AND company_id = ? AND send_key = ?')
        ->execute([$sent ? 1 : 0, $environment, $companyId, $key]);
    return ['emailSent' => $sent, 'repeat' => false];
}

/** Whether an email under this key already went, or may have: true for a send that never recorded its result. */
function portal_email_key_was_sent(PDO $pdo, int $companyId, string $key): bool
{
    $stmt = $pdo->prepare(
        'SELECT email_sent, created_at < NOW() - INTERVAL ' . PORTAL_EMAIL_PENDING_SECONDS . ' SECOND AS abandoned
         FROM portal_email_sends WHERE environment = ? AND company_id = ? AND send_key = ? AND created_at >= NOW() - INTERVAL ' . PORTAL_EMAIL_KEY_DAYS . ' DAY'
    );
    $stmt->execute([current_environment(), $companyId, $key]);
    $row = $stmt->fetch();
    if ($row === false) {
        return false;
    }
    return $row['email_sent'] === null ? (bool) $row['abandoned'] : (int) $row['email_sent'] === 1;
}

/** Deletes keys older than the 30 days they are kept for, in both environments, since only production runs crons; answers how many went. */
function portal_email_sends_purge(PDO $pdo): int
{
    $stmt = $pdo->prepare('DELETE FROM portal_email_sends WHERE created_at < NOW() - INTERVAL ' . PORTAL_EMAIL_KEY_DAYS . ' DAY');
    $stmt->execute();
    return $stmt->rowCount();
}

/** @param callable(): bool $send */
function portal_try_send(callable $send): bool
{
    try {
        return (bool) $send();
    } catch (\Throwable $e) {
        error_log('Invoice email failed: ' . $e->getMessage());
        return false;
    }
}
