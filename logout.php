<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/functions.php';

$user = user_login();
if ($user) {
    catat_log((int) $user['id_user'], 'Logout dari sistem');
}
$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $c = session_get_cookie_params();
    setcookie(session_name(), '', ['expires' => time() - 42000, 'path' => $c['path'], 'domain' => $c['domain'],
        'secure' => $c['secure'], 'httponly' => true, 'samesite' => 'Lax']);
}
session_destroy();
session_start();
session_regenerate_id(true);
set_flash('success', 'Anda berhasil logout.');
arahkan(BASE_URL . 'index.php');