<?php
require_once __DIR__ . '/../../env_helper.php';
require_once __DIR__ . '/switch.php';

const SALLA_API_BASE = 'https://api.salla.dev/admin/v2';
const SALLA_TOKEN_URL = 'https://accounts.salla.sa/oauth2/token';
const SALLA_USER_INFO_URL = 'https://accounts.salla.sa/oauth2/user/info';

/**
 * The Salla app's settings for this server, read from .env on each call so tests can change them.
 *
 * @return array{client_id: string, client_secret: string, webhook_secret: string, app_id: string}
 */
function salla_config(): array
{
    return [
        'client_id' => (string) env('SALLA_CLIENT_ID', ''),
        'client_secret' => (string) env('SALLA_CLIENT_SECRET', ''),
        'webhook_secret' => (string) env('SALLA_WEBHOOK_SECRET', ''),
        'app_id' => (string) env('SALLA_APP_ID', ''),
    ];
}

/**
 * Whether this server has what it needs to verify Salla's webhooks and renew a store's tokens.
 */
function salla_configured(): bool
{
    $config = salla_config();
    return $config['client_id'] !== '' && $config['client_secret'] !== '' && $config['webhook_secret'] !== '';
}
