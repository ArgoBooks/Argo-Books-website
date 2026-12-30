<?php
require_once __DIR__ . '/pipeline.php';
require_once __DIR__ . '/../../slowsunday/lib/restore.php';

const PIXELTWIN_RECOVERY_SCOPE = 'pixeltwin';
const PIXELTWIN_MOVABLE_ORDERS = "(status IN ('paid','drawing','drawn','animating','ready') OR (status = 'failed' AND error_code = 'animate_failed'))";

function pixeltwin_kept_path(int $orderId): string
{
    return pixeltwin_config()['storage_dir'] . '/kept/' . $orderId . '.json';
}

// A per-request temp file lets a delivery that loses the race throw its copy away without touching the winner's.
function pixeltwin_stage_pixel_art(array $order): ?string
{
    if (!is_file(pixeltwin_order_dir((int) $order['id']) . '/east.png')) {
        return null;
    }
    $body = pixeltwin_result($order)['body'];
    $clips = $body['clips'] ?? [];
    $whole = ($body['character'] ?? '') !== '' && $clips !== [];
    foreach ($clips as $frames) {
        $whole = $whole && $frames !== [] && !in_array('', $frames, true);
    }
    if (!$whole) {
        return null;
    }

    $temp = pixeltwin_kept_path((int) $order['id']) . '.' . bin2hex(random_bytes(6)) . '.tmp';
    pixeltwin_write_file($temp, json_encode(['species' => $body['species'], 'character' => $body['character'], 'clips' => $clips]));
    return $temp;
}

function pixeltwin_kept_pets(PDO $pdo, string $email): array
{
    $stmt = $pdo->prepare("SELECT id FROM pixeltwin_orders WHERE environment = ? AND email = ? AND status = 'delivered' ORDER BY id");
    $stmt->execute([current_environment(), $email]);
    return pixeltwin_kept_pets_of($stmt->fetchAll(PDO::FETCH_COLUMN));
}

/**
 * The kept pixel art of these delivered orders, skipping any whose file is gone.
 */
function pixeltwin_kept_pets_of(array $orderIds): array
{
    $pets = [];
    foreach ($orderIds as $id) {
        $path = pixeltwin_kept_path((int) $id);
        $kept = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
        if (is_array($kept)) {
            $pets[] = ['id' => (int) $id, 'species' => $kept['species'], 'character' => $kept['character'], 'clips' => $kept['clips']];
        }
    }
    return $pets;
}

// Checks only that a kept file exists, so asking for a code never reads every pet's pixel art.
function pixeltwin_has_pets_to_recover(PDO $pdo, string $email): bool
{
    $credits = $pdo->prepare('SELECT 1 FROM pixeltwin_credits WHERE environment = ? AND email = ? AND used_by_order_id IS NULL AND refunded_at IS NULL LIMIT 1');
    $credits->execute([current_environment(), $email]);
    if ($credits->fetchColumn() !== false) {
        return true;
    }
    $stmt = $pdo->prepare("SELECT id, status FROM pixeltwin_orders WHERE environment = ? AND email = ? AND (status = 'delivered' OR " . PIXELTWIN_MOVABLE_ORDERS . ')');
    $stmt->execute([current_environment(), $email]);
    foreach ($stmt->fetchAll() as $row) {
        if ($row['status'] !== 'delivered' || is_file(pixeltwin_kept_path((int) $row['id']))) {
            return true;
        }
    }
    return false;
}

function pixeltwin_send_recovery_code(string $email, string $code): bool
{
    $html = slowsunday_mail_html(
        '<p>Here is your code to get your photo pets back:</p>'
        . '<p style="font-size:30px;letter-spacing:6px;font-weight:bold;margin:16px 0;">' . slowsunday_h($code) . '</p>'
        . '<p>Type it into Pixel Twin within 15 minutes. If you did not ask for it, you can ignore this email.</p>'
    );
    $text = "Here is your code to get your photo pets back: $code\n\n"
        . "Type it into Pixel Twin within 15 minutes. If you did not ask for it, you can ignore this email.\n\nSlow Sunday Games\n" . slowsunday_site_url() . "\n";

    return slowsunday_send_mail($email, 'Your Pixel Twin code: ' . $code, $html, $text, ['kind' => 'Pixel Twin recovery code']);
}

// A caller answers the same whether or not this returns a code, so the endpoint never shows who has bought.
function pixeltwin_issue_recovery_code(PDO $pdo, string $email): ?string
{
    if (!pixeltwin_has_pets_to_recover($pdo, $email)) {
        return null;
    }
    $code = slowsunday_new_code($pdo, $email, PIXELTWIN_RECOVERY_SCOPE);
    pixeltwin_send_recovery_code($email, $code);
    return $code;
}

// Null for a wrong code, else the kept pets and how many unfinished orders moved to this player.
function pixeltwin_recover(PDO $pdo, string $email, string $code, string $player): ?array
{
    $codeId = slowsunday_check_restore_code($pdo, $email, $code, PIXELTWIN_RECOVERY_SCOPE);
    if ($codeId === null || !slowsunday_use_code($pdo, $codeId)) {
        return null;
    }

    $move = $pdo->prepare('UPDATE pixeltwin_orders SET steam_id = ? WHERE environment = ? AND email = ? AND ' . PIXELTWIN_MOVABLE_ORDERS);
    $move->execute([$player, current_environment(), $email]);
    $pdo->prepare('UPDATE pixeltwin_credits SET steam_id = ? WHERE environment = ? AND email = ? AND used_by_order_id IS NULL AND refunded_at IS NULL')
        ->execute([$player, current_environment(), $email]);

    return ['pets' => pixeltwin_kept_pets($pdo, $email), 'moved' => $move->rowCount()];
}
