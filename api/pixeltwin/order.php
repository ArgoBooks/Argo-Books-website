<?php
require_once __DIR__ . '/_order_endpoint.php';

set_time_limit(180);

send_json_response(200, ['success' => true] + pixeltwin_order_view(pixeltwin_advance($pdo, $orderId)));
