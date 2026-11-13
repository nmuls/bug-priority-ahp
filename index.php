<?php
require __DIR__ . '/includes/bootstrap.php';
wajib_login();

$jumlahBug = db()->query('SELECT status, COUNT(*) FROM bug GROUP BY status')->fetchAll(PDO::FETCH_KEY_PAIR);
$jumlahSkala = (int) db()->query('SELECT COUNT(DISTINCT kriteria_id) FROM skala')->fetchColumn();
$bugBelumDinilai = (int) db()->query('SELECT COUNT(*) FROM bug b WHERE (SELECT COUNT(*) FROM penilaian p WHERE p.bug_id = b.id) < (SELECT COUNT(*) FROM kriteria)')->fetchColumn();
$bobot = bobot_kriteria_saat_ini();
$ahp = $bobot['ahp'];
$nKriteria = count($bobot['kriteria']);
$run = perhitungan_terakhir();

$teratas = [];
if ($run) {
    $stmt = db()->prepare('SELECT h.peringkat, h.skor, b.id, b.kode, b.judul, b.prioritas_asal FROM hasil_perhitungan h
                           JOIN bug b ON b.id = h.bug_id WHERE h.perhitungan_id = ? ORDER BY h.peringkat LIMIT 5');
    $stmt->execute([$run['id']]);
    $teratas = $stmt->fetchAll();
}

$bobotValid = $ahp && $bobot['lengkap'] && $ahp['konsisten'] && $nKriteria >= 2;
$langkah = [
    ['Tentukan kriteria', 'kriteria.php', $nKriteria >= 2],
    ['Atur skala penilaian tiap kriteria', 'skala.php', $nKriteria > 0 && $jumlahSkala === $nKriteria],
    ['Isi perbandingan berpasangan (CR ≤ 0,10)', 'perbandingan.php', $bobotValid],
    ['Input data bug dan penilaiannya', 'bug.php', array_sum($jumlahBug) > 0 && $bugBelumDinilai === 0],
    ['Hitung dan lihat peringkat prioritas', 'hasil.php', (bool) $run],
];

$judul = 'Dashboard';
$menu = 'dashboard';
require __DIR__ . '/includes/header.php';
?>

<div class="grid grid-4" style="margin-bottom:18px">
    <div class="stat"><div class="label">Bug belum diperbaiki</div><div class="value"><?= (int) ($jumlahBug['BELUM'] ?? 0) ?></div><div class="sub">dari <?= array_sum($jumlahBug) ?> bug tercatat</div></div>
    <div class="stat"><div class="label">Bug selesai</div><div class="value"><?= (int) ($jumlahBug['SELESAI'] ?? 0) ?></div><div class="sub">&nbsp;</div></div>
    <div class="stat"><div class="label">Kriteria</div><div class="value"><?= $nKriteria ?></div><div class="sub"><?= e(implode(', ', array_column($bobot['kriteria'], 'nama'))) ?></div></div>
    <div class="stat">
        <div class="label">Consistency Ratio</div>
        <div class="value mono"><?= $ahp ? angka($ahp['cr']) : '–' ?></div>
        <div class="sub"><?= $bobotValid ? '<span class="badge badge-ok">Konsisten</span>' : '<span class="badge badge-bad">Belum valid</span>' ?></div>
    </div>
</div>

<div class="grid grid-2">
    <div class="card">
        <h2>Alur Penggunaan</h2>
        <ol class="steps">
            <?php foreach ($langkah as [$teks, $href, $selesai]): ?>
                <li class="<?= $selesai ? 'done' : '' ?>"><a href="<?= $href ?>"><?= e($teks) ?></a></li>
            <?php endforeach; ?>
        </ol>
        <?php if ($bugBelumDinilai): ?>
            <p class="small muted"><?= $bugBelumDinilai ?> bug belum dinilai pada semua kriteria.</p>
        <?php endif; ?>
    </div>

    <div class="card">
        <h2>Bobot Kriteria Saat Ini</h2>
        <?php if ($ahp): $maks = max($ahp['bobot']); ?>
            <table>
                <tbody>
                <?php foreach ($bobot['kriteria'] as $i => $k): ?>
                    <tr>
                        <td><strong><?= e($k['kode']) ?></strong> <?= e($k['nama']) ?></td>
                        <td class="num"><?= angka($ahp['bobot'][$i]) ?></td>
                        <td style="width:45%"><div class="bar"><span style="width:<?= round($ahp['bobot'][$i] / $maks * 100, 1) ?>%"></span></div></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p class="muted">Belum ada kriteria.</p>
        <?php endif; ?>
    </div>
</div>

<div class="card">
    <div class="card-head">
        <h2>5 Prioritas Teratas</h2>
        <?php if ($run): ?><span class="small muted">Perhitungan #<?= (int) $run['id'] ?>, <?= e(date('d/m/Y H:i', strtotime($run['created_at']))) ?></span><?php endif; ?>
    </div>
    <?php if ($teratas): ?>
        <table>
            <thead><tr><th class="num">Peringkat</th><th>Kode</th><th>Bug</th><th>Prioritas Asal</th><th class="num">Skor</th></tr></thead>
            <tbody>
            <?php foreach ($teratas as $t): $rk = (int) $t['peringkat']; ?>
                <tr>
                    <td class="num"><span class="rank <?= $rk <= 3 ? 'rank-' . $rk : '' ?>"><?= $rk ?></span></td>
                    <td><a href="bug_form.php?id=<?= $t['id'] ?>"><?= e($t['kode']) ?></a></td>
                    <td><?= e($t['judul']) ?></td>
                    <td><?= label_prioritas($t['prioritas_asal']) ?></td>
                    <td class="num"><strong><?= angka((float) $t['skor']) ?></strong></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <p style="margin-top:12px"><a href="hasil.php">Lihat peringkat lengkap →</a></p>
    <?php else: ?>
        <p class="muted">Belum ada perhitungan. <a href="hasil.php">Hitung prioritas sekarang</a>.</p>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
