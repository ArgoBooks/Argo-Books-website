<?php
require_once __DIR__ . '/pipeline.php';
require_once __DIR__ . '/../../slowsunday/lib/restore.php';

const PIXELTWIN_RECOVERY_SCOPE = 'pixeltwin';

function pixeltwin_kept_path(int $orderId): string
{
    return pixeltwin_config()['storage_dir'] . '/kept/' . $orderId . '.json';
}

// Only the pixel art is kept, never the photo or the words about the pet, so the privacy policy still holds.
function pixeltwin_keep_pixel_art(array $order): void
{
    $result = pixeltwin_result($order);
    $body = $result['body'];
    pixeltwin_write_file(pixeltwin_kept_path((int) $order['id']), json_encode([
        'species' => $body['species'], 'character' => $body['character'], 'clips' => $body['clips'],
    ]));
}

// The kept pets of this email, oldest first.
function pixeltwin_kept_pets(PDO $pdo, string $email): array
{
    $stmt = $pdo->prepare("SELECT id FROM pixeltwin_orders WHERE environment = ? AND email = ? AND status = 'delivered' ORDER BY id");
    $stmt->execute([current_environment(), $email]);

    $pets = [];
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $id) {
        $path = pixeltwin_kept_path((int) $id);
        $kept = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
        if (is_array($kept)) {
            $pets[] = ['id' => (int) $id, 'species' => $kept['species'], 'character' => $kept['character'], 'clips' => $kept['clips']];
        }
    }
    return $pets;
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

    return slowsunday_send_mail($email, 'Your Pixel Twin code: ' . $code, $html, $text);
}

// Null when the email has no kept pets, so the answer never shows whether an address has bought.
function pixeltwin_issue_recovery_code(PDO $pdo, string $email): ?string
{
    if (pixeltwin_kept_pets($pdo, $email) === []) {
        return null;
    }
    $code = slowsunday_new_code($pdo, $email, PIXELTWIN_RECOVERY_SCOPE);
    pixeltwin_send_recovery_code($email, $code);
    return $code;
}

// The kept pets after the right code, or null for a wrong one.
function pixeltwin_recover(PDO $pdo, string $email, string $code, string $player): ?array
{
    $codeId = slowsunday_check_restore_code($pdo, $email, $code, PIXELTWIN_RECOVERY_SCOPE);
    if ($codeId === null || !slowsunday_use_code($pdo, $codeId)) {
        return null;
    }

    $pdo->prepare(
        "UPDATE pixeltwin_orders SET steam_id = ? WHERE environment = ? AND email = ?
           AND (status IN ('paid','drawing','drawn','animating','ready') OR (status = 'failed' AND error_code = 'animate_failed'))"
    )->execute([$player, current_environment(), $email]);

    return pixeltwin_kept_pets($pdo, $email);
}
