<?php
/**
 * Pembuat QR Code murni PHP (tanpa library luar, tanpa internet).
 * Mode byte, koreksi error level M, versi 1-15 (cukup untuk payload QRIS ±250 karakter).
 * Keluaran: SVG inline (aman dipakai di CSP "default-src 'self'", tanpa <img>/skrip).
 */
declare(strict_types=1);

final class QrKode
{
    /** [ecPerBlock, [[jumlahBlok, dataCwPerBlok], ...]] untuk level M */
    private const BLOK_M = [
        1  => [10, [[1, 16]]],
        2  => [16, [[1, 28]]],
        3  => [26, [[1, 44]]],
        4  => [18, [[2, 32]]],
        5  => [24, [[2, 43]]],
        6  => [16, [[4, 27]]],
        7  => [18, [[4, 31]]],
        8  => [22, [[2, 38], [2, 39]]],
        9  => [22, [[3, 36], [2, 37]]],
        10 => [26, [[4, 43], [1, 44]]],
        11 => [30, [[1, 50], [4, 51]]],
        12 => [22, [[6, 36], [2, 37]]],
        13 => [22, [[8, 37], [1, 38]]],
        14 => [24, [[4, 40], [5, 41]]],
        15 => [24, [[5, 41], [5, 42]]],
    ];

    private const ALIGN = [
        1 => [], 2 => [6, 18], 3 => [6, 22], 4 => [6, 26], 5 => [6, 30], 6 => [6, 34],
        7 => [6, 22, 38], 8 => [6, 24, 42], 9 => [6, 26, 46], 10 => [6, 28, 50],
        11 => [6, 30, 54], 12 => [6, 32, 58], 13 => [6, 34, 62], 14 => [6, 26, 46, 66],
        15 => [6, 26, 48, 70],
    ];

    private static array $exp = [];
    private static array $log = [];

    private int $versi;
    private int $ukuran;
    /** @var array<int,array<int,int>> 1 = gelap, 0 = terang */
    private array $m = [];
    /** @var array<int,array<int,bool>> modul fungsi (tidak boleh ditimpa data/mask) */
    private array $fn = [];

    /** @return array<int,array<int,int>> matriks modul */
    public static function matriks(string $data): array
    {
        $q = new self();
        return $q->bangun($data);
    }

    /** Buat SVG dari teks. $skala = piksel per modul. */
    public static function svg(string $data, int $skala = 6, string $judul = 'QR Code'): string
    {
        $mat = self::matriks($data);
        $n   = count($mat);
        $tepi = 4;
        $tot = ($n + 2 * $tepi) * $skala;
        $path = '';
        for ($y = 0; $y < $n; $y++) {
            for ($x = 0; $x < $n; $x++) {
                if ($mat[$y][$x] === 1) {
                    $path .= 'M' . (($x + $tepi) * $skala) . ' ' . (($y + $tepi) * $skala) . 'h' . $skala . 'v' . $skala . 'h-' . $skala . 'z';
                }
            }
        }
        $j = htmlspecialchars($judul, ENT_QUOTES, 'UTF-8');
        return '<svg xmlns="http://www.w3.org/2000/svg" role="img" aria-label="' . $j . '" width="' . $tot . '" height="' . $tot
            . '" viewBox="0 0 ' . $tot . ' ' . $tot . '" shape-rendering="crispEdges">'
            . '<rect width="100%" height="100%" fill="#fff"/><path d="' . $path . '" fill="#000"/></svg>';
    }

    /* ------------------------------------------------------------------ */

