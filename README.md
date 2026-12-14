# SPK Prioritas Perbaikan Bug (AHP)

Sistem Pendukung Keputusan berbasis web untuk menentukan prioritas perbaikan bug
menggunakan metode Analytical Hierarchy Process (AHP).
PHP 8.1+ (native, tanpa framework) dan MySQL/MariaDB.

## Menjalankan dengan XAMPP

1. Pasang XAMPP (PHP 8.1 atau lebih baru), lalu jalankan **Apache** dan **MySQL** dari XAMPP Control Panel.
2. Salin folder `ahp-bug-priority` ke `C:\xampp\htdocs\`.
3. Buka http://localhost/phpmyadmin, pilih tab **Import**, lalu impor berurutan:
   1. `database/schema.sql` (membuat database `ahp_bug_priority` dan tabel)
   2. `database/seed.sql` (kriteria, skala, perbandingan contoh, dan 115 data bug: 96 dari data olahan + 5 temuan review kode possynchttp + 14 dari bug register CV Stock Management)
4. Buka http://localhost/ahp-bug-priority. Pada kunjungan pertama, buat akun admin.

Jika user/password MySQL berbeda dari bawaan XAMPP (`root` tanpa password), ubah `config/database.php`.

## Alur penggunaan

1. **Kriteria**: C1 Severity, C2 Impact, C3 Frequency, C4 Effort to Fix.
2. **Skala Penilaian**: label teks ke angka 1–5. Effort to Fix dibalik (usaha kecil = nilai besar).
3. **Perbandingan Kriteria**: isi perbandingan berpasangan skala Saaty 1–9. Sistem menghitung
   normalisasi, bobot (eigen vector), λ maks, CI, RI, dan CR. Bobot hanya bisa dipakai bila CR ≤ 0,10.
4. **Data Bug**: input bug dan nilainya pada setiap kriteria.
5. **Hasil Prioritas**: skor setiap bug = Σ (bobot kriteria × nilai skala), diurutkan dari skor tertinggi.
   Halaman ini juga menampilkan rincian perhitungan, validasi terhadap prioritas asal P0–P3, dan riwayat perhitungan.
6. **Analisis Kode**: unggah satu berkas kode (atau tempel potongannya). Sistem menyorot baris bug yang
   sudah terdaftar beserta nilai kriteria, skor, dan peringkatnya, lalu mendeteksi kandidat bug baru dengan
   pola sederhana (error diabaikan, error ditelan `continue`, secret dibandingkan tanpa cek kosong, catch kosong,
   `context.Background()` di fungsi yang menerima `ctx`, penanda TODO/FIXME). Kandidat bisa langsung
   disimpan sebagai bug dengan usulan nilai kriteria yang masih bisa diubah.
   Isi berkas hanya diproses di memori dan **tidak disimpan**; database hanya menyimpan nama berkas,
   nomor baris, dan satu baris penanda di tabel `bug_lokasi`.

> Matriks perbandingan pada `seed.sql` adalah **nilai contoh** dari `data_bug_olahan_ahp.xlsx`,
> bukan penilaian expert. Ganti lewat menu Perbandingan Kriteria setelah expert judgment diperoleh.

## Pengujian perhitungan

`tests/uji_ahp.php` membandingkan hasil perhitungan sistem dengan perhitungan manual
(bobot, λ maks, CI, CR, dan skor beberapa bug):

```
C:\xampp\php\php.exe tests\uji_ahp.php
```

`tests/uji_analisis.php` menguji pencocokan lokasi bug dan aturan pola Analisis Kode memakai
potongan kode Go buatan sendiri:

```
C:\xampp\php\php.exe tests\uji_analisis.php
```

## Struktur

```
config/database.php     pengaturan koneksi database
database/schema.sql     struktur tabel
database/seed.sql       data awal
includes/ahp.php        rumus AHP (tanpa database, dapat diuji terpisah)
includes/analisis.php   pencocokan lokasi bug dan aturan pola (tanpa database)
includes/bootstrap.php  sesi, koneksi, fungsi bantu, login
includes/header.php     tata letak (sidebar)
index.php               dashboard
kriteria.php            kelola kriteria
skala.php               kelola skala penilaian
perbandingan.php        perbandingan berpasangan dan uji konsistensi
bug.php, bug_form.php   kelola data bug dan penilaiannya
hasil.php               perhitungan, peringkat, validasi, riwayat
analisis.php            unggah berkas kode dan tampilkan letak bug
tests/uji_ahp.php       uji perhitungan AHP
tests/uji_analisis.php  uji Analisis Kode
```

## Tabel database

| Tabel | Isi |
|---|---|
| `users` | akun pengguna |
| `kriteria` | kriteria penilaian |
| `skala` | skala penilaian tiap kriteria |
| `perbandingan_kriteria` | nilai perbandingan berpasangan (segitiga atas matriks) |
| `bug` | data alternatif bug |
| `bug_lokasi` | letak bug di kode: nama berkas, baris awal–akhir, satu baris penanda |
| `penilaian` | nilai setiap bug pada setiap kriteria |
| `perhitungan` | header setiap proses perhitungan (λ maks, CI, CR) |
| `perhitungan_bobot` | bobot kriteria yang dipakai pada perhitungan tersebut |
| `hasil_perhitungan` | skor dan peringkat setiap bug |
