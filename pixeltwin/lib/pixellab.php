<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/http.php';

const PIXELLAB_BASE = 'https://api.pixellab.ai/v2';

/**
 * @throws RuntimeException on a network failure or an HTTP status of 400 or more
 */
function pixellab_call(string $method, string $path, ?array $body = null): array
{
    $token = pixeltwin_config()['pixellab_token'];
    if ($token === '') {
        throw new RuntimeException('PixelLab is not configured');
    }
    $headers = ['Authorization: Bearer ' . $token, 'Content-Type: application/json'];
    $res = pixeltwin_http($method, PIXELLAB_BASE . $path, $headers, $body === null ? null : json_encode($body), 120);
    if ($res['status'] === 0 || $res['status'] >= 400) {
        throw new RuntimeException("PixelLab $method $path answered HTTP " . $res['status'] . ': ' . mb_strcut($res['body'], 0, 200));
    }
    $decoded = json_decode($res['body'], true);
    return is_array($decoded) ? $decoded : [];
}

function pixellab_download(string $url): string
{
    $res = pixeltwin_http('GET', $url, [], null, 60);
    if ($res['status'] !== 200 || $res['body'] === '') {
        throw new RuntimeException('Could not download a PixelLab image (HTTP ' . $res['status'] . ')');
    }
    return $res['body'];
}

/**
 * @return array{status:string, frames:array<string>, character_id:?string, error:?string} status is running, completed or failed
 */
function pixellab_job(string $jobId): array
{
    $job = pixellab_call('GET', '/background-jobs/' . rawurlencode($jobId));
    $state = $job['status'] ?? null;
    $last = is_array($job['last_response'] ?? null) ? $job['last_response'] : [];
    if ($state === 'processing') {
        return ['status' => 'running', 'frames' => [], 'character_id' => null, 'error' => null];
    }
    $characterId = is_string($last['character_id'] ?? null) ? $last['character_id'] : null;
    if (in_array($state, ['failed', 'error', 'cancelled', 'canceled'], true)) {
        $detail = $job['error'] ?? $last['error'] ?? null;
        $text = is_string($detail) && $detail !== '' ? $detail : (is_array($detail) ? (string) json_encode($detail) : '');
        return ['status' => 'failed', 'frames' => [], 'character_id' => $characterId, 'error' => mb_strcut('PixelLab job ended as ' . $state . ($text === '' ? '' : ': ' . $text), 0, 400)];
    }
    if ($state !== 'completed') {
        // A state we do not know yet may still be working, and starting it again would be paid twice.
        return ['status' => 'running', 'frames' => [], 'character_id' => null, 'error' => null];
    }

    $frames = [];
    $images = ($last['images'] ?? null) ?: ($last['frames'] ?? null) ?: [];
    foreach (is_array($images) ? $images : [] as $img) {
        if (is_array($img) && is_string($img['base64'] ?? null) && $img['base64'] !== '') {
            $frames[] = $img['base64'];
        } elseif (is_array($img) && is_string($img['url'] ?? null)) {
            $frames[] = base64_encode(pixellab_download($img['url']));
        } elseif (is_string($img) && str_starts_with($img, 'http')) {
            $frames[] = base64_encode(pixellab_download($img));
        }
    }
    return ['status' => 'completed', 'frames' => $frames, 'character_id' => $characterId, 'error' => null];
}

/**
 * @param string $direction a PixelLab rotation name, such as east or north-east
 */
function pixellab_rotation_png(string $characterId, string $direction): string
{
    $detail = pixellab_call('GET', '/characters/' . rawurlencode($characterId));
    $url = $detail['rotation_urls'][$direction] ?? null;
    if (!is_string($url) || $url === '') {
        throw new RuntimeException('PixelLab character has no ' . $direction . ' image');
    }
    return pixellab_download($url);
}
