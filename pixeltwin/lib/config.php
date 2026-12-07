<?php
require_once __DIR__ . '/../../env_helper.php';
require_once __DIR__ . '/../../db_connect.php';

/**
 * Every Pixel Twin setting, read from .env on each call so tests can change them.
 */
function pixeltwin_config(): array
{
    return [
        'steam_app_id' => (int) env('PIXELTWIN_STEAM_APP_ID', 0),
        'steam_key' => (string) env('PIXELTWIN_STEAM_WEB_API_KEY', ''),
        'pixellab_token' => (string) env('PIXELLAB_TOKEN', ''),
        'anthropic_key' => (string) env('ANTHROPIC_API_KEY', ''),
        'session_secret' => (string) env('PIXELTWIN_SESSION_SECRET', ''),
        'vision_model' => (string) (env('PIXELTWIN_VISION_MODEL', '') ?: 'claude-opus-5-5'),
        'max_jobs' => (int) (env('PIXELTWIN_MAX_PIXELLAB_JOBS', '') ?: 6),
        'microtxn_interface' => current_environment() === 'production' ? 'ISteamMicroTxn' : 'ISteamMicroTxnSandbox',
        'storage_dir' => __DIR__ . '/../../storage/pixeltwin',
    ];
}
