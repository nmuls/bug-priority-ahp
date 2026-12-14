<?php
require __DIR__ . '/includes/bootstrap.php';
wajib_login();

$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$kriteria = daftar_kriteria();

// skala per kriteria
$skala = [];
foreach (db()->query('SELECT * FROM skala ORDER BY nilai DESC') as $s) {
    $skala[$s['kriteria_id']][] = $s;
}

$bug = null;
$penilaian = [];
if ($id) {
    $stmt = db()->prepare('SELECT * FROM bug WHERE id = ?');
    $stmt->execute([$id]);
    $bug = $stmt->fetch();
    if (!$bug) {
        flash('error', 'Bug tidak ditemukan.');
        redirect('bug.php');
    }
    $stmt = db()->prepare('SELECT kriteria_id, skala_id FROM penilaian WHERE bug_id = ?');
    $stmt->execute([$id]);
    $penilaian = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    cek_post();
    $data = [
        'kode'           => strtoupper(trim($_POST['kode'] ?? '')),
        'judul'          => trim($_POST['judul'] ?? ''),
        'deskripsi'      => trim($_POST['deskripsi'] ?? ''),
        'lokasi'         => trim($_POST['lokasi'] ?? ''),
        'status'         => ($_POST['status'] ?? '') === 'SELESAI' ? 'SELESAI' : 'BELUM',
        'prioritas_asal' => in_array($_POST['prioritas_asal'] ?? '', ['P0', 'P1', 'P2', 'P3'], true) ? $_POST['prioritas_asal'] : null,
    ];
    $nilaiInput = $_POST['penilaian'] ?? [];

    $cek = db()->prepare('SELECT COUNT(*) FROM bug WHERE kode = ? AND id <> ?');
    $cek->execute([$data['kode'], $id]);

    // pastikan setiap skala yang dipilih memang milik kriterianya
    $penilaianBaru = [];
    foreach ($kriteria as $k) {
        $sid = (int) ($nilaiInput[$k['id']] ?? 0);
        $sah = array_filter($skala[$k['id']] ?? [], fn($s) => (int) $s['id'] === $sid);
        if ($sah) {
            $penilaianBaru[(int) $k['id']] = $sid;
        }
    }

    if ($data['kode'] === '' || $data['judul'] === '') {
        $error = 'Kode dan judul bug wajib diisi.';
    } elseif ((int) $cek->fetchColumn() > 0) {
        $error = "Kode {$data['kode']} sudah dipakai bug lain.";
    } elseif (count($penilaianBaru) < count($kriteria)) {
        $error = 'Beri penilaian untuk semua kriteria.';
    } else {
        $pdo = db();
        $pdo->beginTransaction();
        if ($id) {
            $stmt = $pdo->prepare('UPDATE bug SET kode=:kode, judul=:judul, deskripsi=:deskripsi, lokasi=:lokasi, status=:status, prioritas_asal=:prioritas_asal WHERE id=:id');
            $stmt->execute($data + ['id' => $id]);
            $pdo->prepare('DELETE FROM penilaian WHERE bug_id = ?')->execute([$id]);
        } else {
            $stmt = $pdo->prepare('INSERT INTO bug (kode, judul, deskripsi, lokasi, status, prioritas_asal) VALUES (:kode, :judul, :deskripsi, :lokasi, :status, :prioritas_asal)');
            $stmt->execute($data);
            $id = (int) $pdo->lastInsertId();
        }
        $stmt = $pdo->prepare('INSERT INTO penilaian (bug_id, kriteria_id, skala_id) VALUES (?, ?, ?)');
        foreach ($penilaianBaru as $kid => $sid) {
            $stmt->execute([$id, $kid, $sid]);
        }
        $pdo->commit();
        flash('success', "Bug {$data['kode']} disimpan. Jalankan ulang perhitungan agar peringkat diperbarui.");
        redirect('bug.php');
    }
    // tampilkan kembali isian yang sudah diketik
    $bug = $data + ['id' => $id];
    $penilaian = $penilaianBaru;
}

