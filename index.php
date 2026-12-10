<?php
/**
 * Halaman Login (semua role).
 * Input  : username, password
 * Proses : proses_login()
 * Output : session user + redirect ke dashboard, atau pesan error
 */
declare(strict_types=1);
require_once __DIR__ . '/includes/functions.php';

if (user_login()) {
    arahkan(BASE_URL . 'dashboard.php');
}

$error    = null;
$username = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    cek_csrf();
    $username = trim((string) ($_POST['username'] ?? ''));
    $error    = proses_login(
        $username,
        (string) ($_POST['password'] ?? ''),
        (string) ($_POST['g-recaptcha-response'] ?? '')
    );
    if ($error === null) {
        arahkan(BASE_URL . 'dashboard.php');
    }
}
// reCAPTCHA adaptif: tiap pembukaan/refresh halaman login (GET) dihitung sebagai 1 "refresh".
// Captcha baru tampil bila IP ini sudah 10x salah login / 10x refresh, atau masa lolos 24 jam sudah habis.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    captcha_catat('refresh');
}
$tampil_captcha = captcha_wajib();
$flash = ambil_flash();
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Login | <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="<?= e(BASE_URL) ?>assets/style.css">
    <?php if ($tampil_captcha): ?><script src="https://www.google.com/recaptcha/api.js" async defer></script><?php endif; ?>
</head>
<body class="halaman-login">
<form method="post" class="kartu-login" autocomplete="off">
    <div class="logo besar">P<span>arkir</span></div>
    <p class="sub">Masuk sebagai Admin, Petugas, atau Owner</p>
    <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
    <?php if ($flash): ?><div class="alert alert-<?= e($flash['jenis']) ?>"><?= e($flash['pesan']) ?></div><?php endif; ?>
    <?= csrf_input() ?>
    <label>Username
        <input type="text" name="username" value="<?= e($username) ?>" required autofocus maxlength="50" autocomplete="username">
    </label>
    <label>Password
        <input type="password" name="password" required maxlength="128" autocomplete="current-password">
    </label>
    <?php if ($tampil_captcha): ?>
        <?php if (!$error): ?><div class="alert alert-warning">Demi keamanan, selesaikan verifikasi di bawah ini sebelum login.</div><?php endif; ?>
        <div class="g-recaptcha" data-sitekey="<?= e(RECAPTCHA_SITE_KEY) ?>" style="margin-bottom:12px"></div>
    <?php endif; ?>
    <button type="submit" class="tombol tombol-utama penuh">Login</button>
</form>
</body>
</html>
