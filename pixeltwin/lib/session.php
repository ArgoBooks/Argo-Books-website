<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/http.php';

const PIXELTWIN_SESSION_SECONDS = 12 * 3600;
const PIXELTWIN_DEV_STEAM_ID = '76561190000000001';

/**
 * The dev ticket works only on a sandbox server reached from the same machine, with the flag set to exactly "1".
 */
function pixeltwin_dev_bypass_allowed(): bool
{
    return current_environment() === 'sandbox'
        && env('PIXELTWIN_DEV_BYPASS') === '1'
        && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
}

/**
 * The Steam ID the ticket belongs to, or null when Steam does not vouch for it.
 */
function pixeltwin_verify_ticket(string $ticketHex): ?string
{
    if ($ticketHex === 'dev' && pixeltwin_dev_bypass_allowed()) {
        return PIXELTWIN_DEV_STEAM_ID;
    }
    if (!preg_match('/^[0-9a-fA-F]{2,8192}\z/', $ticketHex)) {
        return null;
    }

    $cfg = pixeltwin_config();
    $url = 'https://partner.steam-api.com/ISteamUserAuth/AuthenticateUserTicket/v1/'
        . '?key=' . rawurlencode($cfg['steam_key'])
        . '&appid=' . $cfg['steam_app_id']
        . '&ticket=' . rawurlencode($ticketHex)
        . '&identity=pixeltwin';

    $res = pixeltwin_http('GET', $url, [], null, 15);
    if ($res['status'] !== 200) {
        error_log('pixeltwin_verify_ticket: Steam answered HTTP ' . $res['status']);
        return null;
    }

    $params = json_decode($res['body'], true)['response']['params'] ?? null;
    if (!is_array($params)
        || ($params['result'] ?? null) !== 'OK'
        || ($params['publisherbanned'] ?? true) !== false
        || !is_string($params['steamid'] ?? null)
        || !preg_match('/^\d{17}\z/', $params['steamid'])) {
        return null;
    }

    return pixeltwin_player_refused($params['steamid']) ? null : $params['steamid'];
}

function pixeltwin_is_web_player(string $player): bool
{
    return preg_match('/^[0-9a-f]{64}\z/', $player) === 1;
}

/**
 * The website copy's player id is the hash of its secret key, so the key itself is never stored.
 */
function pixeltwin_web_player(string $key): ?string
{
    if (!pixeltwin_is_web_player($key)) {
        return null;
    }
    $player = hash('sha256', $key);
    return pixeltwin_player_refused($player) ? null : $player;
}

/**
 * Production refuses the dev Steam ID, and a sandbox server, which moves no money but still pays for Gemini and PixelLab, takes only listed testers and local web players.
 */
function pixeltwin_player_refused(string $player): bool
{
    if (pixeltwin_is_web_player($player)) {
        return current_environment() !== 'production' && !pixeltwin_dev_bypass_allowed();
    }
    if (current_environment() === 'production') {
        return $player === PIXELTWIN_DEV_STEAM_ID;
    }
    $listed = array_map('trim', explode(',', (string) env('PIXELTWIN_SANDBOX_STEAM_IDS', '')));
    return $player !== PIXELTWIN_DEV_STEAM_ID && !in_array($player, $listed, true);
}

/**
 * The secret must be long enough that an unset value cannot produce tokens anyone could forge.
 */
function pixeltwin_session_secret(): ?string
{
    $secret = pixeltwin_config()['session_secret'];
    return strlen($secret) >= 32 ? $secret : null;
}

function pixeltwin_issue_session(string $player): string
{
    $secret = pixeltwin_session_secret();
    if ($secret === null || !(preg_match('/^\d{17}\z/', $player) || pixeltwin_is_web_player($player)) || pixeltwin_player_refused($player)) {
        throw new RuntimeException('Pixel Twin sessions are not configured');
    }

    $payload = $player . '.' . (time() + PIXELTWIN_SESSION_SECONDS);
    return $payload . '.' . hash_hmac('sha256', $payload, $secret);
}

function pixeltwin_session_player(string $token): ?string
{
    $secret = pixeltwin_session_secret();
    $parts = explode('.', $token);
    if ($secret === null || count($parts) !== 3) {
        return null;
    }

    [$player, $expires, $mac] = $parts;
    if (!(preg_match('/^\d{17}\z/', $player) || pixeltwin_is_web_player($player)) || !ctype_digit($expires) || pixeltwin_player_refused($player)) {
        return null;
    }
    if (!hash_equals(hash_hmac('sha256', "$player.$expires", $secret), $mac)) {
        return null;
    }

    return (int) $expires > time() ? $player : null;
}

/**
 * The signed-in player id from the Bearer header; ends the request with 401 otherwise.
 */
function pixeltwin_require_session(): string
{
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if (preg_match('/^Bearer\s+(\S+)\z/i', $header, $m)) {
        $player = pixeltwin_session_player($m[1]);
        if ($player !== null) {
            return $player;
        }
    }
    send_error_response(401, 'Sign in again', 'UNAUTHORIZED');
}
