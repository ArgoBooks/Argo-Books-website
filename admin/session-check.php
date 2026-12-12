<?php
// Temporary: shows whether an admin session survives between requests on this host.
require __DIR__ . '/admin_session.php';
header('Content-Type: text/plain; charset=utf-8');
$_SESSION['session_check'] = ($_SESSION['session_check'] ?? 0) + 1;
$adminDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'argo_admin_sessions';
echo 'count ', $_SESSION['session_check'], "\n";
echo 'status ', session_status(), "\n";
echo 'open_basedir ', ini_get('open_basedir') === '' ? 'none' : 'set', "\n";
echo 'temp_dir_writable ', is_writable(sys_get_temp_dir()) ? 'yes' : 'no', "\n";
echo 'admin_dir_exists ', is_dir($adminDir) ? 'yes' : 'no', "\n";
echo 'admin_dir_used ', session_save_path() === $adminDir ? 'yes' : 'no', "\n";
echo 'handler ', ini_get('session.save_handler'), "\n";
echo 'temp_dir_hash ', substr(hash('sha256', sys_get_temp_dir()), 0, 8), "\n";
echo 'save_path_hash ', substr(hash('sha256', session_save_path()), 0, 8), "\n";
echo 'last_error ', preg_replace('#/[^\s:)]+#', '<path>', error_get_last()['message'] ?? 'none'), "\n";
