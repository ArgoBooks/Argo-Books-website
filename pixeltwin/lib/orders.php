<?php
require_once __DIR__ . '/config.php';

function pixeltwin_order_for(PDO $pdo, int $id, string $steamId): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM pixeltwin_orders WHERE id = ? AND steam_id = ? AND environment = ?');
    $stmt->execute([$id, $steamId, current_environment()]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

function pixeltwin_order_public(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'status' => $row['status'],
        'species' => $row['species'],
        'shortName' => $row['short_name'],
        'description' => $row['description'],
        'triesLeft' => (int) $row['tries_left'],
        'error' => $row['error_code'] ?? null,
    ];
}