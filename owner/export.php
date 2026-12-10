<?php
/** Export rekap transaksi ke Excel (.xlsx) - khusus Owner. Hanya membaca data. */
declare(strict_types=1);
require_once __DIR__ . '/../includes/laporan.php';

$user = wajib_login(['owner']);
pastikan_xlsx();
batasi_unduhan($user);

[$awal, $akhir] = laporan_rentang((string) ($_GET['awal'] ?? ''), (string) ($_GET['akhir'] ?? ''));
catat_log((int) $user['id_user'], "Export Excel rekap {$awal} s.d. {$akhir}");
Xlsx::unduh("rekap_parkir_{$awal}_{$akhir}", laporan_transaksi_sheets($awal, $akhir));
