<?php
require_once __DIR__ . '/_order_endpoint.php';

$result = pixeltwin_extras($pdo, $order);
send_json_response($result['status'], $result['body']);
