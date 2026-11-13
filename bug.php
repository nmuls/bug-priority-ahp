<?php
require __DIR__ . '/includes/bootstrap.php';
wajib_login();

if (($_POST['aksi'] ?? '') === 'hapus') {
    cek_post();
    $stmt = db()->prepare('DELETE FROM bug WHERE id = ?');
    $stmt->execute([(int) $_POST['id']]);
    flash('success', 'Bug dihapus.');
    redirect('bug.php');
}

$status = $_GET['status'] ?? 'BELUM';
$q = trim($_GET['q'] ?? '');

$where = [];
$params = [];
if (in_array($status, ['BELUM', 'SELESAI'], true)) {
    $where[] = 'b.status = ?';
    $params[] = $status;
}
if ($q !== '') {
    $where[] = '(b.judul LIKE ? OR b.kode LIKE ? OR b.deskripsi LIKE ?)';
    array_push($params, "%$q%", "%$q%", "%$q%");
}
$sql = 'SELECT b.* FROM bug b' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY b.id';
$stmt = db()->prepare($sql);
$stmt->execute($params);
$bugs = $stmt->fetchAll();

$kriteria = daftar_kriteria();
// penilaian[bug_id][kriteria_id] = label
$penilaian = [];
foreach (db()->query('SELECT p.bug_id, p.kriteria_id, s.label, s.nilai FROM penilaian p JOIN skala s ON s.id = p.skala_id') as $r) {
    $penilaian[$r['bug_id']][$r['kriteria_id']] = $r;
}
$jumlah = db()->query("SELECT status, COUNT(*) FROM bug GROUP BY status")->fetchAll(PDO::FETCH_KEY_PAIR);

$judul = 'Data Bug';
$menu = 'bug';
require __DIR__ . '/includes/header.php';
?>

<div class="card">
    <div class="card-head">
        <form class="toolbar" method="get">
            <div class="field">
                <label for="status">Status</label>
                <select id="status" name="status" onchange="this.form.submit()">
                    <option value="BELUM" <?= $status === 'BELUM' ? 'selected' : '' ?>>Belum diperbaiki (<?= (int) ($jumlah['BELUM'] ?? 0) ?>)</option>
                    <option value="SELESAI" <?= $status === 'SELESAI' ? 'selected' : '' ?>>Selesai (<?= (int) ($jumlah['SELESAI'] ?? 0) ?>)</option>
                    <option value="SEMUA" <?= $status === 'SEMUA' ? 'selected' : '' ?>>Semua (<?= array_sum($jumlah) ?>)</option>
                </select>
            </div>
            <div class="field">
                <label for="q">Cari</label>
                <input type="text" id="q" name="q" value="<?= e($q) ?>" placeholder="Kode atau judul bug">
            </div>
            <button class="btn btn-outline" type="submit">Terapkan</button>
        </form>
        <a class="btn" href="bug_form.php">+ Tambah Bug</a>
    </div>

    <div class="table-wrap">
        <table>
            <thead>
            <tr>
                <th>Kode</th><th>Bug</th><th>Status</th><th>Prioritas Asal</th>
                <?php foreach ($kriteria as $k): ?><th title="<?= e($k['nama']) ?>"><?= e($k['nama']) ?></th><?php endforeach; ?>
                <th></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($bugs as $b): ?>
                <tr>
                    <td class="nowrap"><strong><?= e($b['kode']) ?></strong></td>
                    <td><?= e($b['judul']) ?></td>
                    <td><?= label_status($b['status']) ?></td>
                    <td><?= label_prioritas($b['prioritas_asal']) ?></td>
                    <?php foreach ($kriteria as $k): $p = $penilaian[$b['id']][$k['id']] ?? null; ?>
                        <td class="nowrap"><?= $p ? e($p['label']) . ' <span class="muted small">(' . e((string) (float) $p['nilai']) . ')</span>'
                                : '<span class="badge badge-bad">belum</span>' ?></td>
                    <?php endforeach; ?>
                    <td>
                        <div class="actions">
                            <a class="btn btn-outline btn-sm" href="bug_form.php?id=<?= $b['id'] ?>">Ubah</a>
                            <form method="post" data-confirm="Hapus bug <?= e($b['kode']) ?>?">
                                <?= csrf_field() ?>
                                <input type="hidden" name="aksi" value="hapus">
                                <input type="hidden" name="id" value="<?= $b['id'] ?>">
                                <button class="btn btn-danger btn-sm">Hapus</button>
                            </form>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$bugs): ?>
                <tr><td colspan="<?= 5 + count($kriteria) ?>" class="muted">Tidak ada bug yang cocok.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
    <p class="small muted" style="margin-top:10px"><?= count($bugs) ?> bug ditampilkan.</p>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
