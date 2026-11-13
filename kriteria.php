<?php
require __DIR__ . '/includes/bootstrap.php';
wajib_login();

$aksi = $_POST['aksi'] ?? '';

if ($aksi === 'simpan') {
    cek_post();
    $id = (int) ($_POST['id'] ?? 0);
    $data = [
        'kode'      => strtoupper(trim($_POST['kode'] ?? '')),
        'nama'      => trim($_POST['nama'] ?? ''),
        'definisi'  => trim($_POST['definisi'] ?? ''),
        'indikator' => trim($_POST['indikator'] ?? ''),
        'urutan'    => (int) ($_POST['urutan'] ?? 0),
    ];

    $jumlah = (int) db()->query('SELECT COUNT(*) FROM kriteria')->fetchColumn();
    $cek = db()->prepare('SELECT COUNT(*) FROM kriteria WHERE kode = ? AND id <> ?');
    $cek->execute([$data['kode'], $id]);

    if ($data['kode'] === '' || $data['nama'] === '') {
        flash('error', 'Kode dan nama kriteria wajib diisi.');
    } elseif ((int) $cek->fetchColumn() > 0) {
        flash('error', "Kode {$data['kode']} sudah dipakai kriteria lain.");
    } elseif (!$id && $jumlah >= AHP_MAX_KRITERIA) {
        flash('error', 'Maksimal ' . AHP_MAX_KRITERIA . ' kriteria (batas tabel Random Index).');
    } elseif ($id) {
        $stmt = db()->prepare('UPDATE kriteria SET kode=:kode, nama=:nama, definisi=:definisi, indikator=:indikator, urutan=:urutan WHERE id=:id');
        $stmt->execute($data + ['id' => $id]);
        flash('success', 'Kriteria diperbarui.');
        redirect('kriteria.php');
    } else {
        if ($data['urutan'] <= 0) {
            $data['urutan'] = (int) db()->query('SELECT COALESCE(MAX(urutan), 0) + 1 FROM kriteria')->fetchColumn();
        }
        $stmt = db()->prepare('INSERT INTO kriteria (kode, nama, definisi, indikator, urutan) VALUES (:kode, :nama, :definisi, :indikator, :urutan)');
        $stmt->execute($data);
        flash('success', 'Kriteria ditambahkan. Lengkapi skala penilaian, perbandingan kriteria, dan penilaian setiap bug untuk kriteria ini.');
        redirect('kriteria.php');
    }
    redirect('kriteria.php' . ($id ? '?edit=' . $id : ''));
}

if ($aksi === 'hapus') {
    cek_post();
    $stmt = db()->prepare('DELETE FROM kriteria WHERE id = ?');
    $stmt->execute([(int) $_POST['id']]);
    flash('success', 'Kriteria dihapus beserta skala, perbandingan, dan penilaiannya. Periksa kembali perbandingan kriteria.');
    redirect('kriteria.php');
}

$edit = null;
if (isset($_GET['edit'])) {
    $stmt = db()->prepare('SELECT * FROM kriteria WHERE id = ?');
    $stmt->execute([(int) $_GET['edit']]);
    $edit = $stmt->fetch() ?: null;
}

$bobot = bobot_kriteria_saat_ini();
$jumlahSkala = db()->query('SELECT kriteria_id, COUNT(*) n FROM skala GROUP BY kriteria_id')->fetchAll(PDO::FETCH_KEY_PAIR);

$judul = 'Kriteria';
$menu = 'kriteria';
require __DIR__ . '/includes/header.php';
?>

<div class="card">
    <div class="card-head">
        <h2>Daftar Kriteria</h2>
        <a class="btn btn-outline btn-sm" href="perbandingan.php">Atur bobot (perbandingan berpasangan)</a>
    </div>
    <div class="table-wrap">
        <table>
            <thead>
            <tr>
                <th>Kode</th><th>Kriteria</th><th>Definisi</th><th>Indikator Penilaian</th>
                <th class="num">Skala</th><th class="num">Bobot</th><th></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($bobot['kriteria'] as $i => $k): ?>
                <tr>
                    <td><strong><?= e($k['kode']) ?></strong></td>
                    <td><?= e($k['nama']) ?></td>
                    <td class="small"><?= e($k['definisi']) ?></td>
                    <td class="small"><?= e($k['indikator']) ?></td>
                    <td class="num"><a href="skala.php?kriteria=<?= $k['id'] ?>"><?= (int) ($jumlahSkala[$k['id']] ?? 0) ?></a></td>
                    <td class="num"><?= angka($bobot['ahp']['bobot'][$i]) ?></td>
                    <td>
                        <div class="actions">
                            <a class="btn btn-outline btn-sm" href="?edit=<?= $k['id'] ?>">Ubah</a>
                            <form method="post" data-confirm="Hapus kriteria <?= e($k['nama']) ?>? Skala, perbandingan, dan penilaian bug pada kriteria ini ikut terhapus.">
                                <?= csrf_field() ?>
                                <input type="hidden" name="aksi" value="hapus">
                                <input type="hidden" name="id" value="<?= $k['id'] ?>">
                                <button class="btn btn-danger btn-sm">Hapus</button>
                            </form>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$bobot['kriteria']): ?>
                <tr><td colspan="7" class="muted">Belum ada kriteria.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php if ($bobot['ahp']): ?>
        <p class="small muted" style="margin-top:10px">
            Bobot dihitung dari perbandingan berpasangan saat ini. CR = <?= angka($bobot['ahp']['cr']) ?>
            <?= $bobot['ahp']['konsisten'] && $bobot['lengkap'] ? '(konsisten)' : '<strong>(belum valid, periksa menu Perbandingan Kriteria)</strong>' ?>
        </p>
    <?php endif; ?>
</div>

<div class="card">
    <h2><?= $edit ? 'Ubah Kriteria ' . e($edit['kode']) : 'Tambah Kriteria' ?></h2>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="aksi" value="simpan">
        <input type="hidden" name="id" value="<?= (int) ($edit['id'] ?? 0) ?>">
        <div class="form-grid">
            <div class="field">
                <label for="kode">Kode</label>
                <input type="text" id="kode" name="kode" maxlength="10" required value="<?= e($edit['kode'] ?? '') ?>" placeholder="C5">
            </div>
            <div class="field">
                <label for="nama">Nama Kriteria</label>
                <input type="text" id="nama" name="nama" maxlength="100" required value="<?= e($edit['nama'] ?? '') ?>">
            </div>
            <div class="field">
                <label for="urutan">Urutan <span class="hint">(kosongkan untuk otomatis)</span></label>
                <input type="number" id="urutan" name="urutan" min="0" value="<?= e((string) ($edit['urutan'] ?? '')) ?>">
            </div>
            <div class="field full">
                <label for="definisi">Definisi</label>
                <textarea id="definisi" name="definisi"><?= e($edit['definisi'] ?? '') ?></textarea>
            </div>
            <div class="field full">
                <label for="indikator">Indikator Penilaian</label>
                <input type="text" id="indikator" name="indikator" value="<?= e($edit['indikator'] ?? '') ?>">
            </div>
        </div>
        <div class="actions" style="margin-top:14px">
            <button class="btn" type="submit">Simpan</button>
            <?php if ($edit): ?><a class="btn btn-outline" href="kriteria.php">Batal</a><?php endif; ?>
        </div>
    </form>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
