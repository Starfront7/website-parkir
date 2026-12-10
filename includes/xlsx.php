<?php
/**
 * Penulis file Excel (.xlsx) minimal, murni PHP (butuh ekstensi zip yang sudah aktif di XAMPP).
 * - Semua teks disimpan sebagai string literal (inlineStr) -> TIDAK pernah dieksekusi sebagai rumus
 *   (kebal terhadap "formula/CSV injection" seperti =HYPERLINK(...), +cmd|...).
 * - Karakter kontrol dibuang, XML di-escape, nama sheet/file disanitasi, jumlah baris dibatasi.
 *
 * Bentuk $sheets:
 *   [ ['nama' => 'Rekap', 'info' => [['Periode', '01-11-2026 s.d. ...']],
 *      'kolom' => [['h' => 'Tanggal', 'w' => 14, 't' => 's'], ['h' => 'Total', 'w' => 16, 't' => 'rp']],
 *      'baris' => [['2026-11-01', 150000], ...]] ]
 * Tipe kolom 't': s = teks, n = angka, rp = angka format ribuan.
 */
declare(strict_types=1);

final class Xlsx
{
    public const MAKS_BARIS = 50000;

    public static function tersedia(): bool
    {
        return class_exists('ZipArchive');
    }

    private static function bersih(string $s): string
    {
        $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x{FFFE}\x{FFFF}]/u', '', $s) ?? '';
        if (!mb_check_encoding($s, 'UTF-8')) {
            $s = mb_convert_encoding($s, 'UTF-8', 'UTF-8');
        }
        return mb_substr($s, 0, 32000);
    }

    private static function esc(string $s): string
    {
        return htmlspecialchars(self::bersih($s), ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private static function kol(int $i): string
    {
        $s = '';
        for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
            $s = chr(65 + ($i - 1) % 26) . $s;
        }
        return $s;
    }

    private static function namaSheet(string $n, int $urut): string
    {
        $n = preg_replace('/[\[\]\:\*\?\/\\\\]/', ' ', self::bersih($n)) ?? '';
        $n = trim(mb_substr($n, 0, 31));
        return $n === '' ? 'Sheet' . $urut : $n;
    }

    private static function sel(string $ref, mixed $nilai, string $tipe, int $gaya = 0): string
    {
        $g = $gaya > 0 ? ' s="' . $gaya . '"' : '';
        if ($nilai === null || $nilai === '') {
            return '';
        }
        if (($tipe === 'n' || $tipe === 'rp') && is_numeric($nilai)) {
            $angka = (float) $nilai;
            if (is_finite($angka)) {
                $g = $tipe === 'rp' ? ' s="2"' : $g;
                return '<c r="' . $ref . '"' . $g . '><v>' . (floor($angka) == $angka && abs($angka) < 1e15 ? (string) (int) $angka : (string) $angka) . '</v></c>';
            }
        }
        return '<c r="' . $ref . '" t="inlineStr"' . $g . '><is><t xml:space="preserve">' . self::esc((string) $nilai) . '</t></is></c>';
    }

    /** Bangun isi file xlsx sebagai string biner. */
    public static function bangun(array $sheets): string
    {
        if (!self::tersedia()) {
            throw new RuntimeException('Ekstensi zip PHP belum aktif.');
        }
        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
        if ($tmp === false) {
            throw new RuntimeException('Gagal membuat berkas sementara.');
        }
        $zip = new ZipArchive();
        if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
            @unlink($tmp);
            throw new RuntimeException('Gagal membuat berkas Excel.');
        }

        $ct  = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
             . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
             . '<Default Extension="xml" ContentType="application/xml"/>'
             . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
             . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
        $wb  = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>';
        $rel = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';

        $dipakai = [];
        foreach (array_values($sheets) as $i => $sh) {
            $no   = $i + 1;
            $nama = self::namaSheet((string) ($sh['nama'] ?? ''), $no);
            $dasar = $nama;
            for ($k = 2; isset($dipakai[mb_strtolower($nama)]); $k++) {
                $nama = mb_substr($dasar, 0, 28) . ' ' . $k;
            }
            $dipakai[mb_strtolower($nama)] = true;

            $kolom = $sh['kolom'] ?? [];
            $baris = array_slice($sh['baris'] ?? [], 0, self::MAKS_BARIS);
            $info  = $sh['info'] ?? [];

            $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
            $hdrRow = count($info) + ($info ? 2 : 1);
            $xml .= '<sheetViews><sheetView workbookViewId="0"><pane ySplit="' . ($hdrRow) . '" topLeftCell="A' . ($hdrRow + 1) . '" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>';
            $xml .= '<cols>';
            foreach ($kolom as $c => $k) {
                $w = max(6, min(60, (int) ($k['w'] ?? 14)));
                $xml .= '<col min="' . ($c + 1) . '" max="' . ($c + 1) . '" width="' . $w . '" customWidth="1"/>';
            }
            $xml .= '</cols><sheetData>';

            $r = 1;
            foreach ($info as $pair) {
                $xml .= '<row r="' . $r . '">' . self::sel('A' . $r, $pair[0] ?? '', 's', 3) . self::sel('B' . $r, $pair[1] ?? '', 's') . '</row>';
                $r++;
            }
            if ($info) {
                $r++; // baris kosong pemisah
            }
            $xml .= '<row r="' . $r . '">';
            foreach ($kolom as $c => $k) {
                $xml .= self::sel(self::kol($c) . $r, (string) ($k['h'] ?? ''), 's', 1);
            }
            $xml .= '</row>';
            $awal = $r;
            foreach ($baris as $row) {
                $r++;
                $xml .= '<row r="' . $r . '">';
                foreach ($kolom as $c => $k) {
                    $xml .= self::sel(self::kol($c) . $r, $row[$c] ?? null, (string) ($k['t'] ?? 's'));
                }
                $xml .= '</row>';
            }
            $xml .= '</sheetData>';
            if ($kolom) {
                $xml .= '<autoFilter ref="A' . $awal . ':' . self::kol(count($kolom) - 1) . max($awal, $r) . '"/>';
            }
            $xml .= '</worksheet>';

            $zip->addFromString('xl/worksheets/sheet' . $no . '.xml', $xml);
            $ct  .= '<Override PartName="/xl/worksheets/sheet' . $no . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            $wb  .= '<sheet name="' . self::esc($nama) . '" sheetId="' . $no . '" r:id="rId' . $no . '"/>';
            $rel .= '<Relationship Id="rId' . $no . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $no . '.xml"/>';
        }
        $n = count($sheets);
        $rel .= '<Relationship Id="rId' . ($n + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>';
        $wb  .= '</sheets></workbook>';
        $ct  .= '</Types>';

        $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFDCE6F1"/><bgColor indexed="64"/></patternFill></fill></fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="4"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
            . '<xf numFmtId="3" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/></cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';

        $zip->addFromString('[Content_Types].xml', $ct);
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', $wb);
        $zip->addFromString('xl/_rels/workbook.xml.rels', $rel);
        $zip->addFromString('xl/styles.xml', $styles);
        $zip->close();

        $isi = (string) file_get_contents($tmp);
        @unlink($tmp);
        return $isi;
    }

    /** Kirim sebagai unduhan lalu hentikan skrip. */
    public static function unduh(string $namaFile, array $sheets): never
    {
        $aman = preg_replace('/[^A-Za-z0-9_-]/', '_', $namaFile) ?: 'laporan';
        $isi  = self::bangun($sheets);
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $aman . '.xlsx"');
        header('Content-Length: ' . strlen($isi));
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('X-Content-Type-Options: nosniff');
        echo $isi;
        exit;
    }
}
