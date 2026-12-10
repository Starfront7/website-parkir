
<?php
(function (array $user, string $judul): void {
$menu_per_role = [
    'admin' => [
        'dashboard.php'       => 'Dashboard',
        'admin/user.php'      => 'Data User',
        'admin/tarif.php'     => 'Tarif Parkir',
        'admin/area.php'      => 'Area Parkir',
        'petugas/peta.php'    => 'Peta Parkir',
        'petugas/cctv.php'    => 'CCTV Online',
        'admin/cctv_atur.php' => 'Pengaturan CCTV',
        'admin/kendaraan.php' => 'Kendaraan',
        'admin/log.php'       => 'Log Aktivitas',
    ],

    'petugas' => [
        'dashboard.php'         => 'Dashboard',
        'petugas/peta.php'      => 'Peta Parkir',
        'petugas/cctv.php'      => 'CCTV Online',
        'petugas/transaksi.php' => 'Transaksi Parkir',
        'petugas/riwayat.php'   => 'Riwayat & Cetak Struk',
    ],

    'owner' => [
        'dashboard.php'   => 'Dashboard',
        'owner/pendapatan.php' => 'Pendapatan Harian',
        'owner/rekap.php' => 'Rekap Transaksi',
    ],
];

$role = $user['role'] ?? '';
$nama = $user['nama_lengkap'] ?? 'Pengguna';
$menu = $menu_per_role[$role] ?? [];

$skrip_ini = str_replace(
    '\\',
    '/',
    $_SERVER['SCRIPT_NAME'] ?? ''
);

$flash = ambil_flash();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($judul) ?> | <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="<?= e(BASE_URL) ?>assets/style.css">
</head>
<body>

<div class="tata-letak">
    <aside class="sidebar">

        <div class="logo">P<span>arkir</span></div>

        <div class="profil">
            <strong><?= e($nama) ?></strong>
            <small class="lencana lencana-<?= e($role) ?>">
                <?= e(ucfirst($role)) ?>
            </small>
        </div>

        <nav>
            <?php foreach ($menu as $link => $label): ?>
                <?php
                $menu_aktif = str_ends_with(
                    $skrip_ini,
                    '/' . $link
                );
                ?>
                <a
                    href="<?= e(BASE_URL . $link) ?>"
                    class="<?= $menu_aktif ? 'aktif' : '' ?>"
                >
                    <?= e($label) ?>
                </a>
            <?php endforeach; ?>

            <a href="<?= e(BASE_URL) ?>logout.php" class="keluar">
                Logout
            </a>
        </nav>

    </aside>

    <main class="konten">
        <h1><?= e($judul) ?></h1>

        <?php if (!empty($flash)): ?>
            <div class="alert alert-<?= e($flash['jenis'] ?? 'success') ?>">
                <?= e($flash['pesan'] ?? '') ?>
            </div>
        <?php endif; ?>
<?php })($user ?? [], (string) ($judul ?? 'Halaman'));
