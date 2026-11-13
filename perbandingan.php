<?php
require __DIR__ . '/includes/bootstrap.php';
wajib_login();

$kriteria = daftar_kriteria();
$n = count($kriteria);

if (($_POST['aksi'] ?? '') === 'simpan') {
    cek_post();
    $input = $_POST['nilai'] ?? [];
    $baris = [];
    for ($i = 0; $i < $n; $i++) {
        for ($j = $i + 1; $j < $n; $j++) {
            $a = (int) $kriteria[$i]['id'];
            $b = (int) $kriteria[$j]['id'];
            $v = (int) ($input[$a][$b] ?? 1);
            // nilai sah: 1..9 (A lebih penting) atau -2..-9 (B lebih penting)
            if ($v === 0 || $v === -1 || $v < -9 || $v > 9) {
                $v = 1;
            }
            $baris[] = [$a, $b, $v];
        }
    }
    $pdo = db();
    $pdo->beginTransaction();
    $pdo->exec('DELETE FROM perbandingan_kriteria');
    $stmt = $pdo->prepare('INSERT INTO perbandingan_kriteria (kriteria_a_id, kriteria_b_id, nilai) VALUES (?, ?, ?)');
    foreach ($baris as $r) {
        $stmt->execute($r);
    }
    $pdo->commit();

    $hasil = bobot_kriteria_saat_ini()['ahp'];
    if ($hasil && $hasil['konsisten']) {
        flash('success', 'Perbandingan disimpan. CR = ' . angka($hasil['cr']) . ' (konsisten). Jalankan perhitungan di menu Hasil Prioritas.');
    } else {
        flash('warning', 'Perbandingan disimpan, tetapi CR = ' . angka($hasil['cr'] ?? 0) . ' > 0,10 (tidak konsisten). Tinjau ulang penilaian sebelum menghitung prioritas.');
    }
    redirect('perbandingan.php');
}

$perbandingan = daftar_perbandingan();
$bobot = bobot_kriteria_saat_ini();
$ahp = $bobot['ahp'];
$skalaSaaty = ahp_skala_saaty();

/** Posisi slider (-8..8) dari nilai tersimpan; lihat assets/js/app.js. */
function posisi_slider(int $v): int
{
    if ($v === 1) {
        return 0;
    }
    return $v > 1 ? -($v - 1) : abs($v) - 1;
}

$judul = 'Perbandingan Kriteria';
$menu = 'perbandingan';
require __DIR__ . '/includes/header.php';
?>

<?php if ($n < 2): ?>
    <div class="alert alert-info">Dibutuhkan minimal 2 kriteria. Tambahkan di menu <a href="kriteria.php">Kriteria</a>.</div>
<?php else: ?>

<?php if (!$bobot['lengkap']): ?>
    <div class="alert alert-warning">Ada pasangan kriteria yang belum dinilai (dianggap sama penting = 1). Simpan form di bawah untuk melengkapinya.</div>
<?php endif; ?>

<div class="card">
    <div class="card-head">
        <h2>Penilaian Perbandingan Berpasangan</h2>
        <span class="small muted">Geser ke arah kriteria yang lebih penting. Tengah = sama penting.</span>
    </div>
    <form method="post" data-labels="<?= e(json_encode($skalaSaaty)) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="aksi" value="simpan">
        <?php for ($i = 0; $i < $n; $i++): for ($j = $i + 1; $j < $n; $j++):
            $a = $kriteria[$i];
            $b = $kriteria[$j];
            $v = $perbandingan[$a['id']][$b['id']] ?? null;
            if ($v === null && isset($perbandingan[$b['id']][$a['id']])) {
                // tersimpan terbalik: balik arah tanda
                $r = $perbandingan[$b['id']][$a['id']];
                $v = $r === 1 ? 1 : -$r;
            }
            $v = $v ?? 1;
            ?>
            <div class="pair" data-a="<?= e($a['nama']) ?>" data-b="<?= e($b['nama']) ?>">
                <div class="side a"><?= e($a['kode'] . ' ' . $a['nama']) ?></div>
                <div class="slider">
                    <input type="range" min="-8" max="8" step="1" value="<?= posisi_slider($v) ?>"
                           aria-label="<?= e($a['nama'] . ' dibanding ' . $b['nama']) ?>">
                    <input type="hidden" name="nilai[<?= $a['id'] ?>][<?= $b['id'] ?>]" value="<?= $v ?>">
                    <div class="scale-ticks"><span>9</span><span>7</span><span>5</span><span>3</span><span>1</span><span>3</span><span>5</span><span>7</span><span>9</span></div>
                    <div class="pair-text"></div>
                </div>
                <div class="side b"><?= e($b['kode'] . ' ' . $b['nama']) ?></div>
            </div>
        <?php endfor; endfor; ?>
        <div class="actions" style="margin-top:16px">
            <button class="btn" type="submit">Simpan &amp; Hitung Bobot</button>
        </div>
    </form>
    <details class="calc">
        <summary>Skala perbandingan Saaty (1–9)</summary>
        <table style="max-width:520px">
            <thead><tr><th class="num">Nilai</th><th>Keterangan</th></tr></thead>
            <tbody>
            <?php foreach ($skalaSaaty as $nilai => $ket): ?>
                <tr><td class="num"><?= $nilai ?></td><td><?= e($ket) ?></td></tr>
            <?php endforeach; ?>
            <tr><td class="num">1/x</td><td>Kebalikan: kriteria di kanan lebih penting</td></tr>
            </tbody>
        </table>
    </details>
</div>