    private function bangun(string $data): array
    {
        self::siapkanGf();
        $bytes = array_values(unpack('C*', $data) ?: []);
        $n = count($bytes);
        if ($n === 0) {
            throw new InvalidArgumentException('Data QR kosong.');
        }

        // pilih versi terkecil yang muat
        $versi = 0;
        foreach (self::BLOK_M as $v => [$ecPer, $grup]) {
            $totalData = 0;
            foreach ($grup as [$jb, $dc]) {
                $totalData += $jb * $dc;
            }
            $bitCount = 4 + ($v >= 10 ? 16 : 8) + 8 * $n;
            if ($bitCount <= $totalData * 8) {
                $versi = $v;
                break;
            }
        }
        if ($versi === 0) {
            throw new InvalidArgumentException('Data terlalu panjang untuk QR (maks ±400 byte).');
        }
        $this->versi  = $versi;
        $this->ukuran = 17 + 4 * $versi;

        // ---- data codewords
        [$ecPer, $grup] = self::BLOK_M[$versi];
        $totalData = 0;
        foreach ($grup as [$jb, $dc]) {
            $totalData += $jb * $dc;
        }
        $bits = '0100' . str_pad(decbin($n), $versi >= 10 ? 16 : 8, '0', STR_PAD_LEFT);
        foreach ($bytes as $b) {
            $bits .= str_pad(decbin($b), 8, '0', STR_PAD_LEFT);
        }
        $kap = $totalData * 8;
        $bits .= str_repeat('0', min(4, $kap - strlen($bits)));
        if (strlen($bits) % 8 !== 0) {
            $bits .= str_repeat('0', 8 - strlen($bits) % 8);
        }
        $cw = [];
        for ($i = 0; $i < strlen($bits); $i += 8) {
            $cw[] = bindec(substr($bits, $i, 8));
        }
        for ($pad = 0; count($cw) < $totalData; $pad++) {
            $cw[] = $pad % 2 === 0 ? 0xEC : 0x11;
        }

        // ---- bagi ke blok + hitung EC
        $blokData = [];
        $blokEc   = [];
        $pos = 0;
        foreach ($grup as [$jb, $dc]) {
            for ($i = 0; $i < $jb; $i++) {
                $d = array_slice($cw, $pos, $dc);
                $pos += $dc;
                $blokData[] = $d;
                $blokEc[]   = self::rsEncode($d, $ecPer);
            }
        }
        $final = [];
        $maks = max(array_map('count', $blokData));
        for ($i = 0; $i < $maks; $i++) {
            foreach ($blokData as $d) {
                if (isset($d[$i])) {
                    $final[] = $d[$i];
                }
            }
        }
        for ($i = 0; $i < $ecPer; $i++) {
            foreach ($blokEc as $e) {
                $final[] = $e[$i];
            }
        }
        $bitStr = '';
        foreach ($final as $c) {
            $bitStr .= str_pad(decbin($c), 8, '0', STR_PAD_LEFT);
        }

        // ---- matriks
        $this->siapkanPola();
        $this->letakkanData($bitStr);

        $terbaik = null;
        $skorMin = PHP_INT_MAX;
        for ($mask = 0; $mask < 8; $mask++) {
            $kandidat = $this->terapkanMask($mask);
            $skor = $this->penalti($kandidat);
            if ($skor < $skorMin) {
                $skorMin = $skor;
                $terbaik = $kandidat;
            }
        }
        return $terbaik;
    }

    private static function siapkanGf(): void
    {
        if (self::$exp) {
            return;
        }
        $x = 1;
        for ($i = 0; $i < 255; $i++) {
            self::$exp[$i] = $x;
            self::$log[$x] = $i;
            $x <<= 1;
            if ($x & 0x100) {
                $x ^= 0x11D;
            }
        }
        for ($i = 255; $i < 512; $i++) {
            self::$exp[$i] = self::$exp[$i - 255];
        }
    }

    private static function gfMul(int $a, int $b): int
    {
        if ($a === 0 || $b === 0) {
            return 0;
        }
        return self::$exp[self::$log[$a] + self::$log[$b]];
    }

    /** @return int[] kodeword koreksi */
    private static function rsEncode(array $data, int $ecLen): array
    {
        $gen = [1];
        for ($i = 0; $i < $ecLen; $i++) {
            $baru = array_fill(0, count($gen) + 1, 0);
            foreach ($gen as $j => $g) {
                $baru[$j]     ^= $g;
                $baru[$j + 1] ^= self::gfMul($g, self::$exp[$i]);
            }
            $gen = $baru;
        }
        $sisa = array_merge($data, array_fill(0, $ecLen, 0));
        $nd = count($data);
        for ($i = 0; $i < $nd; $i++) {
            $f = $sisa[$i];
            if ($f !== 0) {
                foreach ($gen as $j => $g) {
                    $sisa[$i + $j] ^= self::gfMul($g, $f);
                }
            }
        }
        return array_slice($sisa, $nd);
    }

