<?php
/**
 * Perhitungan Analytical Hierarchy Process (AHP).
 * Fungsi di file ini murni (tanpa database) agar bisa diuji terhadap perhitungan manual.
 */

// Random Index (Saaty, 1980) untuk n = 1..10
const AHP_RI = [1 => 0.0, 2 => 0.0, 3 => 0.58, 4 => 0.90, 5 => 1.12, 6 => 1.24, 7 => 1.32, 8 => 1.41, 9 => 1.45, 10 => 1.49];
const AHP_MAX_KRITERIA = 10;
const AHP_CR_MAKS = 0.10;

/** Pilihan skala Saaty 1-9 untuk form perbandingan berpasangan. */
function ahp_skala_saaty(): array
{
    return [
        1 => 'Sama penting',
        2 => 'Antara sama dan sedikit lebih penting',
        3 => 'Sedikit lebih penting',
        4 => 'Antara sedikit dan lebih penting',
        5 => 'Lebih penting',
        6 => 'Antara lebih dan sangat lebih penting',
        7 => 'Sangat lebih penting',
        8 => 'Antara sangat dan mutlak lebih penting',
        9 => 'Mutlak lebih penting',
    ];
}

/**
 * Mengubah nilai tersimpan (1..9 atau -2..-9) menjadi elemen matriks a_ij.
 * Positif: A lebih penting (a_ij = nilai). Negatif: B lebih penting (a_ij = 1/|nilai|).
 */
function ahp_nilai_ke_rasio(int $nilai): float
{
    return $nilai >= 1 ? (float) $nilai : 1.0 / abs($nilai);
}

/** Format a_ij sebagai pecahan agar mudah dibandingkan dengan perhitungan manual (mis. "1/3"). */
function ahp_format_rasio(float $r): string
{
    if ($r >= 1) {
        return rtrim(rtrim(number_format($r, 4, ',', ''), '0'), ',');
    }
    $kebalikan = 1 / $r;
    if (abs($kebalikan - round($kebalikan)) < 1e-9) {
        return '1/' . (int) round($kebalikan);
    }
    return number_format($r, 4, ',', '');
}

/**
 * Menyusun matriks perbandingan n x n.
 * @param int[] $ids          id kriteria, berurutan
 * @param array $perbandingan [idA][idB] => nilai tersimpan (untuk A sebelum B dalam urutan)
 * @return array{matriks: float[][], lengkap: bool}
 */
function ahp_susun_matriks(array $ids, array $perbandingan): array
{
    $n = count($ids);
    $m = array_fill(0, $n, array_fill(0, $n, 1.0));
    $lengkap = true;
    for ($i = 0; $i < $n; $i++) {
        for ($j = $i + 1; $j < $n; $j++) {
            $nilai = $perbandingan[$ids[$i]][$ids[$j]] ?? null;
            $kebalikan = $perbandingan[$ids[$j]][$ids[$i]] ?? null;
            if ($nilai !== null) {
                $m[$i][$j] = ahp_nilai_ke_rasio((int) $nilai);
            } elseif ($kebalikan !== null) {
                // tersimpan dengan urutan terbalik (mis. setelah urutan kriteria diubah)
                $m[$i][$j] = 1.0 / ahp_nilai_ke_rasio((int) $kebalikan);
            } else {
                $lengkap = false;
                $m[$i][$j] = 1.0;
            }
            $m[$j][$i] = 1.0 / $m[$i][$j];
        }
    }
    return ['matriks' => $m, 'lengkap' => $lengkap];
}

/**
 * Langkah lengkap AHP: jumlah kolom, normalisasi, bobot (eigen vector),
 * A x w, lambda maks, CI, RI, dan CR.
 */
function ahp_hitung(array $matriks): array
{
    $n = count($matriks);
    if ($n === 0) {
        throw new InvalidArgumentException('Matriks kosong.');
    }
    if ($n > AHP_MAX_KRITERIA) {
        throw new InvalidArgumentException('Nilai RI hanya tersedia sampai ' . AHP_MAX_KRITERIA . ' kriteria.');
    }

    $jumlahKolom = array_fill(0, $n, 0.0);
    for ($j = 0; $j < $n; $j++) {
        for ($i = 0; $i < $n; $i++) {
            $jumlahKolom[$j] += $matriks[$i][$j];
        }
    }

    $normal = [];
    $bobot = [];
    for ($i = 0; $i < $n; $i++) {
        for ($j = 0; $j < $n; $j++) {
            $normal[$i][$j] = $matriks[$i][$j] / $jumlahKolom[$j];
        }
        $bobot[$i] = array_sum($normal[$i]) / $n;
    }

    // Uji konsistensi: (A x w)_i dihitung dari SEMUA kolom j = 1..n
    $aw = [];
    $rasio = [];
    for ($i = 0; $i < $n; $i++) {
        $aw[$i] = 0.0;
        for ($j = 0; $j < $n; $j++) {
            $aw[$i] += $matriks[$i][$j] * $bobot[$j];
        }
        $rasio[$i] = $aw[$i] / $bobot[$i];
    }

    $lambdaMax = array_sum($rasio) / $n;
    $ci = $n > 1 ? ($lambdaMax - $n) / ($n - 1) : 0.0;
    $ri = AHP_RI[$n];
    $cr = $ri > 0 ? $ci / $ri : 0.0;

    return [
        'n'            => $n,
        'matriks'      => $matriks,
        'jumlah_kolom' => $jumlahKolom,
        'normal'       => $normal,
        'bobot'        => $bobot,
        'aw'           => $aw,
        'rasio'        => $rasio,
        'lambda_max'   => $lambdaMax,
        'ci'           => $ci,
        'ri'           => $ri,
        'cr'           => $cr,
        'konsisten'    => $cr <= AHP_CR_MAKS,
    ];
}

/** Skor prioritas alternatif = jumlah (bobot kriteria x nilai skala). */
function ahp_skor(array $bobot, array $nilai): float
{
    $skor = 0.0;
    foreach ($bobot as $k => $w) {
        $skor += $w * $nilai[$k];
    }
    return $skor;
}

/**
 * Memberi peringkat 1..n berdasarkan skor tertinggi.
 * Skor sama diurutkan menurut kunci (id bug) agar hasil stabil.
 * @param array $skor [id => skor]
 * @return array [id => peringkat]
 */
function ahp_peringkat(array $skor): array
{
    $ids = array_keys($skor);
    usort($ids, function ($a, $b) use ($skor) {
        $sa = round($skor[$a], 10);
        $sb = round($skor[$b], 10);
        return $sa === $sb ? $a <=> $b : $sb <=> $sa;
    });
    $hasil = [];
    foreach ($ids as $i => $id) {
        $hasil[$id] = $i + 1;
    }
    return $hasil;
}

/** Korelasi Pearson, dipakai pada validasi hasil AHP terhadap prioritas asal. */
function pearson(array $x, array $y): ?float
{
    $n = count($x);
    if ($n < 2) {
        return null;
    }
    $mx = array_sum($x) / $n;
    $my = array_sum($y) / $n;
    $sxy = $sxx = $syy = 0.0;
    for ($i = 0; $i < $n; $i++) {
        $dx = $x[$i] - $mx;
        $dy = $y[$i] - $my;
        $sxy += $dx * $dy;
        $sxx += $dx * $dx;
        $syy += $dy * $dy;
    }
    if ($sxx == 0.0 || $syy == 0.0) {
        return null;
    }
    return $sxy / sqrt($sxx * $syy);
}
