<?php
// The Japanese home page is the English one's template filled with the strings in shared/lang/ja.php.
require_once __DIR__ . '/../resources/includes/i18n.php';
set_site_lang('ja');
require __DIR__ . '/../index.php';
