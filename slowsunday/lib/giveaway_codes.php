<?php
require_once __DIR__ . '/free_copies.php';

// No 0, O, 1 or I, so a code copied by hand cannot be mistyped between them.
const SLOWSUNDAY_GIVEAWAY_CODE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
const SLOWSUNDAY_GIVEAWAY_CODE_LENGTH = 12;
// A code posted online then unlocks a few computers, not everyone who reads it.
const SLOWSUNDAY_GIVEAWAY_CODE_INSTALLS = 3;
// A teacher's one code covers a classroom of computers.
const SLOWSUNDAY_CLASSROOM_CODE_INSTALLS = 30;

function slowsunday_new_giveaway_code(): string
{
    $code = '';
    for ($i = 0; $i < SLOWSUNDAY_GIVEAWAY_CODE_LENGTH; $i++) {
        $code .= SLOWSUNDAY_GIVEAWAY_CODE_ALPHABET[random_int(0, strlen(SLOWSUNDAY_GIVEAWAY_CODE_ALPHABET) - 1)];
    }
    return $code;
}

function slowsunday_format_giveaway_code(string $code): string
{
    return implode('-', str_split($code, 4));
}

/**
 * The code as stored, in capitals without dashes or spaces, or null when it cannot be a giveaway code.
 */
function slowsunday_normalize_giveaway_code(string $code): ?string
{
    $code = strtoupper((string) preg_replace('/[\s-]+/u', '', $code));
    $pattern = '/^[' . SLOWSUNDAY_GIVEAWAY_CODE_ALPHABET . ']{' . SLOWSUNDAY_GIVEAWAY_CODE_LENGTH . '}\z/';
    return preg_match($pattern, $code) === 1 ? $code : null;
}

/**
 * Makes a code for a creator's game that unlocks up to $maxInstalls computers, backed by a free copy whose unlocks are the computers the code is used on.
 */
function slowsunday_add_giveaway_code(PDO $pdo, int $creatorId, string $gameId, int $maxInstalls = SLOWSUNDAY_GIVEAWAY_CODE_INSTALLS): string
{
    // The copy has no email, so Restore purchase never finds it and only the code unlocks it.
    $purchaseId = slowsunday_insert_free_purchase($pdo, '', $gameId, 'giveaway code: #' . $creatorId);
    $code = slowsunday_new_giveaway_code();
    $pdo->prepare('INSERT INTO slowsunday_giveaway_codes (environment, code, game, creator_id, purchase_id, max_installs) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([current_environment(), $code, $gameId, $creatorId, $purchaseId, $maxInstalls]);
    return $code;
}

/**
 * Every giveaway code, oldest first, with how many computers it unlocked, how many it may and when it was first used, by creator id.
 *
 * @return array<int, array<int, array{code:string, installs:int, max_installs:int, first_used:?string}>>
 */
function slowsunday_giveaway_codes_by_creator(PDO $pdo): array
{
    $stmt = $pdo->prepare(
        'SELECT g.creator_id, g.code, g.max_installs, COUNT(u.id) AS installs, MIN(u.created_at) AS first_used
         FROM slowsunday_giveaway_codes g
         LEFT JOIN slowsunday_unlocks u ON u.purchase_id = g.purchase_id AND u.environment = g.environment
         WHERE g.environment = ?
         GROUP BY g.id ORDER BY g.id'
    );
    $stmt->execute([current_environment()]);
    $codes = [];
    foreach ($stmt->fetchAll() as $row) {
        $codes[(int) $row['creator_id']][] = ['code' => $row['code'], 'installs' => (int) $row['installs'], 'max_installs' => (int) $row['max_installs'], 'first_used' => $row['first_used']];
    }
    return $codes;
}

/**
 * Unlocks this copy with a giveaway code, which works on at most the computers its max_installs allows.
 *
 * @return array{result:string, game?:string} result is owned, wrong or other_game, which also gives the code's game
 */
function slowsunday_redeem_giveaway_code(PDO $pdo, string $code, array $game, string $install): array
{
    $code = slowsunday_normalize_giveaway_code($code);
    if ($code === null) {
        return ['result' => 'wrong'];
    }
    $env = current_environment();
    $hash = slowsunday_install_hash($install);
    $own = !$pdo->inTransaction();
    $own && $pdo->beginTransaction();
    try {
        // Locking the code makes computers typing it at once take turns, so it never unlocks more than its limit.
        $find = $pdo->prepare(
            "SELECT g.game, g.purchase_id, g.max_installs FROM slowsunday_giveaway_codes g
             JOIN slowsunday_purchases p ON p.id = g.purchase_id
             WHERE g.environment = ? AND g.code = ? AND p.environment = ? AND p.status = 'paid'
             FOR UPDATE"
        );
        $find->execute([$env, $code, $env]);
        $row = $find->fetch();

        $answer = ['result' => 'wrong'];
        if ($row !== false && $row['game'] !== $game['id']) {
            $answer = ['result' => 'other_game', 'game' => $row['game']];
        } elseif ($row !== false) {
            $used = $pdo->prepare('SELECT install_hash FROM slowsunday_unlocks WHERE purchase_id = ? AND environment = ?');
            $used->execute([$row['purchase_id'], $env]);
            $installs = $used->fetchAll(PDO::FETCH_COLUMN);
            if (in_array($hash, $installs, true) || count($installs) < (int) $row['max_installs']) {
                slowsunday_link_install($pdo, (int) $row['purchase_id'], $hash);
                $answer = ['result' => 'owned'];
            }
        }
        $own && $pdo->commit();
        return $answer;
    } catch (Throwable $e) {
        $own && $pdo->inTransaction() && $pdo->rollBack();
        throw $e;
    }
}
