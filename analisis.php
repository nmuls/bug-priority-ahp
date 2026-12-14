<?php
/**
 * Analisis Kode: unggah satu berkas (atau tempel potongan kode), lalu sistem
 * menunjukkan letak bug yang sudah terdaftar dan kandidat bug baru beserta kriterianya.
 * Isi berkas hanya diproses di memori untuk satu kali tampilan dan tidak disimpan.
 */
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/analisis.php';
wajib_login();

$kriteria = daftar_kriteria();
$kodeKeId = [];
foreach ($kriteria as $k) {
    $kodeKeId[$k['kode']] = (int) $k['id'];
}
$skalaPer = []; // [kriteria_id][nilai] => baris skala
foreach (db()->query('SELECT * FROM skala') as $s) {
    $skalaPer[(int) $s['kriteria_id']][(string) (float) $s['nilai']] = $s;
}

$error = '';
$analisis = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    cek_post();
    $isi = null;
    $nama = '';
    $f = $_FILES['berkas'] ?? null;

    if ($f && ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $nama = basename((string) $f['name']);
        $ext = strtolower(pathinfo($nama, PATHINFO_EXTENSION));
        if ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE || $f['size'] > ANALISIS_MAKS_BYTE) {
            $error = 'Berkas terlalu besar. Maksimal ' . (ANALISIS_MAKS_BYTE / 1000) . ' KB.';
        } elseif ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
            $error = 'Berkas gagal diunggah. Coba lagi.';
        } elseif (!in_array($ext, ANALISIS_EKSTENSI, true)) {
            $error = 'Jenis berkas tidak didukung. Gunakan: .' . implode(', .', ANALISIS_EKSTENSI) . '.';
        } else {
            $isi = (string) file_get_contents($f['tmp_name']);
            $sumber = 'berkas';
            @unlink($f['tmp_name']); // langsung dibuang, tidak disimpan
        }
    } elseif (trim((string) ($_POST['tempel'] ?? '')) !== '') {
        $isi = (string) $_POST['tempel'];
        $sumber = 'tempel';
        $nama = basename(trim((string) ($_POST['nama_berkas'] ?? ''))) ?: 'potongan-kode.txt';
        if (strlen($isi) > ANALISIS_MAKS_BYTE) {
            $error = 'Potongan kode terlalu panjang.';
            $isi = null;
        }
    } else {
        $error = 'Pilih berkas kode atau tempel potongan kode terlebih dahulu.';
    }

    if ($isi !== null && !$error) {
        if (str_contains($isi, "\0") || !mb_check_encoding($isi, 'UTF-8')) {
            $error = 'Berkas tidak terbaca sebagai teks UTF-8.';
        } else {
            $baris = analisis_baris($isi);
            $lokasi = db()->query('SELECT l.*, b.kode, b.judul, b.status AS status_bug, b.prioritas_asal FROM bug_lokasi l
                                   JOIN bug b ON b.id = l.bug_id ORDER BY l.id')->fetchAll();
            $terdaftar = analisis_cocokkan_lokasi($baris, $nama, $lokasi);
            if ($sumber === 'tempel') {
                // potongan kode memang hanya sebagian berkas, jadi penanda yang tidak ada tidak berarti apa-apa
                $terdaftar = array_values(array_filter($terdaftar, fn($t) => $t['status'] === 'ditemukan'));
            }
            $kandidat = analisis_gabung(analisis_pola($baris), $terdaftar);
            $analisis = compact('nama', 'baris', 'terdaftar', 'kandidat');
        }
    }
}

