<?php

declare(strict_types=1);

namespace AdeMS\Pasar;

use AdeMS\Dapur\Database\KonteksSkema;
use AdeMS\Dapur\Database\SkemaModul;

/**
 * Tabel Pasar untuk `php dapur pasang`. Semua data milik bersama satu website (kolom lingkup = domain website, atau
 * 'dashboard' di inti):
 *
 * - pasar_usaha: badan usaha. Satu usaha bisa menjadi merchant (tempat membeli), pembuat (merek/manufaktur), atau
 *   keduanya. organisasi_id boleh menunjuk organisasi adems/dapur-organisasi (tanpa foreign key, modul itu pilihan);
 * - pasar_lokasi: cabang atau outlet merchant, dengan alamat, kota, dan titik peta yang boleh kosong;
 * - pasar_produk: produk dengan pembuat, merek, satuan, dan ukuran (harga per kg/liter/buah bisa dibandingkan);
 * - pasar_tersedia: produk yang dijual merchant tertentu (pilihan produk menurut merchant);
 * - pasar_harga: catatan harga manual bertanggal (dilihat di toko atau iklan, tanpa membeli);
 * - pasar_riwayat: siapa menambah, mengubah, atau menghapus apa (perubahan cabang memakai kode usahanya). Tanpa
 *   foreign key ke sasarannya, agar riwayat tetap ada sesudah sasarannya dihapus.
 *
 * Harga disimpan sebagai bilangan bulat sen, sama dengan Uang AdeMS.
 */
final class PasarSkema implements SkemaModul
{
    public const NAMA = 'pasar';

    public function nama(): string
    {
        return self::NAMA;
    }

    public function paket(): string
    {
        return 'adems/pasar';
    }

    public function butuh(): array
    {
        return ['user'];
    }