    private function set(int $x, int $y, int $v, bool $fungsi = true): void
    {
        if ($x < 0 || $y < 0 || $x >= $this->ukuran || $y >= $this->ukuran) {
            return;
        }
        $this->m[$y][$x] = $v;
        if ($fungsi) {
            $this->fn[$y][$x] = true;
        }
    }

    private function siapkanPola(): void
    {
        $n = $this->ukuran;
        $this->m  = array_fill(0, $n, array_fill(0, $n, 0));
        $this->fn = array_fill(0, $n, array_fill(0, $n, false));

        // finder + separator
        foreach ([[0, 0], [$n - 7, 0], [0, $n - 7]] as [$ox, $oy]) {
            for ($dy = -1; $dy <= 7; $dy++) {
                for ($dx = -1; $dx <= 7; $dx++) {
                    $x = $ox + $dx;
                    $y = $oy + $dy;
                    $dalam = $dx >= 0 && $dx <= 6 && $dy >= 0 && $dy <= 6;
                    $gelap = $dalam && ($dx === 0 || $dx === 6 || $dy === 0 || $dy === 6
                        || ($dx >= 2 && $dx <= 4 && $dy >= 2 && $dy <= 4));
                    $this->set($x, $y, $gelap ? 1 : 0);
                }
            }
        }
        // timing
        for ($i = 8; $i < $n - 8; $i++) {
            $this->set($i, 6, $i % 2 === 0 ? 1 : 0);
            $this->set(6, $i, $i % 2 === 0 ? 1 : 0);
        }
        // alignment
        $pos = self::ALIGN[$this->versi];
        $jml = count($pos);
        foreach ($pos as $a => $cy) {
            foreach ($pos as $b => $cx) {
                if (($a === 0 && $b === 0) || ($a === 0 && $b === $jml - 1) || ($a === $jml - 1 && $b === 0)) {
                    continue;
                }
                for ($dy = -2; $dy <= 2; $dy++) {
                    for ($dx = -2; $dx <= 2; $dx++) {
                        $gelap = max(abs($dx), abs($dy)) !== 1;
                        $this->set($cx + $dx, $cy + $dy, $gelap ? 1 : 0);
                    }
                }
            }
        }
        // dark module
        $this->set(8, 4 * $this->versi + 9, 1);
        // cadangkan area format (diisi kemudian)
        for ($i = 0; $i < 9; $i++) {
            if ($i === 6) {
                continue; // baris/kolom 6 adalah garis timing, bukan bagian format
            }
            $this->set($i, 8, 0);
            $this->set(8, $i, 0);
        }
        for ($i = 0; $i < 8; $i++) {
            $this->set($n - 1 - $i, 8, 0);
            $this->set(8, $n - 1 - $i, 0);
        }
        $this->set(8, 4 * $this->versi + 9, 1);
        // informasi versi
        if ($this->versi >= 7) {
            $bits = $this->bchVersi($this->versi);
            for ($i = 0; $i < 18; $i++) {
                $b = ($bits >> $i) & 1;
                $a = intdiv($i, 3);
                $c = $i % 3 + $n - 11;
                $this->set($a, $c, $b);
                $this->set($c, $a, $b);
            }
        }
    }

    private function bchVersi(int $v): int
    {
        $r = $v;
        for ($i = 0; $i < 12; $i++) {
            $r = ($r << 1) ^ ((($r >> 11) & 1) * 0x1F25);
        }
        return ($v << 12) | $r;
    }

    private function bchFormat(int $data): int
    {
        $r = $data;
        for ($i = 0; $i < 10; $i++) {
            $r = ($r << 1) ^ ((($r >> 9) & 1) * 0x537);
        }
        return ((($data << 10) | $r) ^ 0x5412);
    }

    private function letakkanData(string $bits): void
    {
        $n = $this->ukuran;
        $i = 0;
        $total = strlen($bits);
        $naik = true;
        for ($kol = $n - 1; $kol > 0; $kol -= 2) {
            if ($kol === 6) {
                $kol--;
            }
            for ($k = 0; $k < $n; $k++) {
                $y = $naik ? $n - 1 - $k : $k;
                for ($c = 0; $c < 2; $c++) {
                    $x = $kol - $c;
                    if (!$this->fn[$y][$x]) {
                        $this->m[$y][$x] = ($i < $total && $bits[$i] === '1') ? 1 : 0;
                        $i++;
                    }
                }
            }
            $naik = !$naik;
        }
    }