if (!$bug) {
    $nextId = (int) db()->query('SELECT COALESCE(MAX(id), 0) + 1 FROM bug')->fetchColumn();
    $bug = ['kode' => sprintf('B%03d', $nextId), 'status' => 'BELUM'];
    // isian awal dari menu Analisis Kode (tombol "Simpan sebagai bug")
    foreach (['judul', 'deskripsi', 'lokasi'] as $f) {
        if (isset($_GET[$f]) && is_string($_GET[$f])) {
            $bug[$f] = mb_substr(trim($_GET[$f]), 0, $f === 'deskripsi' ? 2000 : 255);
        }
    }
    if (isset($_GET['penilaian']) && is_array($_GET['penilaian'])) {
        foreach ($_GET['penilaian'] as $kid => $sid) {
            $penilaian[(int) $kid] = (int) $sid;
        }
    }
}

$judul = $id ? 'Ubah Bug ' . $bug['kode'] : 'Tambah Bug';
$menu = 'bug';
require __DIR__ . '/includes/header.php';
?>

<?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
<?php if (!$id && isset($_GET['judul']) && $_SERVER['REQUEST_METHOD'] !== 'POST'): ?>
    <div class="alert alert-info">Isian diambil dari hasil Analisis Kode. Periksa judul, deskripsi, dan nilai kriteria sebelum menyimpan.</div>
<?php endif; ?>

<form method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= $id ?>">

    <div class="card">
        <h2>Informasi Bug</h2>
        <div class="form-grid">
            <div class="field">
                <label for="kode">Kode</label>
                <input type="text" id="kode" name="kode" maxlength="10" required value="<?= e($bug['kode'] ?? '') ?>">
            </div>
            <div class="field">
                <label for="status">Status</label>
                <select id="status" name="status">
                    <option value="BELUM" <?= ($bug['status'] ?? '') === 'BELUM' ? 'selected' : '' ?>>BELUM diperbaiki</option>
                    <option value="SELESAI" <?= ($bug['status'] ?? '') === 'SELESAI' ? 'selected' : '' ?>>SELESAI</option>
                </select>
            </div>
            <div class="field">
                <label for="prioritas_asal">Prioritas Asal <span class="hint">(dari tim, untuk validasi)</span></label>
                <select id="prioritas_asal" name="prioritas_asal">
                    <option value="">–</option>
                    <?php foreach (['P0', 'P1', 'P2', 'P3'] as $p): ?>
                        <option <?= ($bug['prioritas_asal'] ?? '') === $p ? 'selected' : '' ?>><?= $p ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field full">
                <label for="judul">Judul Bug</label>
                <input type="text" id="judul" name="judul" maxlength="255" required value="<?= e($bug['judul'] ?? '') ?>">
            </div>
            <div class="field full">
                <label for="deskripsi">Deskripsi</label>
                <textarea id="deskripsi" name="deskripsi"><?= e($bug['deskripsi'] ?? '') ?></textarea>
            </div>
            <div class="field full">
                <label for="lokasi">Lokasi <span class="hint">(modul / file)</span></label>
                <input type="text" id="lokasi" name="lokasi" maxlength="255" value="<?= e($bug['lokasi'] ?? '') ?>">
            </div>
        </div>
    </div>

    <div class="card">
        <h2>Penilaian Kriteria</h2>
        <div class="form-grid">
            <?php foreach ($kriteria as $k): ?>
                <div class="field">
                    <label for="k<?= $k['id'] ?>"><?= e($k['kode'] . ' ' . $k['nama']) ?></label>
                    <select id="k<?= $k['id'] ?>" name="penilaian[<?= $k['id'] ?>]" required>
                        <option value="">Pilih…</option>
                        <?php foreach ($skala[$k['id']] ?? [] as $s): ?>
                            <option value="<?= $s['id'] ?>" <?= (int) ($penilaian[$k['id']] ?? 0) === (int) $s['id'] ? 'selected' : '' ?>>
                                <?= e($s['label']) ?> (<?= e((string) (float) $s['nilai']) ?>)<?= $s['keterangan'] ? ' – ' . e($s['keterangan']) : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (empty($skala[$k['id']])): ?>
                        <span class="hint">Belum ada skala. <a href="skala.php?kriteria=<?= $k['id'] ?>">Tambah skala</a>.</span>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="actions">
        <button class="btn" type="submit">Simpan</button>
        <a class="btn btn-outline" href="bug.php">Batal</a>
    </div>
</form>

<?php require __DIR__ . '/includes/footer.php'; ?>
