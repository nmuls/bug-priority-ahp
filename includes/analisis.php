<?php
/**
 * Analisis berkas kode yang diunggah (tanpa database, mudah diuji).
 *
 * Dua lapis deteksi:
 * 1. analisis_cocokkan_lokasi(): mencari bug yang sudah terdaftar dengan mencocokkan
 *    potongan penanda (satu baris) dari tabel bug_lokasi ke isi berkas.
 * 2. analisis_pola(): aturan pola sederhana untuk menemukan kandidat bug baru,
 *    masing-masing dengan usulan nilai kriteria (C1..C4).
 *
 * Isi berkas hanya diproses di memori dan tidak pernah disimpan.
 */

const ANALISIS_EKSTENSI = ['go', 'php', 'js', 'ts', 'tsx', 'jsx', 'py', 'java', 'sql', 'txt'];
const ANALISIS_MAKS_BYTE = 512000;

/** Rapikan spasi agar pencocokan tidak terpengaruh indentasi. */
function analisis_normal(string $s): string
{
    return trim((string) preg_replace('/\s+/', ' ', $s));
}

/** @return string[] baris berkas, indeks mulai 1 */
function analisis_baris(string $isi): array
{
    $isi = preg_replace('/^\xEF\xBB\xBF/', '', $isi); // buang BOM
    $baris = preg_split('/\r\n|\r|\n/', (string) $isi);
    if (count($baris) > 1 && end($baris) === '') {
        array_pop($baris); // baris kosong setelah newline terakhir
    }
    return array_combine(range(1, count($baris)), $baris);
}

/**
 * Cocokkan lokasi bug terdaftar dengan berkas.
 *
 * @param array<int,string> $baris    hasil analisis_baris()
 * @param string            $namaBerkas nama berkas yang diunggah
 * @param array             $lokasi   baris tabel bug_lokasi (bug_id, berkas, baris_awal, baris_akhir, potongan)
 * @return array daftar temuan: lokasi + status 'ditemukan'|'tidak_ditemukan', baris_awal/akhir di berkas ini
 */
function analisis_cocokkan_lokasi(array $baris, string $namaBerkas, array $lokasi): array
{
    $normal = array_map('analisis_normal', $baris);
    $nama = strtolower(basename($namaBerkas));
    $hasil = [];
    foreach ($lokasi as $l) {
        $penanda = analisis_normal($l['potongan']);
        if ($penanda === '') {
            continue;
        }
        $awalData = (int) $l['baris_awal'];
        $panjang = max(0, (int) $l['baris_akhir'] - $awalData);

        // semua baris yang memuat penanda; pilih yang paling dekat dengan nomor baris tercatat
        $cocok = [];
        foreach ($normal as $no => $isi) {
            if ($isi !== '' && str_contains($isi, $penanda)) {
                $cocok[] = $no;
            }
        }
        $namaSama = strtolower(basename($l['berkas'])) === $nama;

        if ($cocok) {
            usort($cocok, fn($a, $b) => abs($a - $awalData) <=> abs($b - $awalData));
            $awal = $cocok[0];
            $hasil[] = $l + [
                'status'      => 'ditemukan',
                'nama_sama'   => $namaSama,
                'awal'        => $awal,
                'akhir'       => min(count($baris), $awal + $panjang),
                'geser'       => $awal - $awalData,
            ];
        } elseif ($namaSama) {
            // berkasnya sama tetapi penanda tidak ada: kemungkinan sudah diperbaiki atau kodenya berubah
            $hasil[] = $l + ['status' => 'tidak_ditemukan', 'nama_sama' => true, 'awal' => null, 'akhir' => null, 'geser' => null];
        }
    }
    usort($hasil, fn($a, $b) => [$a['awal'] ?? PHP_INT_MAX, $a['bug_id']] <=> [$b['awal'] ?? PHP_INT_MAX, $b['bug_id']]);
    return $hasil;
}

/**
 * Aturan pola. Usulan nilai memakai skala Tabel kriteria:
 * C1 Severity 5..2, C2 Impact 5..1, C3 Frequency 5..1, C4 Effort to Fix 5..2 (dibalik, 5 = sepele).
 */
