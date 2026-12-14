-- Skema basis data SPK Prioritas Perbaikan Bug (AHP)
-- Jalankan di MySQL/MariaDB (XAMPP): mysql -u root < database/schema.sql

CREATE DATABASE IF NOT EXISTS ahp_bug_priority
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE ahp_bug_priority;

DROP TABLE IF EXISTS hasil_perhitungan;
DROP TABLE IF EXISTS perhitungan_bobot;
DROP TABLE IF EXISTS perhitungan;
DROP TABLE IF EXISTS penilaian;
DROP TABLE IF EXISTS bug_lokasi;
DROP TABLE IF EXISTS bug;
DROP TABLE IF EXISTS perbandingan_kriteria;
DROP TABLE IF EXISTS skala;
DROP TABLE IF EXISTS kriteria;
DROP TABLE IF EXISTS users;

CREATE TABLE users (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  username      VARCHAR(50)  NOT NULL UNIQUE,
  nama          VARCHAR(100) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Kriteria penilaian (C1 Severity, C2 Impact, dst.)
CREATE TABLE kriteria (
  id        INT AUTO_INCREMENT PRIMARY KEY,
  kode      VARCHAR(10)  NOT NULL UNIQUE,
  nama      VARCHAR(100) NOT NULL,
  definisi  TEXT,
  indikator TEXT,
  urutan    INT NOT NULL DEFAULT 0
) ENGINE=InnoDB;

-- Skala penilaian tiap kriteria (label teks -> nilai angka)
CREATE TABLE skala (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  kriteria_id INT NOT NULL,
  label       VARCHAR(50) NOT NULL,
  nilai       DECIMAL(6,2) NOT NULL,
  keterangan  TEXT,
  UNIQUE KEY uq_skala_label (kriteria_id, label),
  CONSTRAINT fk_skala_kriteria FOREIGN KEY (kriteria_id) REFERENCES kriteria(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Perbandingan berpasangan antar kriteria (hanya segitiga atas, kriteria_a.urutan < kriteria_b.urutan).
-- nilai: 1..9 berarti A lebih penting dari B; -2..-9 berarti B lebih penting dari A (a_ij = 1/|nilai|).
CREATE TABLE perbandingan_kriteria (
  kriteria_a_id INT NOT NULL,
  kriteria_b_id INT NOT NULL,
  nilai         TINYINT NOT NULL,
  PRIMARY KEY (kriteria_a_id, kriteria_b_id),
  CONSTRAINT fk_pk_a FOREIGN KEY (kriteria_a_id) REFERENCES kriteria(id) ON DELETE CASCADE,
  CONSTRAINT fk_pk_b FOREIGN KEY (kriteria_b_id) REFERENCES kriteria(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Alternatif: data bug
CREATE TABLE bug (
  id             INT AUTO_INCREMENT PRIMARY KEY,
  kode           VARCHAR(10)  NOT NULL UNIQUE,
  judul          VARCHAR(255) NOT NULL,
  deskripsi      TEXT,
  lokasi         VARCHAR(255),
  status         ENUM('BELUM','SELESAI') NOT NULL DEFAULT 'BELUM',
  prioritas_asal ENUM('P0','P1','P2','P3') NULL,
  created_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Letak bug di kode sumber. Hanya menyimpan nama berkas, nomor baris, dan potongan
-- satu baris sebagai penanda; kode sumber utuh tidak pernah disimpan.
CREATE TABLE bug_lokasi (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  bug_id      INT NOT NULL,
  berkas      VARCHAR(255) NOT NULL,
  baris_awal  INT NOT NULL,
  baris_akhir INT NOT NULL,
  potongan    VARCHAR(255) NOT NULL,
  CONSTRAINT fk_lok_bug FOREIGN KEY (bug_id) REFERENCES bug(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Penilaian expert: nilai setiap bug pada setiap kriteria
CREATE TABLE penilaian (
  bug_id      INT NOT NULL,
  kriteria_id INT NOT NULL,
  skala_id    INT NOT NULL,
  PRIMARY KEY (bug_id, kriteria_id),
  CONSTRAINT fk_pen_bug      FOREIGN KEY (bug_id)      REFERENCES bug(id)      ON DELETE CASCADE,
  CONSTRAINT fk_pen_kriteria FOREIGN KEY (kriteria_id) REFERENCES kriteria(id) ON DELETE CASCADE,
  CONSTRAINT fk_pen_skala    FOREIGN KEY (skala_id)    REFERENCES skala(id)    ON DELETE RESTRICT
) ENGINE=InnoDB;

-- Satu kali proses perhitungan (riwayat)
CREATE TABLE perhitungan (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  cakupan    ENUM('BELUM','SEMUA') NOT NULL,
  lambda_max DECIMAL(12,6) NOT NULL,
  ci         DECIMAL(12,6) NOT NULL,
  cr         DECIMAL(12,6) NOT NULL,
  jumlah_bug INT NOT NULL,
  user_id    INT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_ph_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Bobot kriteria yang dipakai pada perhitungan tersebut
CREATE TABLE perhitungan_bobot (
  perhitungan_id INT NOT NULL,
  kriteria_id    INT NOT NULL,
  kode           VARCHAR(10)  NOT NULL,
  nama           VARCHAR(100) NOT NULL,
  bobot          DECIMAL(12,10) NOT NULL,
  PRIMARY KEY (perhitungan_id, kriteria_id),
  CONSTRAINT fk_pb_ph FOREIGN KEY (perhitungan_id) REFERENCES perhitungan(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Hasil perhitungan: skor dan peringkat setiap bug
CREATE TABLE hasil_perhitungan (
  perhitungan_id INT NOT NULL,
  bug_id         INT NOT NULL,
  skor           DECIMAL(12,6) NOT NULL,
  peringkat      INT NOT NULL,
  PRIMARY KEY (perhitungan_id, bug_id),
  CONSTRAINT fk_hp_ph  FOREIGN KEY (perhitungan_id) REFERENCES perhitungan(id) ON DELETE CASCADE,
  CONSTRAINT fk_hp_bug FOREIGN KEY (bug_id)         REFERENCES bug(id)         ON DELETE CASCADE
) ENGINE=InnoDB;
