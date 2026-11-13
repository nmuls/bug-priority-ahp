<?php
require __DIR__ . '/includes/bootstrap.php';
wajib_login();

if (($_POST['aksi'] ?? '') === 'hitung') {
    cek_post();
    $cakupan = ($_POST['cakupan'] ?? '') === 'SEMUA' ? 'SEMUA' : 'BELUM';
    $bobot = bobot_kriteria_saat_ini();
    $ahp = $bobot['ahp'];

    if (!$ahp || count($bobot['kriteria']) < 2) {
        flash('error', 'Dibutuhkan minimal 2 kriteria.');
        redirect('hasil.php');
    }
    if (!$bobot['lengkap'] || !$ahp['konsisten']) {
        flash('error', 'Bobot kriteria belum valid (perbandingan belum lengkap atau CR > 0,10). Perbaiki di menu Perbandingan Kriteria.');
        redirect('hasil.php');
    }

    // nilai[bug_id][kriteria_id] = nilai skala
    $sql = 'SELECT b.id AS bug_id, p.kriteria_id, s.nilai FROM bug b
            JOIN penilaian p ON p.bug_id = b.id JOIN skala s ON s.id = p.skala_id'
        . ($cakupan === 'BELUM' ? " WHERE b.status = 'BELUM'" : '');
    $nilai = [];
    foreach (db()->query($sql) as $r) {
        $nilai[(int) $r['bug_id']][(int) $r['kriteria_id']] = (float) $r['nilai'];
    }
    $idKriteria = array_map(fn($k) => (int) $k['id'], $bobot['kriteria']);
    $w = array_combine($idKriteria, $ahp['bobot']);

    $skor = [];
    $dilewati = 0;
    foreach ($nilai as $bugId => $n) {
        if (count(array_intersect_key($n, $w)) < count($w)) {
            $dilewati++;
            continue;
        }
        $skor[$bugId] = ahp_skor($w, $n);
    }
    // bug tanpa penilaian sama sekali
    $totalBug = (int) db()->query('SELECT COUNT(*) FROM bug' . ($cakupan === 'BELUM' ? " WHERE status = 'BELUM'" : ''))->fetchColumn();
    $dilewati += $totalBug - count($nilai);

    if (!$skor) {
        flash('error', 'Tidak ada bug dengan penilaian lengkap untuk dihitung.');
        redirect('hasil.php');
    }
    $peringkat = ahp_peringkat($skor);

    $pdo = db();
    $pdo->beginTransaction();
    $stmt = $pdo->prepare('INSERT INTO perhitungan (cakupan, lambda_max, ci, cr, jumlah_bug, user_id) VALUES (?, ?, ?, ?, ?, ?)');
    $stmt->execute([$cakupan, $ahp['lambda_max'], $ahp['ci'], $ahp['cr'], count($skor), user_login()['id']]);
    $runId = (int) $pdo->lastInsertId();

    $stmt = $pdo->prepare('INSERT INTO perhitungan_bobot (perhitungan_id, kriteria_id, kode, nama, bobot) VALUES (?, ?, ?, ?, ?)');
    foreach ($bobot['kriteria'] as $i => $k) {
        $stmt->execute([$runId, $k['id'], $k['kode'], $k['nama'], $ahp['bobot'][$i]]);
    }
    $stmt = $pdo->prepare('INSERT INTO hasil_perhitungan (perhitungan_id, bug_id, skor, peringkat) VALUES (?, ?, ?, ?)');
    foreach ($skor as $bugId => $s) {
        $stmt->execute([$runId, $bugId, $s, $peringkat[$bugId]]);
    }
    $pdo->commit();

    flash('success', 'Perhitungan selesai untuk ' . count($skor) . ' bug.'
        . ($dilewati ? " $dilewati bug dilewati karena penilaiannya belum lengkap." : ''));
    redirect('hasil.php?id=' . $runId);
}

// ---------- Tampilan ----------
$run = null;
if (isset($_GET['id'])) {
    $stmt = db()->prepare('SELECT * FROM perhitungan WHERE id = ?');
    $stmt->execute([(int) $_GET['id']]);
    $run = $stmt->fetch() ?: null;
}
$run = $run ?? perhitungan_terakhir();

$riwayat = db()->query('SELECT p.*, u.nama AS oleh FROM perhitungan p LEFT JOIN users u ON u.id = p.user_id ORDER BY p.id DESC LIMIT 10')->fetchAll();
$bobotSaatIni = bobot_kriteria_saat_ini();
$siap = $bobotSaatIni['ahp'] && $bobotSaatIni['lengkap'] && $bobotSaatIni['ahp']['konsisten'] && count($bobotSaatIni['kriteria']) >= 2;