<div class="grid grid-4" style="margin-bottom:18px">
    <div class="stat"><div class="label">λ maks</div><div class="value mono"><?= angka($ahp['lambda_max']) ?></div><div class="sub">n = <?= $n ?></div></div>
    <div class="stat"><div class="label">Consistency Index (CI)</div><div class="value mono"><?= angka($ahp['ci']) ?></div><div class="sub">(λ maks − n) / (n − 1)</div></div>
    <div class="stat"><div class="label">Random Index (RI)</div><div class="value mono"><?= angka($ahp['ri'], 2) ?></div><div class="sub">Saaty, n = <?= $n ?></div></div>
    <div class="stat">
        <div class="label">Consistency Ratio (CR)</div>
        <div class="value mono"><?= angka($ahp['cr']) ?></div>
        <div class="sub"><?= $ahp['konsisten']
                ? '<span class="badge badge-ok">Konsisten (CR ≤ 0,10)</span>'
                : '<span class="badge badge-bad">Tidak konsisten (CR &gt; 0,10)</span>' ?></div>
    </div>
</div>

<div class="card">
    <h2>Bobot Kriteria</h2>
    <table>
        <thead><tr><th>Kode</th><th>Kriteria</th><th class="num">Bobot</th><th class="num">Persen</th><th style="width:40%"></th></tr></thead>
        <tbody>
        <?php $maks = max($ahp['bobot']); foreach ($kriteria as $i => $k): ?>
            <tr>
                <td><strong><?= e($k['kode']) ?></strong></td>
                <td><?= e($k['nama']) ?></td>
                <td class="num"><?= angka($ahp['bobot'][$i]) ?></td>
                <td class="num"><?= angka($ahp['bobot'][$i] * 100, 2) ?>%</td>
                <td><div class="bar"><span style="width:<?= round($ahp['bobot'][$i] / $maks * 100, 1) ?>%"></span></div></td>
            </tr>
        <?php endforeach; ?>
        <tr class="total"><td colspan="2">Jumlah</td><td class="num"><?= angka(array_sum($ahp['bobot'])) ?></td><td class="num">100%</td><td></td></tr>
        </tbody>
    </table>
</div>

<div class="card">
    <h2>Langkah Perhitungan</h2>

    <h3>1. Matriks perbandingan berpasangan</h3>
    <div class="table-wrap">
        <table class="matrix">
            <thead><tr><th>Kriteria</th><?php foreach ($kriteria as $k): ?><th><?= e($k['kode']) ?></th><?php endforeach; ?></tr></thead>
            <tbody>
            <?php foreach ($kriteria as $i => $k): ?>
                <tr><td><strong><?= e($k['kode']) ?></strong> <?= e($k['nama']) ?></td>
                    <?php foreach ($ahp['matriks'][$i] as $x): ?><td class="mono"><?= e(ahp_format_rasio($x)) ?></td><?php endforeach; ?>
                </tr>
            <?php endforeach; ?>
            <tr class="total"><td>Jumlah kolom</td><?php foreach ($ahp['jumlah_kolom'] as $x): ?><td class="mono"><?= angka($x) ?></td><?php endforeach; ?></tr>
            </tbody>
        </table>
    </div>

    <h3 style="margin-top:20px">2. Normalisasi matriks dan bobot prioritas</h3>
    <p class="small muted">Setiap elemen dibagi jumlah kolomnya; bobot = rata-rata baris (eigen vector).</p>
    <div class="table-wrap">
        <table class="matrix">
            <thead><tr><th>Kriteria</th><?php foreach ($kriteria as $k): ?><th><?= e($k['kode']) ?></th><?php endforeach; ?><th>Jumlah baris</th><th>Bobot</th></tr></thead>
            <tbody>
            <?php foreach ($kriteria as $i => $k): ?>
                <tr><td><strong><?= e($k['kode']) ?></strong> <?= e($k['nama']) ?></td>
                    <?php foreach ($ahp['normal'][$i] as $x): ?><td class="mono"><?= angka($x) ?></td><?php endforeach; ?>
                    <td class="mono"><?= angka(array_sum($ahp['normal'][$i])) ?></td>
                    <td class="mono"><strong><?= angka($ahp['bobot'][$i]) ?></strong></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <h3 style="margin-top:20px">3. Uji konsistensi</h3>
    <p class="small muted">(A × w)<sub>i</sub> = Σ<sub>j</sub> a<sub>ij</sub> × w<sub>j</sub> untuk seluruh kolom j = 1..n; λ maks = rata-rata (A × w)<sub>i</sub> / w<sub>i</sub>.</p>
    <div class="table-wrap">
        <table class="matrix" style="max-width:640px">
            <thead><tr><th>Kriteria</th><th>Bobot (w)</th><th>A × w</th><th>(A × w) / w</th></tr></thead>
            <tbody>
            <?php foreach ($kriteria as $i => $k): ?>
                <tr><td><strong><?= e($k['kode']) ?></strong> <?= e($k['nama']) ?></td>
                    <td class="mono"><?= angka($ahp['bobot'][$i]) ?></td>
                    <td class="mono"><?= angka($ahp['aw'][$i]) ?></td>
                    <td class="mono"><?= angka($ahp['rasio'][$i]) ?></td>
                </tr>
            <?php endforeach; ?>
            <tr class="total"><td colspan="3">λ maks (rata-rata)</td><td class="mono"><?= angka($ahp['lambda_max']) ?></td></tr>
            </tbody>
        </table>
    </div>
    <p style="margin-top:12px" class="mono">
        CI = (<?= angka($ahp['lambda_max']) ?> − <?= $n ?>) / (<?= $n ?> − 1) = <?= angka($ahp['ci']) ?><br>
        CR = CI / RI = <?= angka($ahp['ci']) ?> / <?= angka($ahp['ri'], 2) ?> = <strong><?= angka($ahp['cr']) ?></strong>
    </p>
</div>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
