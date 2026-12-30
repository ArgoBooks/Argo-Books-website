<?php
require_once __DIR__ . '/free_copies.php';

/**
 * Each game's itch.io page under the studio's itch account, by our game id, with the game id itch's API knows it by.
 */
const SLOWSUNDAY_ITCH_GAMES = [
    'farmus' => ['slug' => 'farmus-maximus', 'itch_id' => 5639377],
    'fishus' => ['slug' => 'fishus-maximus', 'itch_id' => 5639386],
    'mosaicus' => ['slug' => 'mosaicus-maximus', 'itch_id' => 5639422],
    'legionus' => ['slug' => 'legionus-maximus', 'itch_id' => 5639434],
];

const SLOWSUNDAY_ITCH_USER = 'slow-sunday-games';
const SLOWSUNDAY_ITCH_SOURCE = 'itch bundle';

/**
 * Reads the download key out of an itch download link or a bare key.
 *
 * @return array{key:string, game:?string, ours:bool}|null game is our id when the link names one of our pages; ours is false for a link to someone else's game
 */
function slowsunday_itch_parse_key(mixed $input): ?array
{
    if (!is_string($input)) {
        return null;
    }
    $input = trim($input);
    if (preg_match('#^[A-Za-z0-9_-]{20,128}$#', $input) === 1) {
        return ['key' => $input, 'game' => null, 'ours' => true];
    }
    if (preg_match('#^(?:https?://)?([a-z0-9-]+)\.itch\.io/([a-z0-9_-]+)/download/([A-Za-z0-9_-]{20,128})(?:[/?\#].*)?$#i', $input, $m) !== 1) {
        return null;
    }
    $game = null;
    foreach (SLOWSUNDAY_ITCH_GAMES as $id => $itch) {
        if (strcasecmp($itch['slug'], $m[2]) === 0) {
            $game = $id;
        }
    }
    $ours = strcasecmp($m[1], SLOWSUNDAY_ITCH_USER) === 0 && $game !== null;
    return ['key' => $m[3], 'game' => $ours ? $game : null, 'ours' => $ours];
}

/**
 * Asks itch.io whether a download key belongs to a game.
 *
 * @return ?bool null when itch cannot be reached or refuses the API key
 */
function slowsunday_itch_key_valid(int $itchGameId, string $key): ?bool
{
    $ch = curl_init('https://api.itch.io/games/' . $itchGameId . '/download_keys?' . http_build_query(['download_key' => $key]));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . slowsunday_itch_api_key()],
    ]);
    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);

    $data = json_decode($body === false ? '' : (string) $body, true);
    if (isset($data['download_key']['game_id'])) {
        return (int) $data['download_key']['game_id'] === $itchGameId;
    }
    if (in_array('invalid download key', (array) ($data['errors'] ?? []), true)) {
        return false;
    }
    error_log('slowsunday itch key lookup: HTTP ' . $status . ' ' . substr((string) $body, 0, 200));
    return null;
}

function slowsunday_itch_api_key(): string
{
    return trim((string) ($_ENV['ITCH_API_KEY'] ?? ''));
}

/**
 * Unlocks the game an itch.io download key is for, once per key, by giving the email a free copy.
 *
 * @param ?callable $lookup fn(int $itchGameId, string $key): ?bool, which tests replace
 * @return array{result:string, game:?string, emailed:bool} result is 'given', 'owned', 'bad_email', 'bad_key', 'wrong_game', 'redeemed', 'unconfigured' or 'unavailable'
 */
function slowsunday_redeem_itch_key(PDO $pdo, mixed $input, mixed $email, ?callable $lookup = null): array
{
    $answer = fn (string $result, ?string $game = null, bool $emailed = false): array => ['result' => $result, 'game' => $game, 'emailed' => $emailed];

    $email = slowsunday_normalize_email($email);
    if ($email === null) {
        return $answer('bad_email');
    }
    $parsed = slowsunday_itch_parse_key($input);
    if ($parsed === null) {
        return $answer('bad_key');
    }
    if (!$parsed['ours']) {
        return $answer('wrong_game');
    }

    $stmt = $pdo->prepare('SELECT game, email FROM slowsunday_itch_keys WHERE environment = ? AND download_key = ?');
    $stmt->execute([current_environment(), $parsed['key']]);
    $used = $stmt->fetch();
    if ($used !== false) {
        return $answer($used['email'] === $email ? 'owned' : 'redeemed', $used['game']);
    }

    if ($lookup === null) {
        if (slowsunday_itch_api_key() === '') {
            return $answer('unconfigured');
        }
        $lookup = 'slowsunday_itch_key_valid';
    }

    // A link names its game, so that game is asked first and the others only if itch says no.
    $order = array_keys(SLOWSUNDAY_ITCH_GAMES);
    if ($parsed['game'] !== null) {
        $order = array_values(array_unique(array_merge([$parsed['game']], $order)));
    }
    $game = null;
    $unreachable = false;
    foreach ($order as $id) {
        $valid = $lookup(SLOWSUNDAY_ITCH_GAMES[$id]['itch_id'], $parsed['key']);
        if ($valid === true) {
            $game = $id;
            break;
        }
        $unreachable = $unreachable || $valid === null;
    }
    if ($game === null) {
        return $answer($unreachable ? 'unavailable' : 'bad_key');
    }

    try {
        $pdo->prepare('INSERT INTO slowsunday_itch_keys (environment, download_key, game, email) VALUES (?, ?, ?, ?)')
            ->execute([current_environment(), $parsed['key'], $game, $email]);
    } catch (PDOException $e) {
        if ($e->getCode() !== '23000') {
            throw $e;
        }
        return $answer('redeemed', $game);
    }

    $result = slowsunday_give_free_copy($pdo, $email, $game, substr($parsed['key'], 0, 8), SLOWSUNDAY_ITCH_SOURCE);
    if ($result === 'owned') {
        // The key stays unused, since this email already had the game without it.
        $pdo->prepare('DELETE FROM slowsunday_itch_keys WHERE environment = ? AND download_key = ?')->execute([current_environment(), $parsed['key']]);
        return $answer('owned', $game);
    }
    $info = slowsunday_game($game);
    return $answer($result, $game, $result === 'given' && slowsunday_send_itch_email($email, $info));
}

function slowsunday_itch_steps(array $game): string
{
    return 'To unlock it, download ' . $game['name'] . ', open its settings, choose Restore purchase and enter this email address. '
        . 'We will send you a code and the full game opens up. It works the same way on any computer.';
}

function slowsunday_send_itch_email(string $email, array $game): bool
{
    $intro = 'Your itch.io key unlocked the full ' . $game['name'] . '.';
    $steps = slowsunday_itch_steps($game);

    $html = slowsunday_mail_html(
        '<p>' . slowsunday_h($intro) . '</p>'
        . '<p>' . slowsunday_h($steps) . '</p>'
        . slowsunday_downloads_html($game)
        . '<p>If anything is not right, just reply to this email.</p>'
    );
    $text = "$intro\n\n$steps\n\n" . slowsunday_downloads_text($game)
        . "\nIf anything is not right, just reply to this email.\n\nSlow Sunday Games\n" . slowsunday_site_url() . "\n";

    return slowsunday_send_mail($email, $game['name'] . ' is unlocked', $html, $text, ['kind' => 'itch.io key']);
}
