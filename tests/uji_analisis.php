<?php
/**
 * Uji fungsi Analisis Kode (tanpa database) memakai potongan kode Go buatan sendiri.
 * Jalankan: php tests/uji_analisis.php
 */

require __DIR__ . '/../includes/analisis.php';

$gagal = 0;
function periksa(string $nama, bool $ok): void
{
    global $gagal;
    if (!$ok) {
        $gagal++;
    }
    printf("[%s] %s\n", $ok ? 'OK  ' : 'GAGAL', $nama);
}

$kode = <<<'GO'
package contoh

func (s *Server) cekToken(r *http.Request) bool {
	token := r.Header.Get("X-Token")
	return subtle.ConstantTimeCompare([]byte(token), s.token) == 1
}

func (s *Server) muat(ctx context.Context, ids []int) []Item {
	var hasil []Item
	for _, id := range ids {
		item, err := s.repo.Ambil(ctx, id)
		if err != nil {
			continue
		}
		hasil = append(hasil, item)
	}
	jumlah, _ := s.repo.Hitung(ctx)
	_ = s.cache.Simpan(context.Background(), jumlah)
	_ = s.conn.Close()
	// TODO: tambahkan log
	return hasil
}

func (s *Server) cekAman(r *http.Request) bool {
	if len(s.token) == 0 {
		return false
	}
	return subtle.ConstantTimeCompare([]byte(r.Header.Get("X-Token")), s.token) == 1
}
GO;

$baris = analisis_baris($kode);
periksa('baris diberi nomor mulai 1', $baris[1] === 'package contoh' && count($baris) === 29);

// ---------- Lapis 2: pola ----------
$pola = analisis_pola($baris);
$per = [];
foreach ($pola as $p) {
    $per[$p['aturan']][] = $p['awal'] . '-' . $p['akhir'];
}
periksa('secret tanpa cek kosong (baris 5)', ($per['secret-kosong'] ?? []) === ['5-5']);
periksa('error ditelan continue (baris 12-14)', ($per['error-ditelan-loop'] ?? []) === ['12-14']);
periksa('error diabaikan (baris 17 dan 18)', ($per['error-diabaikan'] ?? []) === ['17-17', '18-18']);
periksa('_ = x.Close() tidak dihitung', !in_array('19-19', $per['error-diabaikan'] ?? [], true));
periksa('context.Background() di fungsi ber-ctx (baris 18)', ($per['context-background'] ?? []) === ['18-18']);
periksa('penanda TODO (baris 20)', ($per['penanda-todo'] ?? []) === ['20-20']);
periksa('for _, id := range tidak dianggap error diabaikan', !in_array('10-10', $per['error-diabaikan'] ?? [], true));
periksa('semua aturan punya usulan 4 kriteria', count(array_filter(analisis_aturan(), fn($a) => count($a['nilai']) === 4)) === count(analisis_aturan()));

// ---------- Lapis 1: pencocokan bug terdaftar ----------
$lokasi = [
    // penanda cocok walau indentasi berbeda dan baris bergeser 2
    ['bug_id' => 1, 'berkas' => 'server/contoh.go', 'baris_awal' => 10, 'baris_akhir' => 12, 'potongan' => 'item, err := s.repo.Ambil(ctx, id)'],
    // penanda tidak ada, nama berkas sama -> tidak ditemukan
    ['bug_id' => 2, 'berkas' => 'contoh.go', 'baris_awal' => 3, 'baris_akhir' => 3, 'potongan' => 'panic("tidak ada")'],
    // berkas lain dan penanda tidak ada -> diabaikan
    ['bug_id' => 3, 'berkas' => 'lain.go', 'baris_awal' => 1, 'baris_akhir' => 1, 'potongan' => 'os.Exit(1)'],
    // penanda muncul dua kali: pilih yang terdekat dengan baris tercatat
    ['bug_id' => 4, 'berkas' => 'contoh.go', 'baris_awal' => 27, 'baris_akhir' => 27, 'potongan' => 'subtle.ConstantTimeCompare('],
];
$cocok = analisis_cocokkan_lokasi($baris, 'contoh.go', $lokasi);
$byId = [];
foreach ($cocok as $c) {
    $byId[$c['bug_id']] = $c;
}
periksa('bug 1 ditemukan di baris 11-13 (bergeser 1)', ($byId[1]['status'] ?? '') === 'ditemukan' && $byId[1]['awal'] === 11 && $byId[1]['akhir'] === 13 && $byId[1]['geser'] === 1);
periksa('bug 2 tidak ditemukan (kemungkinan sudah diperbaiki)', ($byId[2]['status'] ?? '') === 'tidak_ditemukan');
periksa('bug 3 dari berkas lain tidak ditampilkan', !isset($byId[3]));
periksa('bug 4 memilih kemunculan terdekat (baris 28)', ($byId[4]['awal'] ?? 0) === 28);

// ---------- Gabungan ----------
$gab = analisis_gabung($pola, $cocok);
$loop = array_values(array_filter($gab, fn($k) => $k['aturan'] === 'error-ditelan-loop'))[0];
periksa('kandidat yang tumpang tindih bug 1 ditandai sudah terdaftar', $loop['bug_id'] === 1);
$todo = array_values(array_filter($gab, fn($k) => $k['aturan'] === 'penanda-todo'))[0];
periksa('kandidat lain tetap baru', $todo['bug_id'] === null);

echo $gagal ? "\n$gagal uji GAGAL\n" : "\nSemua uji lulus\n";
exit($gagal ? 1 : 0);
