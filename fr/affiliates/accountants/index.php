<?php
// The French accountants page is the English one's template filled with the strings in shared/lang/.
require_once __DIR__ . '/../../../resources/includes/i18n.php';
set_site_lang('fr');
require __DIR__ . '/../../../affiliates/accountants/index.php';
