<?php
require __DIR__ . '/includes/bootstrap.php';
wajib_login();

$kriteria = daftar_kriteria();
$kriteriaId = (int) ($_GET['kriteria'] ?? $_POST['kriteria_id'] ?? ($kriteria[0]['id'] ?? 0));
$aktif = null;
foreach ($kriteria as $k) {
    if ((int) $k['id'] === $kriteriaId) {
        $aktif = $k;
    }
}
$kembali = 'skala.php?kriteria=' . $kriteriaId;
$aksi = $_POST['aksi'] ?? '';

if ($aksi === 'simpan' && $aktif) {
    cek_post();
    $id = (int) ($_POST['id'] ?? 0);
    $label = trim($_POST['label'] ?? '');
    $nilai = $_POST['nilai'] ?? '';
    $keterangan = trim($_POST['keterangan'] ?? '');

    if ($label === '' || !is_numeric($nilai) || (float) $nilai <= 0) {
        flash('error', 'Label wajib diisi dan nilai harus angka lebih dari 0.');
        redirect($kembali . ($id ? '&edit=' . $id : ''));
    }
    try {
        if ($id) {
            $stmt = db()->prepare('UPDATE skala SET label=?, nilai=?, keterangan=? WHERE id=? AND kriteria_id=?');
            $stmt->execute([$label, $nilai, $keterangan, $id, $kriteriaId]);
            flash('success', 'Skala diperbarui. Jalankan ulang perhitungan agar hasil prioritas mengikuti nilai baru.');
        } else {
            $stmt = db()->prepare('INSERT INTO skala (kriteria_id, label, nilai, keterangan) VALUES (?, ?, ?, ?)');
            $stmt->execute([$kriteriaId, $label, $nilai, $keterangan]);
            flash('success', 'Skala ditambahkan.');
        }
    } catch (PDOException $e) {
        flash('error', "Label \"$label\" sudah ada pada kriteria ini.");
    }
    redirect($kembali);
}

if ($aksi === 'hapus') {
    cek_post();
    try {
        $stmt = db()->prepare('DELETE FROM skala WHERE id = ?');
        $stmt->execute([(int) $_POST['id']]);
        flash('success', 'Skala dihapus.');
    } catch (PDOException $e) {
        flash('error', 'Skala ini masih dipakai pada penilaian bug, sehingga tidak bisa dihapus. Ubah dulu penilaian bug yang memakainya.');
    }
    redirect($kembali);
}

$skala = [];
$edit = null;
if ($aktif) {
    $stmt = db()->prepare('SELECT s.*, (SELECT COUNT(*) FROM penilaian p WHERE p.skala_id = s.id) AS dipakai
                           FROM skala s WHERE kriteria_id = ? ORDER BY nilai DESC');
    $stmt->execute([$kriteriaId]);
    $skala = $stmt->fetchAll();
    foreach ($skala as $s) {
        if ((int) $s['id'] === (int) ($_GET['edit'] ?? 0)) {
            $edit = $s;
        }
    }
}

$judul = 'Skala Penilaian';
$menu = 'skala';
require __DIR__ . '/includes/header.php';
?>

<p class="muted">Skala mengubah penilaian teks (mis. <em>Kritis</em>, <em>Rendah</em>) menjadi angka yang dikalikan dengan bobot kriteria.
    Untuk kriteria yang makin besar makin <em>tidak</em> diprioritaskan (seperti Effort to Fix), beri nilai terbalik: usaha kecil bernilai besar.</p>

<div class="tabs">
    <?php foreach ($kriteria as $k): ?>
        <a href="?kriteria=<?= $k['id'] ?>" class="<?= (int) $k['id'] === $kriteriaId ? 'active' : '' ?>"><?= e($k['kode'] . ' ' . $k['nama']) ?></a>
    <?php endforeach; ?>
</div>

<?php if (!$aktif): ?>
    <div class="alert alert-info">Tambahkan kriteria terlebih dahulu di menu <a href="kriteria.php">Kriteria</a>.</div>
<?php else: ?>
<div class="grid grid-2">
    <div class="card">
        <h2>Skala <?= e($aktif['nama']) ?></h2>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Label</th><th class="num">Nilai</th><th>Keterangan</th><th class="num">Dipakai</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($skala as $s): ?>
                    <tr>
                        <td><strong><?= e($s['label']) ?></strong></td>
                        <td class="num"><?= e((string) (float) $s['nilai']) ?></td>
                        <td class="small"><?= e($s['keterangan']) ?></td>
                        <td class="num"><?= (int) $s['dipakai'] ?> bug</td>
                        <td>
                            <div class="actions">
                                <a class="btn btn-outline btn-sm" href="<?= $kembali ?>&edit=<?= $s['id'] ?>">Ubah</a>
                                <form method="post" data-confirm="Hapus skala <?= e($s['label']) ?>?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="aksi" value="hapus">
                                    <input type="hidden" name="kriteria_id" value="<?= $kriteriaId ?>">
                                    <input type="hidden" name="id" value="<?= $s['id'] ?>">
                                    <button class="btn btn-danger btn-sm">Hapus</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$skala): ?>
                    <tr><td colspan="5" class="muted">Belum ada skala untuk kriteria ini.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <h2><?= $edit ? 'Ubah Skala' : 'Tambah Skala' ?></h2>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="simpan">
            <input type="hidden" name="kriteria_id" value="<?= $kriteriaId ?>">
            <input type="hidden" name="id" value="<?= (int) ($edit['id'] ?? 0) ?>">
            <div class="form-grid">
                <div class="field">
                    <label for="label">Label</label>
                    <input type="text" id="label" name="label" maxlength="50" required value="<?= e($edit['label'] ?? '') ?>">
                </div>
                <div class="field">
                    <label for="nilai">Nilai</label>
                    <input type="number" id="nilai" name="nilai" min="0.01" step="0.01" required value="<?= e(isset($edit['nilai']) ? (string) (float) $edit['nilai'] : '') ?>">
                </div>
                <div class="field full">
                    <label for="keterangan">Keterangan</label>
                    <textarea id="keterangan" name="keterangan"><?= e($edit['keterangan'] ?? '') ?></textarea>
                </div>
            </div>
            <div class="actions" style="margin-top:14px">
                <button class="btn" type="submit">Simpan</button>
                <?php if ($edit): ?><a class="btn btn-outline" href="<?= $kembali ?>">Batal</a><?php endif; ?>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