    public function tabel(KonteksSkema $k): array
    {
        $t     = new NamaTabel($k->awalan);
        $mysql = $k->platform !== KonteksSkema::SQLITE;
        $id    = $mysql ? 'BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
        $ref   = $mysql ? 'BIGINT UNSIGNED' : 'INTEGER';
        $akhir = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
        $q     = static fn (string $n): string => $k->kutip($n);
        $oleh  = static fn (string $tabel): string => "CONSTRAINT {$q($tabel . '_oleh_fk')} FOREIGN KEY (dibuat_oleh) REFERENCES {$q($t->user)} (id) ON DELETE SET NULL";

        return array_map($k->tabelSql(...), [
            $t->usaha => "CREATE TABLE {$q($t->usaha)} (
                id {$id},
                kode CHAR(22) NOT NULL,
                lingkup VARCHAR(255) NOT NULL,
                nama VARCHAR(150) NOT NULL,
                merchant SMALLINT NOT NULL DEFAULT 1,
                pembuat SMALLINT NOT NULL DEFAULT 0,
                daring SMALLINT NOT NULL DEFAULT 0,
                situs VARCHAR(255) NULL,
                keterangan VARCHAR(500) NULL,
                gambar VARCHAR(40) NULL,
                organisasi_id {$ref} NULL,
                dibuat_oleh {$ref} NULL,
                dibuat_pada DATETIME NOT NULL,
                diubah_pada DATETIME NULL,
                CONSTRAINT {$q($t->usaha . '_kode_unik')} UNIQUE (kode),
                {$oleh($t->usaha)}
            ){$akhir}",
            $t->lokasi => "CREATE TABLE {$q($t->lokasi)} (
                id {$id},
                kode CHAR(22) NOT NULL,
                usaha_id {$ref} NOT NULL,
                nama VARCHAR(150) NULL,
                alamat VARCHAR(255) NULL,
                kota VARCHAR(150) NULL,
                kota_id {$ref} NULL,
                lintang DECIMAL(10,7) NULL,
                bujur DECIMAL(10,7) NULL,
                dibuat_oleh {$ref} NULL,
                dibuat_pada DATETIME NOT NULL,
                CONSTRAINT {$q($t->lokasi . '_kode_unik')} UNIQUE (kode),
                CONSTRAINT {$q($t->lokasi . '_usaha_fk')} FOREIGN KEY (usaha_id) REFERENCES {$q($t->usaha)} (id) ON DELETE CASCADE,
                {$oleh($t->lokasi)}
            ){$akhir}",
            $t->produk => "CREATE TABLE {$q($t->produk)} (
                id {$id},
                kode CHAR(22) NOT NULL,
                lingkup VARCHAR(255) NOT NULL,
                nama VARCHAR(150) NOT NULL,
                pembuat_id {$ref} NULL,
                merek VARCHAR(100) NULL,
                seri VARCHAR(100) NULL,
                satuan VARCHAR(10) NOT NULL DEFAULT 'pcs',
                ukuran DECIMAL(14,4) NULL,
                keterangan VARCHAR(500) NULL,
                gambar VARCHAR(40) NULL,
                dibuat_oleh {$ref} NULL,
                dibuat_pada DATETIME NOT NULL,
                diubah_pada DATETIME NULL,
                CONSTRAINT {$q($t->produk . '_kode_unik')} UNIQUE (kode),
                CONSTRAINT {$q($t->produk . '_pembuat_fk')} FOREIGN KEY (pembuat_id) REFERENCES {$q($t->usaha)} (id) ON DELETE SET NULL,
                {$oleh($t->produk)}
            ){$akhir}",
            $t->tersedia => "CREATE TABLE {$q($t->tersedia)} (
                usaha_id {$ref} NOT NULL,
                produk_id {$ref} NOT NULL,
                dibuat_pada DATETIME NOT NULL,
                PRIMARY KEY (usaha_id, produk_id),
                CONSTRAINT {$q($t->tersedia . '_usaha_fk')} FOREIGN KEY (usaha_id) REFERENCES {$q($t->usaha)} (id) ON DELETE CASCADE,
                CONSTRAINT {$q($t->tersedia . '_produk_fk')} FOREIGN KEY (produk_id) REFERENCES {$q($t->produk)} (id) ON DELETE CASCADE
            ){$akhir}",
            $t->harga => "CREATE TABLE {$q($t->harga)} (
                id {$id},
                kode CHAR(22) NOT NULL,
                produk_id {$ref} NOT NULL,
                usaha_id {$ref} NULL,
                lokasi_id {$ref} NULL,
                harga BIGINT NOT NULL,
                mata_uang CHAR(3) NOT NULL DEFAULT 'IDR',
                tanggal DATE NOT NULL,
                catatan VARCHAR(255) NULL,
                dibuat_oleh {$ref} NULL,
                dibuat_pada DATETIME NOT NULL,
                CONSTRAINT {$q($t->harga . '_kode_unik')} UNIQUE (kode),
                CONSTRAINT {$q($t->harga . '_produk_fk')} FOREIGN KEY (produk_id) REFERENCES {$q($t->produk)} (id) ON DELETE CASCADE,
                CONSTRAINT {$q($t->harga . '_usaha_fk')} FOREIGN KEY (usaha_id) REFERENCES {$q($t->usaha)} (id) ON DELETE SET NULL,
                CONSTRAINT {$q($t->harga . '_lokasi_fk')} FOREIGN KEY (lokasi_id) REFERENCES {$q($t->lokasi)} (id) ON DELETE SET NULL,
                {$oleh($t->harga)}
            ){$akhir}",
            $t->riwayat => "CREATE TABLE {$q($t->riwayat)} (
                id {$id},
                lingkup VARCHAR(255) NOT NULL,
                sasaran VARCHAR(20) NOT NULL,
                sasaran_kode CHAR(22) NULL,
                nama VARCHAR(150) NULL,
                peristiwa VARCHAR(30) NOT NULL,
                keterangan VARCHAR(255) NULL,
                pelaku_id {$ref} NULL,
                ip VARCHAR(45) NULL,
                waktu DATETIME NOT NULL,
                CONSTRAINT {$q($t->riwayat . '_pelaku_fk')} FOREIGN KEY (pelaku_id) REFERENCES {$q($t->user)} (id) ON DELETE SET NULL
            ){$akhir}",
        ]);
    }

    public function kolom(KonteksSkema $k): array
    {
        $t = new NamaTabel($k->awalan);

        // Gambar merchant dan produk (Pasar 1.2): kode file di folder gambar (GambarPasar).
        return [
            $t->usaha  => ['gambar' => 'VARCHAR(40) NULL'],
            // Seri atau tipe produk (Pasar 1.4), mis. produk "ZXA10" seri "C300".
            $t->produk => ['gambar' => 'VARCHAR(40) NULL', 'seri' => 'VARCHAR(100) NULL'],
        ];
    }

    public function indeks(KonteksSkema $k): array
    {
        $t = new NamaTabel($k->awalan);
        $i = static fn (string $nama, string $tabel, string $kolom): string => sprintf('CREATE INDEX %s ON %s (%s)', $k->kutip($nama), $k->kutip($tabel), $kolom);

        return [
            $t->usaha . '_lingkup_idx'   => $i($t->usaha . '_lingkup_idx', $t->usaha, 'lingkup, nama'),
            $t->lokasi . '_usaha_idx'    => $i($t->lokasi . '_usaha_idx', $t->lokasi, 'usaha_id'),
            $t->produk . '_lingkup_idx'  => $i($t->produk . '_lingkup_idx', $t->produk, 'lingkup, nama'),
            $t->tersedia . '_produk_idx' => $i($t->tersedia . '_produk_idx', $t->tersedia, 'produk_id'),
            $t->harga . '_produk_idx'    => $i($t->harga . '_produk_idx', $t->harga, 'produk_id, tanggal'),
            $t->riwayat . '_waktu_idx'   => $i($t->riwayat . '_waktu_idx', $t->riwayat, 'lingkup, waktu'),
        ];
    }

    public function langkah(KonteksSkema $k): array
    {
        return [];
    }
}