// ---------- Data pendukung tampilan ----------
if ($analisis) {
    $bugIds = array_values(array_unique(array_map(fn($t) => (int) $t['bug_id'], $analisis['terdaftar'])));

    // nilai kriteria bug terdaftar
    $nilaiBug = [];
    if ($bugIds) {
        $in = implode(',', $bugIds);
        foreach (db()->query("SELECT p.bug_id, p.kriteria_id, s.label, s.nilai FROM penilaian p
                              JOIN skala s ON s.id = p.skala_id WHERE p.bug_id IN ($in)") as $r) {
            $nilaiBug[(int) $r['bug_id']][(int) $r['kriteria_id']] = $r;
        }
    }

    // skor & peringkat dari perhitungan terakhir
    $run = perhitungan_terakhir();
    $hasilRun = [];
    $skorRun = [];
    if ($run) {
        $stmt = db()->prepare('SELECT bug_id, skor, peringkat FROM hasil_perhitungan WHERE perhitungan_id = ?');
        $stmt->execute([$run['id']]);
        foreach ($stmt as $r) {
            $hasilRun[(int) $r['bug_id']] = $r;
            $skorRun[] = (float) $r['skor'];
        }
    }

    // perkiraan skor kandidat memakai bobot saat ini
    $bobot = bobot_kriteria_saat_ini();
    $w = [];
    if ($bobot['ahp']) {
        foreach ($bobot['kriteria'] as $i => $k) {
            $w[(int) $k['id']] = $bobot['ahp']['bobot'][$i];
        }
    }

    // penanda baris untuk penampil kode
    $tanda = []; // no baris => ['kelas' => ..., 'label' => [...]]
    foreach ($analisis['terdaftar'] as $t) {
        if ($t['status'] !== 'ditemukan') {
            continue;
        }
        for ($i = $t['awal']; $i <= $t['akhir']; $i++) {
            $tanda[$i]['kelas'] = 'hl-bug';
        }
        $tanda[$t['awal']]['label'][$t['kode']] = 'bug';
    }
    $aturan = analisis_aturan();
    $nomor = 0;
    foreach ($analisis['kandidat'] as &$k) {
        if ($k['bug_id'] === null) {
            $k['no'] = ++$nomor;
            for ($i = $k['awal']; $i <= $k['akhir']; $i++) {
                $tanda[$i]['kelas'] ??= 'hl-kandidat';
            }
            $tanda[$k['awal']]['label']['K' . $k['no']] = 'kandidat';
        }
    }
    unset($k);
    $kandidatBaru = array_values(array_filter($analisis['kandidat'], fn($k) => $k['bug_id'] === null));
    $jmlDitemukan = count(array_unique(array_map(fn($t) => $t['bug_id'], array_filter($analisis['terdaftar'], fn($t) => $t['status'] === 'ditemukan'))));
    // satu baris tabel per bug (satu bug bisa punya beberapa lokasi)
    $perBug = [];
    foreach ($analisis['terdaftar'] as $t) {
        $perBug[(int) $t['bug_id']]['info'] ??= $t;
        $perBug[(int) $t['bug_id']]['lokasi'][] = $t;
    }
    foreach ($perBug as &$pb) {
        $pb['ditemukan'] = (bool) array_filter($pb['lokasi'], fn($t) => $t['status'] === 'ditemukan');
    }
    unset($pb);
    $jmlHilang = count(array_filter($perBug, fn($pb) => !$pb['ditemukan']));
}

/** Ubah usulan nilai (C1..C4) menjadi [kriteria_id => baris skala]. */
function usulan_skala(array $nilai, array $kodeKeId, array $skalaPer): array
{
    $hasil = [];
    foreach ($nilai as $kode => $n) {
        $kid = $kodeKeId[$kode] ?? null;
        if ($kid && isset($skalaPer[$kid][(string) (float) $n])) {
            $hasil[$kid] = $skalaPer[$kid][(string) (float) $n];
        }
    }
    return $hasil;
}

$judul = 'Analisis Kode';
$menu = 'analisis';
require __DIR__ . '/includes/header.php';
?>

<?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>

<div class="card">
    <h2>Unggah Berkas Kode</h2>
    <p class="muted small">Cukup unggah satu berkas atau tempel potongan kode yang diduga berisi bug, tidak perlu seluruh program.
        Isi kode hanya diperiksa untuk tampilan ini lalu dibuang, <strong>tidak disimpan</strong> di database maupun di server.</p>
    <form method="post" enctype="multipart/form-data" class="form-grid">
        <?= csrf_field() ?>
        <input type="hidden" name="MAX_FILE_SIZE" value="<?= ANALISIS_MAKS_BYTE ?>">
        <div class="field full">
            <label for="berkas">Berkas kode <span class="hint">(.<?= e(implode(', .', ANALISIS_EKSTENSI)) ?>; maks. <?= ANALISIS_MAKS_BYTE / 1000 ?> KB)</span></label>
            <input type="file" id="berkas" name="berkas" accept=".<?= e(implode(',.', ANALISIS_EKSTENSI)) ?>">
        </div>
        <details class="calc field full">
            <summary>Atau tempel potongan kode</summary>
            <div class="form-grid">
                <div class="field">
                    <label for="nama_berkas">Nama berkas asal <span class="hint">(agar bisa dicocokkan dengan data bug)</span></label>
                    <input type="text" id="nama_berkas" name="nama_berkas" maxlength="255" placeholder="contoh: handler.go">
                </div>
                <div class="field full">
                    <label for="tempel">Potongan kode</label>
                    <textarea id="tempel" name="tempel" class="code-input" spellcheck="false"></textarea>
                </div>
            </div>
        </details>
        <div class="actions"><button class="btn" type="submit">Analisis</button></div>
    </form>
</div>

<?php if ($analisis): ?>

<div class="grid grid-4" style="margin-bottom:18px">
    <div class="stat"><div class="label">Berkas</div><div class="value" style="font-size:18px;word-break:break-all"><?= e($analisis['nama']) ?></div><div class="sub"><?= count($analisis['baris']) ?> baris</div></div>
    <div class="stat"><div class="label">Bug terdaftar ditemukan</div><div class="value"><?= $jmlDitemukan ?></div><div class="sub">ditandai merah</div></div>
    <div class="stat"><div class="label">Kandidat bug baru</div><div class="value"><?= count($kandidatBaru) ?></div><div class="sub">ditandai kuning, perlu diperiksa</div></div>
    <div class="stat"><div class="label">Tercatat, tidak ditemukan</div><div class="value"><?= $jmlHilang ?></div><div class="sub">tercatat di berkas ini, tetapi barisnya tidak ada (sudah diperbaiki atau berkas tidak lengkap)</div></div>
</div>

<div class="card">
    <div class="card-head">
        <h2>Bug Terdaftar di Berkas Ini</h2>
        <span class="small muted"><?= $run ? 'Skor dan peringkat dari perhitungan #' . (int) $run['id'] : 'Belum ada perhitungan' ?></span>
    </div>
    <?php if (!$analisis['terdaftar']): ?>
        <p class="muted">Tidak ada bug terdaftar yang cocok dengan berkas ini.</p>
    <?php else: ?>
    <div class="table-wrap">
        <table>
            <thead><tr>
                <th>Baris</th><th>Kode</th><th>Bug</th><th>Status</th>
                <?php foreach ($kriteria as $k): ?><th title="<?= e($k['nama']) ?>"><?= e($k['kode'] . ' ' . $k['nama']) ?></th><?php endforeach; ?>
                <th class="num">Skor AHP</th><th class="num">Peringkat</th>
            </tr></thead>
            <tbody>
            <?php foreach ($perBug as $bid => $pb): $t = $pb['info']; $h = $hasilRun[$bid] ?? null; ?>
                <tr class="<?= $pb['ditemukan'] ? '' : 'muted' ?>">
                    <td class="nowrap">
                        <?php foreach ($pb['lokasi'] as $l): ?>
                            <?php if ($l['status'] === 'ditemukan'): ?>
                                <div><a href="#L<?= $l['awal'] ?>"><?= $l['awal'] === $l['akhir'] ? $l['awal'] : $l['awal'] . '–' . $l['akhir'] ?></a>
                                <?php if ($l['geser']): ?><span class="hint">(tercatat <?= (int) $l['baris_awal'] ?>)</span><?php endif; ?></div>
                            <?php else: ?>
                                <div class="hint" title="Penanda kode tidak ada di berkas ini">baris <?= (int) $l['baris_awal'] ?> tidak ditemukan</div>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </td>
                    <td class="nowrap"><a href="bug_form.php?id=<?= $bid ?>"><?= e($t['kode']) ?></a></td>
                    <td><?= e($t['judul']) ?></td>
                    <td><?= label_status((string) $t['status_bug']) ?></td>
                    <?php foreach ($kriteria as $k): $nv = $nilaiBug[$bid][(int) $k['id']] ?? null; ?>
                        <td class="nowrap"><?= $nv ? e($nv['label']) . ' <span class="muted">(' . e((string) (float) $nv['nilai']) . ')</span>' : '–' ?></td>
                    <?php endforeach; ?>
                    <td class="num"><?= $h ? '<strong>' . angka((float) $h['skor']) . '</strong>' : '<span class="muted">–</span>' ?></td>
                    <td class="num"><?= $h ? (int) $h['peringkat'] . ' / ' . count($hasilRun) : '<span class="muted" title="Bug tidak ikut perhitungan terakhir">–</span>' ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<div class="card">
    <div class="card-head">
        <h2>Kandidat Bug Baru</h2>
        <span class="small muted">Hasil deteksi pola sederhana. Nilai kriteria adalah usulan awal; periksa dan sesuaikan sebelum disimpan.</span>
    </div>
    <?php if (!$kandidatBaru): ?>
        <p class="muted">Tidak ada pola mencurigakan lain yang terdeteksi.</p>
    <?php else: ?>
    <div class="table-wrap">
        <table>
            <thead><tr>
                <th>No</th><th>Baris</th><th>Temuan</th>
                <?php foreach ($kriteria as $k): ?><th><?= e($k['kode'] . ' ' . $k['nama']) ?></th><?php endforeach; ?>
                <th class="num">Perkiraan Skor</th><th></th>
            </tr></thead>
            <tbody>
            <?php foreach ($kandidatBaru as $k): $a = $aturan[$k['aturan']]; $us = usulan_skala($a['nilai'], $kodeKeId, $skalaPer); ?>
                <?php
                $skor = null;
                if ($w && count(array_intersect_key($us, $w)) === count($w)) {
                    $skor = 0.0;
                    foreach ($w as $kid => $bw) {
                        $skor += $bw * (float) $us[$kid]['nilai'];
                    }
                }
                $posisi = $skor !== null && $skorRun ? 1 + count(array_filter($skorRun, fn($s) => $s > $skor + 1e-9)) : null;
                $lok = $analisis['nama'] . ':' . $k['awal'];
                $prefill = ['judul' => $a['judul'], 'deskripsi' => $a['alasan'], 'lokasi' => $lok];
                foreach ($us as $kid => $s) {
                    $prefill['penilaian'][$kid] = $s['id'];
                }
                ?>
                <tr>
                    <td><span class="badge badge-p1">K<?= $k['no'] ?></span></td>
                    <td class="nowrap"><a href="#L<?= $k['awal'] ?>"><?= $k['awal'] === $k['akhir'] ? $k['awal'] : $k['awal'] . '–' . $k['akhir'] ?></a></td>
                    <td><strong><?= e($a['judul']) ?></strong><div class="small muted"><?= e($a['alasan']) ?></div></td>
                    <?php foreach ($kriteria as $kr): $s = $us[(int) $kr['id']] ?? null; ?>
                        <td class="nowrap"><?= $s ? e($s['label']) . ' <span class="muted">(' . e((string) (float) $s['nilai']) . ')</span>' : '–' ?></td>
                    <?php endforeach; ?>
                    <td class="num"><?= $skor !== null ? '<strong>' . angka($skor) . '</strong>' . ($posisi ? '<div class="hint">≈ peringkat ' . $posisi . '</div>' : '') : '–' ?></td>
                    <td><a class="btn btn-outline btn-sm" href="bug_form.php?<?= e(http_build_query($prefill)) ?>">Simpan sebagai bug</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<div class="card">
    <div class="card-head">
        <h2>Isi Berkas</h2>
        <span class="small muted"><span class="legend hl-bug">bug terdaftar</span> <span class="legend hl-kandidat">kandidat baru</span></span>
    </div>
    <div class="code-view">
        <?php foreach ($analisis['baris'] as $no => $isi): $t = $tanda[$no] ?? null; ?>
            <div class="code-line <?= e($t['kelas'] ?? '') ?>" id="L<?= $no ?>"><span class="ln"><?= $no ?></span><span class="tag"><?php foreach ($t['label'] ?? [] as $lbl => $jenis): ?><b class="<?= $jenis ?>"><?= e($lbl) ?></b><?php endforeach; ?></span><code><?= e($isi) ?></code></div>
        <?php endforeach; ?>
    </div>
</div>

<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
