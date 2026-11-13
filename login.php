<?php
require __DIR__ . '/includes/bootstrap.php';

if (user_login()) {
    redirect('index.php');
}

// Bila belum ada akun sama sekali, halaman ini dipakai untuk membuat akun admin pertama.
$adaUser = (int) db()->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0;
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    cek_post();
    $username = trim($_POST['username'] ?? '');
    $password = (string) ($_POST['password'] ?? '');

    if (!$adaUser) {
        $nama = trim($_POST['nama'] ?? '');
        if ($nama === '' || !preg_match('/^[A-Za-z0-9_.]{3,50}$/', $username) || strlen($password) < 6) {
            $error = 'Isi nama, username (3-50 huruf/angka), dan password minimal 6 karakter.';
        } else {
            $stmt = db()->prepare('INSERT INTO users (username, nama, password_hash) VALUES (?, ?, ?)');
            $stmt->execute([$username, $nama, password_hash($password, PASSWORD_DEFAULT)]);
            flash('success', 'Akun admin berhasil dibuat. Silakan masuk.');
            redirect('login.php');
        }
    } else {
        $stmt = db()->prepare('SELECT * FROM users WHERE username = ?');
        $stmt->execute([$username]);
        $u = $stmt->fetch();
        if ($u && password_verify($password, $u['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['user'] = ['id' => (int) $u['id'], 'username' => $u['username'], 'nama' => $u['nama']];
            redirect('index.php');
        }
        $error = 'Username atau password salah.';
    }
}
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Masuk · SPK Prioritas Bug</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<div class="login-page">
    <div class="login-box card">
        <h1>SPK Prioritas Perbaikan Bug</h1>
        <p class="muted">Metode Analytical Hierarchy Process (AHP)</p>

        <?php foreach (ambil_flash() as $f): ?>
            <div class="alert alert-<?= e($f['tipe']) ?>"><?= e($f['pesan']) ?></div>
        <?php endforeach; ?>
        <?php if ($error): ?>
            <div class="alert alert-error"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="post">
            <?= csrf_field() ?>
            <?php if (!$adaUser): ?>
                <div class="alert alert-info">Belum ada akun. Buat akun admin pertama.</div>
                <div class="field">
                    <label for="nama">Nama</label>
                    <input type="text" id="nama" name="nama" required value="<?= e($_POST['nama'] ?? '') ?>">
                </div>
            <?php endif; ?>
            <div class="field">
                <label for="username">Username</label>
                <input type="text" id="username" name="username" required autofocus value="<?= e($_POST['username'] ?? '') ?>">
            </div>
            <div class="field">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" required>
            </div>
            <button class="btn" type="submit"><?= $adaUser ? 'Masuk' : 'Buat Akun' ?></button>
        </form>
    </div>
</div>
</body>
</html>
