<?php
/**
 * Dimuat di awal setiap halaman: sesi, koneksi database, dan fungsi bantu.
 */

session_start();

require_once __DIR__ . '/ahp.php';

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $c = require __DIR__ . '/../config/database.php';
        $dsn = "mysql:host={$c['host']};port={$c['port']};dbname={$c['name']};charset=utf8mb4";
        try {
            $pdo = new PDO($dsn, $c['user'], $c['pass'], [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        } catch (PDOException $e) {
            http_response_code(500);
            echo '<!doctype html><meta charset="utf-8"><title>Database tidak tersambung</title>'
                . '<div style="font-family:sans-serif;max-width:640px;margin:60px auto;padding:0 16px">'
                . '<h2>Database tidak tersambung</h2>'
                . '<p>Pastikan MySQL di XAMPP sudah berjalan dan file <code>database/schema.sql</code> '
                . 'serta <code>database/seed.sql</code> sudah diimpor. Periksa juga <code>config/database.php</code>.</p>'
                . '<p style="color:#888">' . e($e->getMessage()) . '</p></div>';
            exit;
        }
    }
    return $pdo;
}

// ---------- Fungsi bantu umum ----------

function e(?string $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

function angka(float $n, int $desimal = 4): string
{
    return number_format($n, $desimal, ',', '.');
}

function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

function flash(string $tipe, string $pesan): void
{
    $_SESSION['flash'][] = ['tipe' => $tipe, 'pesan' => $pesan];
}

function ambil_flash(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

/** Hentikan request POST yang tidak membawa token CSRF yang benar. */
function cek_post(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !hash_equals(csrf_token(), (string) ($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        exit('Permintaan tidak valid. Muat ulang halaman lalu coba lagi.');
    }
}

// ---------- Autentikasi ----------

function user_login(): ?array
{
    return $_SESSION['user'] ?? null;
}

function wajib_login(): void
{
    if (!user_login()) {
        redirect('login.php');
    }
}

// ---------- Akses data AHP ----------

function daftar_kriteria(): array
{
    return db()->query('SELECT * FROM kriteria ORDER BY urutan, id')->fetchAll();
}

/** @return array [kriteria_a_id][kriteria_b_id] => nilai */
function daftar_perbandingan(): array
{
    $hasil = [];
    foreach (db()->query('SELECT * FROM perbandingan_kriteria') as $r) {
        $hasil[(int) $r['kriteria_a_id']][(int) $r['kriteria_b_id']] = (int) $r['nilai'];
    }
    return $hasil;
}

/**
 * Bobot kriteria saat ini, dihitung dari perbandingan berpasangan yang tersimpan.
 * @return array{kriteria: array, ahp: ?array, lengkap: bool}
 */
function bobot_kriteria_saat_ini(): array
{
    $kriteria = daftar_kriteria();
    if (!$kriteria) {
        return ['kriteria' => [], 'ahp' => null, 'lengkap' => false];
    }
    $ids = array_map(fn($k) => (int) $k['id'], $kriteria);
    $susun = ahp_susun_matriks($ids, daftar_perbandingan());
    return [
        'kriteria' => $kriteria,
        'ahp'      => ahp_hitung($susun['matriks']),
        'lengkap'  => $susun['lengkap'],
    ];
}

/** Perhitungan terakhir (header), atau null bila belum pernah dihitung. */
function perhitungan_terakhir(): ?array
{
    $r = db()->query('SELECT * FROM perhitungan ORDER BY id DESC LIMIT 1')->fetch();
    return $r ?: null;
}

function label_prioritas(?string $p): string
{
    return $p ? '<span class="badge badge-' . strtolower($p) . '">' . e($p) . '</span>' : '<span class="muted">–</span>';
}

function label_status(string $s): string
{
    return '<span class="badge ' . ($s === 'BELUM' ? 'badge-open' : 'badge-done') . '">' . e($s) . '</span>';
}
