<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/functions.php';
$user  = wajib_login(['admin']);
$judul = 'Log Aktivitas';

$tanggal = (string) ($_GET['tanggal'] ?? '');
$id_user = (int) ($_GET['id_user'] ?? 0);

$where  = [];
$params = [];
if ($tanggal !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
    $where[]  = 'l.waktu_aktivitas >= ? AND l.waktu_aktivitas < DATE_ADD(?, INTERVAL 1 DAY)';
    $params[] = $tanggal;
    $params[] = $tanggal;
}
if ($id_user > 0) {
    $where[]  = 'l.id_user = ?';
    $params[] = $id_user;
}
$sql_where = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$total = (int) db_ambil_satu("SELECT COUNT(*) n FROM tb_log_aktivitas l {$sql_where}", $params)['n'];
$pg    = paginasi($total, 20);
$data  = db_ambil_semua(
    "SELECT l.waktu_aktivitas, l.aktivitas, u.nama_lengkap, u.role
       FROM tb_log_aktivitas l JOIN tb_user u ON u.id_user = l.id_user
       {$sql_where}
      ORDER BY l.id_log DESC LIMIT ? OFFSET ?",
    array_merge($params, [$pg['limit'], $pg['offset']])
);
$daftar_user = db_ambil_semua('SELECT id_user, nama_lengkap FROM tb_user ORDER BY nama_lengkap LIMIT 200');

require __DIR__ . '/../includes/header.php';
?>
<div class="kartu">
    <form method="get" class="baris-cari">
        <input type="date" name="tanggal" value="<?= e($tanggal) ?>">
        <select name="id_user">
            <option value="0">Semua user</option>
            <?php foreach ($daftar_user as $u): ?>
                <option value="<?= (int) $u['id_user'] ?>" <?= $id_user === (int) $u['id_user'] ? 'selected' : '' ?>><?= e($u['nama_lengkap']) ?></option>
            <?php endforeach; ?>
        </select>
        <button class="tombol">Filter</button>
        <a href="log.php" class="tombol">Reset</a>
    </form>
    <p class="sub"><?= $total ?> aktivitas tercatat.</p>
    <table>
        <thead><tr><th>Waktu</th><th>User</th><th>Role</th><th>Aktivitas</th></tr></thead>
        <tbody>
        <?php foreach ($data as $l): ?>
            <tr>
                <td><?= tgl($l['waktu_aktivitas']) ?></td>
                <td><?= e($l['nama_lengkap']) ?></td>
                <td><span class="lencana lencana-<?= e($l['role']) ?>"><?= e($l['role']) ?></span></td>
                <td><?= e($l['aktivitas']) ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$data): ?><tr><td colspan="4" class="kosong">Tidak ada log.</td></tr><?php endif; ?>
        </tbody>
    </table>
    <?= tampil_paginasi($pg) ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
