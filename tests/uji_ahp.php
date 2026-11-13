<?php
/**
 * Uji perhitungan AHP terhadap perhitungan manual (tanpa database).
 * Jalankan: php tests/uji_ahp.php
 */

require __DIR__ . '/../includes/ahp.php';

$gagal = 0;
function cek(string $nama, float $hasil, float $harapan, float $toleransi = 1e-4): void
{
    global $gagal;
    $ok = abs($hasil - $harapan) <= $toleransi;
    if (!$ok) {
        $gagal++;
    }
    printf("[%s] %-32s sistem = %.6f  manual = %.6f\n", $ok ? 'OK  ' : 'GAGAL', $nama, $hasil, $harapan);
}

// Matriks contoh pada data_bug_olahan_ahp.xlsx: C1 Severity, C2 Impact, C3 Frequency, C4 Effort to Fix
$ids = [1, 2, 3, 4];
$perbandingan = [
    1 => [2 => 2, 3 => 3, 4 => 4],
    2 => [3 => 2, 4 => 3],
    3 => [4 => 2],
];
$susun = ahp_susun_matriks($ids, $perbandingan);
$ahp = ahp_hitung($susun['matriks']);

echo "== Bobot kriteria ==\n";
cek('Jumlah kolom C1', $ahp['jumlah_kolom'][0], 25 / 12);
cek('Jumlah kolom C4', $ahp['jumlah_kolom'][3], 10);
cek('Bobot Severity', $ahp['bobot'][0], 0.465819);
cek('Bobot Impact', $ahp['bobot'][1], 0.277140);
cek('Bobot Frequency', $ahp['bobot'][2], 0.161070);
cek('Bobot Effort to Fix', $ahp['bobot'][3], 0.095970);
cek('Jumlah bobot', array_sum($ahp['bobot']), 1.0);

echo "\n== Uji konsistensi ==\n";
// (A x w) memakai keempat kolom; contoh baris Severity:
// 1(0,4658) + 2(0,2771) + 3(0,1611) + 4(0,0960) = 1,8872
cek('(A x w) Severity', $ahp['aw'][0], 1.887191);
cek('lambda maks', $ahp['lambda_max'], 4.031040);
cek('CI', $ahp['ci'], 0.010347);
cek('CR', $ahp['cr'], 0.011496);
cek('Konsisten (1 = ya)', $ahp['konsisten'] ? 1 : 0, 1);

echo "\n== Skor alternatif (bug) ==\n";
$w = array_combine($ids, $ahp['bobot']);
cek('B001 (5,5,5,4)', ahp_skor($w, [1 => 5, 2 => 5, 3 => 5, 4 => 4]), 4.9040);
cek('B005 (5,5,3,2)', ahp_skor($w, [1 => 5, 2 => 5, 3 => 3, 4 => 2]), 4.3899);
cek('B018 (2,1,1,4)', ahp_skor($w, [1 => 2, 2 => 1, 3 => 1, 4 => 4]), 1.7537);

echo "\n== Kasus khusus ==\n";
// Matriks konsisten sempurna -> CR = 0
$sempurna = ahp_hitung(ahp_susun_matriks([1, 2, 3], [1 => [2 => 2, 3 => 4], 2 => [3 => 2]])['matriks']);
cek('CR matriks konsisten sempurna', $sempurna['cr'], 0.0);
// Nilai negatif = kriteria kanan lebih penting (a_ij = 1/3)
$kebalikan = ahp_susun_matriks([1, 2], [1 => [2 => -3]])['matriks'];
cek('a12 untuk nilai -3', $kebalikan[0][1], 1 / 3);
// Perbandingan tersimpan terbalik tetap terbaca
$terbalik = ahp_susun_matriks([1, 2], [2 => [1 => 3]]);
cek('a12 dari pasangan terbalik', $terbalik['matriks'][0][1], 1 / 3);
cek('Pasangan terbalik dianggap lengkap', $terbalik['lengkap'] ? 1 : 0, 1);
// Matriks tidak konsisten
$acak = ahp_hitung(ahp_susun_matriks([1, 2, 3], [1 => [2 => 9, 3 => -9], 2 => [3 => 9]])['matriks']);
cek('Matriks acak tidak konsisten', $acak['konsisten'] ? 1 : 0, 0);
// Peringkat: skor sama diurutkan menurut id
$rk = ahp_peringkat([11 => 3.257, 12 => 3.257, 1 => 4.904]);
cek('Peringkat id 1', $rk[1], 1);
cek('Peringkat id 11 (seri)', $rk[11], 2);
cek('Peringkat id 12 (seri)', $rk[12], 3);

echo $gagal ? "\n$gagal uji GAGAL\n" : "\nSemua uji lulus.\n";
exit($gagal ? 1 : 0);