$bobotRun = $hasil = $nilaiBug = [];
$berubah = false;
if ($run) {
    $stmt = db()->prepare('SELECT pb.* FROM perhitungan_bobot pb LEFT JOIN kriteria k ON k.id = pb.kriteria_id
                           WHERE perhitungan_id = ? ORDER BY COALESCE(k.urutan, 999), pb.kriteria_id');
    $stmt->execute([$run['id']]);
    foreach ($stmt as $r) {
        $bobotRun[(int) $r['kriteria_id']] = ['kode' => $r['kode'], 'nama' => $r['nama'], 'bobot' => (float) $r['bobot']];
    }

    $stmt = db()->prepare('SELECT h.*, b.kode, b.judul, b.status, b.prioritas_asal FROM hasil_perhitungan h
                           JOIN bug b ON b.id = h.bug_id WHERE h.perhitungan_id = ? ORDER BY h.peringkat');
    $stmt->execute([$run['id']]);
    $hasil = $stmt->fetchAll();

    foreach (db()->query('SELECT p.bug_id, p.kriteria_id, s.label, s.nilai FROM penilaian p JOIN skala s ON s.id = p.skala_id') as $r) {
        $nilaiBug[(int) $r['bug_id']][(int) $r['kriteria_id']] = ['label' => $r['label'], 'nilai' => (float) $r['nilai']];
    }
    // deteksi bila penilaian/skala sudah berubah sejak perhitungan ini
    foreach ($hasil as $h) {
        $s = 0.0;
        foreach ($bobotRun as $kid => $b) {
            $s += $b['bobot'] * ($nilaiBug[$h['bug_id']][$kid]['nilai'] ?? 0);
        }
        if (abs($s - (float) $h['skor']) > 1e-4) {
            $berubah = true;
            break;
        }
    }
}

// ---------- Validasi terhadap prioritas asal ----------
$validasi = [];
$korelasi = null;
$x = $y = [];
foreach ($hasil as $h) {
    if ($h['prioritas_asal']) {
        $p = $h['prioritas_asal'];
        $validasi[$p]['n'] = ($validasi[$p]['n'] ?? 0) + 1;
        $validasi[$p]['skor'][] = (float) $h['skor'];
        $validasi[$p]['peringkat'][] = (int) $h['peringkat'];
        $x[] = (int) substr($p, 1);
        $y[] = (float) $h['skor'];
    }
}
ksort($validasi);
$korelasi = pearson($x, $y);

$skorMaks = $hasil ? max(1e-9, ...array_map(fn($h) => (float) $h['skor'], $hasil)) : 1;

$judul = 'Hasil Prioritas';
$menu = 'hasil';
require __DIR__ . '/includes/header.php';
?>

<div class="card no-print">
    <div class="card-head">
        <h2>Hitung Prioritas</h2>
        <?php if ($hasil): ?><button class="btn btn-outline btn-sm" onclick="window.print()">Cetak</button><?php endif; ?>
    </div>
    <?php if (!$siap): ?>
        <div class="alert alert-warning">Bobot kriteria belum valid. Lengkapi dan pastikan CR ≤ 0,10 di menu <a href="perbandingan.php">Perbandingan Kriteria</a>.</div>
    <?php else: ?>
        <form method="post" class="toolbar">
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="hitung">
            <div class="field">
                <label for="cakupan">Bug yang dihitung</label>
                <select id="cakupan" name="cakupan">
                    <option value="BELUM">Hanya bug BELUM diperbaiki</option>
                    <option value="SEMUA">Semua bug</option>
                </select>
            </div>
            <button class="btn" type="submit">Hitung Prioritas</button>
            <span class="small muted">CR saat ini = <?= angka($bobotSaatIni['ahp']['cr']) ?> (konsisten)</span>
        </form>
    <?php endif; ?>
</div>

<?php if (!$run): ?>
    <div class="alert alert-info">Belum ada hasil perhitungan. Tekan <strong>Hitung Prioritas</strong>.</div>
<?php else: ?>

<?php if ($berubah): ?>
    <div class="alert alert-warning">Penilaian atau skala bug sudah berubah sejak perhitungan ini. Hitung ulang agar peringkat sesuai data terbaru.</div>
<?php endif; ?>

<div class="grid grid-4" style="margin-bottom:18px">
    <div class="stat"><div class="label">Perhitungan</div><div class="value">#<?= (int) $run['id'] ?></div><div class="sub"><?= e(date('d/m/Y H:i', strtotime($run['created_at']))) ?></div></div>
    <div class="stat"><div class="label">Cakupan</div><div class="value"><?= (int) $run['jumlah_bug'] ?> bug</div><div class="sub"><?= $run['cakupan'] === 'BELUM' ? 'Status BELUM' : 'Semua status' ?></div></div>
    <div class="stat"><div class="label">Consistency Ratio</div><div class="value mono"><?= angka((float) $run['cr']) ?></div><div class="sub">λ maks <?= angka((float) $run['lambda_max']) ?>, CI <?= angka((float) $run['ci']) ?></div></div>
    <div class="stat"><div class="label">Bobot dipakai</div>
        <div class="sub" style="margin-top:6px">
            <?php foreach ($bobotRun as $b): ?><div><?= e($b['kode'] . ' ' . $b['nama']) ?>: <strong class="mono"><?= angka($b['bobot']) ?></strong></div><?php endforeach; ?>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-head">
        <h2>Peringkat Prioritas Perbaikan Bug</h2>
        <span class="small muted">Skor = Σ (bobot kriteria × nilai skala)</span>
    </div>
    <div class="table-wrap">
        <table>
            <thead>
            <tr>
                <th class="num">Peringkat</th><th>Kode</th><th>Bug</th><th>Status</th><th>Prioritas Asal</th>
                <?php foreach ($bobotRun as $b): ?><th class="num" title="<?= e($b['nama']) ?>"><?= e($b['kode']) ?></th><?php endforeach; ?>
                <th class="num">Skor AHP</th><th style="min-width:110px"></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($hasil as $h): $rk = (int) $h['peringkat']; ?>
                <tr>
                    <td class="num"><span class="rank <?= $rk <= 3 ? 'rank-' . $rk : '' ?>"><?= $rk ?></span></td>
                    <td class="nowrap"><a href="bug_form.php?id=<?= $h['bug_id'] ?>"><?= e($h['kode']) ?></a></td>
                    <td><?= e($h['judul']) ?></td>
                    <td><?= label_status($h['status']) ?></td>
                    <td><?= label_prioritas($h['prioritas_asal']) ?></td>
                    <?php foreach ($bobotRun as $kid => $b): $nv = $nilaiBug[$h['bug_id']][$kid] ?? null; ?>
                        <td class="num" title="<?= e($nv['label'] ?? '') ?>"><?= $nv ? e((string) $nv['nilai']) : '–' ?></td>
                    <?php endforeach; ?>
                    <td class="num"><strong><?= angka((float) $h['skor']) ?></strong></td>
                    <td><div class="bar"><span style="width:<?= round((float) $h['skor'] / $skorMaks * 100, 1) ?>%"></span></div></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <details class="calc">
        <summary>Rincian perhitungan skor (bobot × nilai)</summary>
        <div class="table-wrap">
            <table class="matrix">
                <thead>
                <tr><th>Bug</th>
                    <?php foreach ($bobotRun as $b): ?><th><?= e($b['kode']) ?><br><span class="muted small">w = <?= angka($b['bobot']) ?></span></th><?php endforeach; ?>
                    <th>Skor</th></tr>
                </thead>
                <tbody>
                <?php foreach ($hasil as $h): ?>
                    <tr><td><strong><?= e($h['kode']) ?></strong></td>
                        <?php foreach ($bobotRun as $kid => $b): $nv = $nilaiBug[$h['bug_id']][$kid]['nilai'] ?? 0; ?>
                            <td class="mono small"><?= angka($b['bobot']) ?> × <?= e((string) $nv) ?> = <?= angka($b['bobot'] * $nv) ?></td>
                        <?php endforeach; ?>
                        <td class="mono"><strong><?= angka((float) $h['skor']) ?></strong></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </details>
</div>

<?php if ($validasi): ?>
<div class="card">
    <h2>Validasi terhadap Prioritas Asal</h2>
    <p class="small muted">Membandingkan hasil AHP dengan prioritas P0–P3 yang ditetapkan tim. Jika sejalan, rata-rata peringkat P0 paling kecil dan P3 paling besar.</p>
    <table style="max-width:640px">
        <thead><tr><th>Prioritas Asal</th><th class="num">Jumlah Bug</th><th class="num">Rata-rata Skor</th><th class="num">Rata-rata Peringkat</th></tr></thead>
        <tbody>
        <?php foreach ($validasi as $p => $v): ?>
            <tr>
                <td><?= label_prioritas($p) ?></td>
                <td class="num"><?= $v['n'] ?></td>
                <td class="num"><?= angka(array_sum($v['skor']) / $v['n']) ?></td>
                <td class="num"><?= angka(array_sum($v['peringkat']) / $v['n'], 2) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php if ($korelasi !== null): ?>
        <p style="margin-top:12px">Korelasi Pearson antara prioritas asal (P0 = 0 … P3 = 3) dan skor AHP:
            <strong class="mono"><?= angka($korelasi) ?></strong>
            <span class="small muted">(nilai negatif berarti P0 cenderung memiliki skor tinggi)</span></p>
    <?php endif; ?>
</div>
<?php endif; ?>
<?php endif; ?>

<?php if ($riwayat): ?>
<div class="card no-print">
    <h2>Riwayat Perhitungan</h2>
    <table>
        <thead><tr><th>#</th><th>Waktu</th><th>Cakupan</th><th class="num">Jumlah Bug</th><th class="num">CR</th><th>Oleh</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($riwayat as $r): ?>
            <tr>
                <td><?= (int) $r['id'] ?></td>
                <td><?= e(date('d/m/Y H:i', strtotime($r['created_at']))) ?></td>
                <td><?= $r['cakupan'] === 'BELUM' ? 'BELUM' : 'Semua' ?></td>
                <td class="num"><?= (int) $r['jumlah_bug'] ?></td>
                <td class="num"><?= angka((float) $r['cr']) ?></td>
                <td><?= e($r['oleh'] ?? '–') ?></td>
                <td><?= $run && (int) $r['id'] === (int) $run['id'] ? '<span class="muted small">ditampilkan</span>' : '<a href="?id=' . (int) $r['id'] . '">Lihat</a>' ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