    /** @return array<int,array<int,int>> */
    private function terapkanMask(int $mask): array
    {
        $n = $this->ukuran;
        $h = $this->m;
        for ($y = 0; $y < $n; $y++) {
            for ($x = 0; $x < $n; $x++) {
                if ($this->fn[$y][$x]) {
                    continue;
                }
                $inv = match ($mask) {
                    0 => ($y + $x) % 2 === 0,
                    1 => $y % 2 === 0,
                    2 => $x % 3 === 0,
                    3 => ($y + $x) % 3 === 0,
                    4 => (intdiv($y, 2) + intdiv($x, 3)) % 2 === 0,
                    5 => (($y * $x) % 2) + (($y * $x) % 3) === 0,
                    6 => ((($y * $x) % 2) + (($y * $x) % 3)) % 2 === 0,
                    default => ((($y + $x) % 2) + (($y * $x) % 3)) % 2 === 0,
                };
                if ($inv) {
                    $h[$y][$x] ^= 1;
                }
            }
        }
        // format info (level M = 00)
        $f = $this->bchFormat((0b00 << 3) | $mask);
        for ($i = 0; $i < 15; $i++) {
            $b = ($f >> $i) & 1;
            // salinan 1 (sekitar finder kiri-atas)
            if ($i < 6) {
                $h[$i][8] = $b;
            } elseif ($i < 8) {
                $h[$i + 1][8] = $b;
            } elseif ($i === 8) {
                $h[8][7] = $b;
            } else {
                $h[8][14 - $i] = $b;
            }
            // salinan 2
            if ($i < 8) {
                $h[8][$n - 1 - $i] = $b;
            } else {
                $h[$n - 15 + $i][8] = $b;
            }
        }
        $h[$n - 8][8] = 1; // dark module
        return $h;
    }

    private function penalti(array $h): int
    {
        $n = $this->ukuran;
        $skor = 0;
        // N1: baris/kolom 5+ modul sama
        for ($t = 0; $t < 2; $t++) {
            for ($a = 0; $a < $n; $a++) {
                $run = 1;
                for ($b = 1; $b < $n; $b++) {
                    $cur  = $t === 0 ? $h[$a][$b]     : $h[$b][$a];
                    $prev = $t === 0 ? $h[$a][$b - 1] : $h[$b - 1][$a];
                    if ($cur === $prev) {
                        $run++;
                        if ($run === 5) {
                            $skor += 3;
                        } elseif ($run > 5) {
                            $skor++;
                        }
                    } else {
                        $run = 1;
                    }
                }
            }
        }
        // N2: blok 2x2
        for ($y = 0; $y < $n - 1; $y++) {
            for ($x = 0; $x < $n - 1; $x++) {
                $c = $h[$y][$x];
                if ($c === $h[$y][$x + 1] && $c === $h[$y + 1][$x] && $c === $h[$y + 1][$x + 1]) {
                    $skor += 3;
                }
            }
        }
        // N3: pola 1:1:3:1:1
        $p1 = [1, 0, 1, 1, 1, 0, 1, 0, 0, 0, 0];
        $p2 = [0, 0, 0, 0, 1, 0, 1, 1, 1, 0, 1];
        for ($t = 0; $t < 2; $t++) {
            for ($a = 0; $a < $n; $a++) {
                for ($b = 0; $b <= $n - 11; $b++) {
                    $ok1 = $ok2 = true;
                    for ($k = 0; $k < 11; $k++) {
                        $v = $t === 0 ? $h[$a][$b + $k] : $h[$b + $k][$a];
                        if ($v !== $p1[$k]) {
                            $ok1 = false;
                        }
                        if ($v !== $p2[$k]) {
                            $ok2 = false;
                        }
                    }
                    if ($ok1) {
                        $skor += 40;
                    }
                    if ($ok2) {
                        $skor += 40;
                    }
                }
            }
        }
        // N4: keseimbangan gelap
        $gelap = 0;
        foreach ($h as $baris) {
            $gelap += array_sum($baris);
        }
        $persen = $gelap * 100 / ($n * $n);
        $skor += (int) (abs(intdiv((int) floor($persen), 5) * 5 - 50) / 5) * 10;
        return $skor;
    }
}
