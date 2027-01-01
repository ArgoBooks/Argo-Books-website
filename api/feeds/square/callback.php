<?php
// Where Square sends the business owner's browser back after they allow or decline Argo Books.

require_once __DIR__ . '/../../portal/portal-helper.php';
require_once __DIR__ . '/../lib/callback.php';

feeds_callback_page('square');
