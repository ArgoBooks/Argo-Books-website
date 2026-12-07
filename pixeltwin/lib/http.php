<?php

/**
 * Install (or with null remove) a stand-in for every outgoing call, so tests never touch the network.
 */
function pixeltwin_http_fake(?callable $fn = null): void
{
    $GLOBALS['pixeltwin_http_fake'] = $fn;
}

/**
 * @return array{status:int, body:string} status 0 when the request could not be made at all
 */
function pixeltwin_http(string $method, string $url, array $headers = [], ?string $body = null, int $timeout = 60): array
{
    $fake = $GLOBALS['pixeltwin_http_fake'] ?? null;
    if ($fake !== null) {
        return $fake($method, $url, $headers, $body);
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_USERAGENT => 'SlowSundayGames-PixelTwin/1.0',
        CURLOPT_HTTPHEADER => $headers,
        // Image URLs come from PixelLab's answers, so a file:// or other scheme must never reach a local file or service.
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
    ]);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    }
    $response = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);

    return ['status' => $status, 'body' => $response === false ? '' : (string) $response];
}
