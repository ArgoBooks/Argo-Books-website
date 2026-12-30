<?php
// The Swedish home page is the English one's template filled with the strings in shared/lang/sv.php.
require_once __DIR__ . '/../resources/includes/i18n.php';
set_site_lang('sv');
require __DIR__ . '/../index.php';
