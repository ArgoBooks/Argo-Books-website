<?php
require_once __DIR__ . '/../db_connect.php';
require_once __DIR__ . '/lib/config.php';
header('Content-Security-Policy: ' . shopify_frame_csp(isset($_GET['shop']) && is_string($_GET['shop']) ? strtolower($_GET['shop']) : null));

// The shell holds no shop data; app.js signs every call for data with a Shopify session token.
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header('Referrer-Policy: strict-origin-when-cross-origin');

$apiKey = htmlspecialchars(shopify_config()['api_key'], ENT_QUOTES, 'UTF-8');
$base = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/shopify/index.php'))), '/');
$assetVersion = (string) max(@filemtime(__DIR__ . '/app.js') ?: 0, @filemtime(__DIR__ . '/app.css') ?: 0);
$link = static fn (string $page): string => htmlspecialchars($base . '/' . ($page === '' ? '' : '?page=' . $page), ENT_QUOTES, 'UTF-8');
?><!DOCTYPE html>
<html lang="en">
<head>
<meta name="shopify-api-key" content="<?= $apiKey ?>" />
<script src="https://cdn.shopify.com/shopifycloud/app-bridge.js"></script>
<script src="https://cdn.shopify.com/shopifycloud/polaris-1.js"></script>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Argo Books</title>
<link rel="stylesheet" href="app.css?v=<?= $assetVersion ?>">
<script src="app.js?v=<?= $assetVersion ?>" defer></script>
</head>
<body>
<s-app-nav>
    <s-link href="<?= $link('') ?>" rel="home">Overview</s-link>
    <s-link href="<?= $link('plan') ?>">Plan</s-link>
    <s-link href="<?= $link('settings') ?>">Settings</s-link>
</s-app-nav>
<main id="app" data-base="<?= htmlspecialchars($base, ENT_QUOTES, 'UTF-8') ?>"></main>
</body>
</html>