function analisis_aturan(): array
{
    return [
        'secret-kosong' => [
            'judul'  => 'Perbandingan secret tanpa memeriksa secret kosong',
            'alasan' => 'subtle.ConstantTimeCompare mengembalikan 1 bila kedua nilai kosong. Jika secret belum diatur dan header tidak dikirim, pemeriksaan lolos sehingga endpoint terbuka tanpa autentikasi.',
            'nilai'  => ['C1' => 5, 'C2' => 5, 'C3' => 2, 'C4' => 5],
        ],
        'error-diabaikan' => [
            'judul'  => 'Error dari pemanggilan fungsi diabaikan',
            'alasan' => 'Nilai error dibuang ke _ sehingga kegagalan tidak tercatat dan tidak ditangani.',
            'nilai'  => ['C1' => 3, 'C2' => 2, 'C3' => 2, 'C4' => 5],
        ],
        'error-ditelan-loop' => [
            'judul'  => 'Error di dalam perulangan dilewati dengan continue',
            'alasan' => 'Saat terjadi error, perulangan langsung lanjut tanpa mencatat error, sehingga hasil akhir terlihat normal padahal datanya kurang.',
            'nilai'  => ['C1' => 3, 'C2' => 3, 'C3' => 3, 'C4' => 5],
        ],
        'catch-kosong' => [
            'judul'  => 'Blok catch kosong',
            'alasan' => 'Exception ditangkap lalu dibiarkan, sehingga kegagalan tidak terlihat.',
            'nilai'  => ['C1' => 3, 'C2' => 2, 'C3' => 2, 'C4' => 5],
        ],
        'context-background' => [
            'judul'  => 'context.Background() dipakai di fungsi yang sudah menerima ctx',
            'alasan' => 'Batas waktu dan pembatalan dari ctx pemanggil tidak ikut diteruskan, sehingga operasi bisa menggantung lebih lama dari seharusnya.',
            'nilai'  => ['C1' => 2, 'C2' => 2, 'C3' => 2, 'C4' => 4],
        ],
        'penanda-todo' => [
            'judul'  => 'Penanda TODO/FIXME di kode',
            'alasan' => 'Pengembang meninggalkan catatan pekerjaan yang belum selesai.',
            'nilai'  => ['C1' => 2, 'C2' => 1, 'C3' => 1, 'C4' => 4],
        ],
    ];
}

/**
 * Jalankan aturan pola pada berkas.
 * @param array<int,string> $baris
 * @return array daftar kandidat: aturan, baris_awal, baris_akhir, kode (isi baris)
 */
function analisis_pola(array $baris): array
{
    $hasil = [];
    $tambah = function (string $aturan, int $awal, int $akhir) use (&$hasil, $baris) {
        $hasil[] = ['aturan' => $aturan, 'awal' => $awal, 'akhir' => $akhir, 'kode' => trim($baris[$awal])];
    };
    $n = count($baris);
    $fungsiPunyaCtx = false;

    for ($i = 1; $i <= $n; $i++) {
        $b = $baris[$i];
        $t = trim($b);
        if ($t === '') {
            continue;
        }
        $komentar = str_starts_with($t, '//') || str_starts_with($t, '#') || str_starts_with($t, '*') || str_starts_with($t, '/*');

        if (preg_match('/^func\b/', $t)) {
            $fungsiPunyaCtx = (bool) preg_match('/\bctx\s+context\.Context\b/', $t);
        }

        if (preg_match('/\b(TODO|FIXME|HACK|XXX)\b/', $t) && $komentar) {
            $tambah('penanda-todo', $i, $i);
            continue;
        }
        if ($komentar) {
            continue;
        }

        // secret dibandingkan tanpa cek kosong pada 10 baris sebelumnya
        if (str_contains($t, 'subtle.ConstantTimeCompare(')) {
            $sebelum = implode("\n", array_slice($baris, max(0, $i - 11), min(10, $i - 1)));
            if (!preg_match('/len\([^)]*\)\s*==\s*0|==\s*""|\.IsZero\(/', $sebelum)) {
                $tambah('secret-kosong', $i, $i);
            }
        }

        // _ = f(...)   atau   x, _ := f(...)
        // _ = x.Close() lazim dan sengaja, jadi tidak dihitung
        if ((preg_match('/^_\s*=\s*[\w.\[\]()]+\(/', $t) && !preg_match('/^_\s*=\s*[\w.]+\.Close\(\)$/', $t))
            || preg_match('/^\w+\s*,\s*_\s*:?=\s*[\w.]+\(/', $t)) {
            $tambah('error-diabaikan', $i, $i);
        }

        // if err != nil { continue }
        if (preg_match('/^if\s+\w*err\w*\s*!=\s*nil\s*\{\s*(continue)?\s*\}?$/i', $t, $m)) {
            if (!empty($m[1])) {
                $tambah('error-ditelan-loop', $i, $i);
            } else {
                // baris berikutnya yang tidak kosong
                $j = $i + 1;
                while ($j <= $n && trim($baris[$j]) === '') {
                    $j++;
                }
                if ($j <= $n && trim($baris[$j]) === 'continue') {
                    $akhir = ($j + 1 <= $n && trim($baris[$j + 1]) === '}') ? $j + 1 : $j;
                    $tambah('error-ditelan-loop', $i, $akhir);
                }
            }
        }

        if (preg_match('/catch\s*(\([^)]*\))?\s*\{\s*\}/', $t)) {
            $tambah('catch-kosong', $i, $i);
        }

        if ($fungsiPunyaCtx && str_contains($t, 'context.Background()')) {
            $tambah('context-background', $i, $i);
        }
    }
    return $hasil;
}

/**
 * Tandai kandidat yang barisnya tumpang tindih dengan bug terdaftar yang ditemukan.
 * @return array kandidat dengan kunci 'bug_id' (null bila belum terdaftar)
 */
function analisis_gabung(array $kandidat, array $terdaftar): array
{
    foreach ($kandidat as &$k) {
        $k['bug_id'] = null;
        foreach ($terdaftar as $t) {
            if ($t['status'] === 'ditemukan' && $k['awal'] <= $t['akhir'] && $k['akhir'] >= $t['awal']) {
                $k['bug_id'] = (int) $t['bug_id'];
                break;
            }
        }
    }
    return $kandidat;
}
