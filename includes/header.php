<?php
/** @var string $judul  judul halaman */
/** @var string $menu   kunci menu aktif */
$user = user_login();
$menuItems = [
    'dashboard'    => ['index.php', 'Dashboard'],
    'bug'          => ['bug.php', 'Data Bug'],
    'kriteria'     => ['kriteria.php', 'Kriteria'],
    'skala'        => ['skala.php', 'Skala Penilaian'],
    'perbandingan' => ['perbandingan.php', 'Perbandingan Kriteria'],
    'hasil'        => ['hasil.php', 'Hasil Prioritas'],
    'analisis'     => ['analisis.php', 'Analisis Kode'],
];
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($judul) ?> · SPK Prioritas Bug</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<div class="layout">
    <aside class="sidebar">
        <div class="brand">
            <strong>SPK Prioritas Bug</strong>
            <span>Metode AHP</span>
        </div>
        <nav>
            <?php foreach ($menuItems as $key => [$href, $label]): ?>
                <a href="<?= $href ?>" class="<?= $menu === $key ? 'active' : '' ?>"><?= e($label) ?></a>
            <?php endforeach; ?>
        </nav>
        <div class="sidebar-user">
            <span><?= e($user['nama'] ?? '') ?></span>
            <a href="logout.php">Keluar</a>
        </div>
    </aside>
    <main class="content">
        <header class="page-header">
            <h1><?= e($judul) ?></h1>
        </header>
        <?php foreach (ambil_flash() as $f): ?>
            <div class="alert alert-<?= e($f['tipe']) ?>"><?= e($f['pesan']) ?></div>
        <?php endforeach; ?>
