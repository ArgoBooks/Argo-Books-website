<?php
require_once __DIR__ . '/config.php';

function pixeltwin_photo_path(string $name): ?string
{
    return preg_match('/^[0-9a-f]{64}\z/', $name) ? pixeltwin_config()['storage_dir'] . '/' . $name . '.enc' : null;
}

/**
 * Stores the photo encrypted under a random name and returns that name.
 */
function pixeltwin_photo_put(string $bytes): string
{
    $name = bin2hex(random_bytes(32));
    $path = pixeltwin_photo_path($name);
    if (file_put_contents($path, portal_encrypt($bytes)) === false) {
        throw new RuntimeException('Could not store the photo.');
    }
    chmod($path, 0600);
    return $name;
}

function pixeltwin_photo_get(string $name): ?string
{
    $path = pixeltwin_photo_path($name);
    if ($path === null || !is_file($path)) {
        return null;
    }
    return portal_decrypt((string) file_get_contents($path));
}

function pixeltwin_photo_delete(?string $name): void
{
    $path = $name === null ? null : pixeltwin_photo_path($name);
    if ($path !== null && is_file($path)) {
        unlink($path);
    }
}