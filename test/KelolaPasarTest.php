<?php

declare(strict_types=1);

namespace AdeMS\Pasar\Test;

use AdeMS\Dapur\Database\KonteksSkema;
use AdeMS\Dapur\Database\Pemasang;
use AdeMS\Dapur\User\UserSkema;
use AdeMS\Pasar\GagalPasar;
use AdeMS\Pasar\KelolaPasar as K;
use AdeMS\Pasar\NamaTabel;
use AdeMS\Pasar\PasarSkema;
use AdeMS\Pasar\Satuan;
use Laminas\Db\Adapter\Adapter;
use PHPUnit\Framework\TestCase;

/** Usaha, cabang, produk, produk di merchant, harga manual, dan riwayat Pasar. */
final class KelolaPasarTest extends TestCase
{
    private const W = 'uang.test';

    private K $pasar;

    protected function setUp(): void
    {
        $db = new Adapter(['driver' => 'Pdo_Sqlite', 'database' => ':memory:']);
        $db->query('PRAGMA foreign_keys = ON', Adapter::QUERY_MODE_EXECUTE);
        $k = new KonteksSkema($db, 'uji_');
        $p = new Pemasang($k, [new UserSkema(), new PasarSkema()]);
        $p->jalankan($p->rencana());
        foreach (['a', 'b'] as $n) {
            $k->jalankan('INSERT INTO uji_user (email, nama, kata_sandi, aktif, dibuat_pada) VALUES (?, ?, ?, 1, ?)', ["{$n}@contoh.test", strtoupper($n), 'x', '2026-01-01 00:00:00']);
        }
        $this->pasar = new K($db, new NamaTabel('uji_'));
    }

    public function testUsahaDanCabang(): void
    {
        self::assertTrue($this->pasar->tersedia());
        $u = $this->pasar->simpanUsaha(self::W, null, ['nama' => '  Toko   Makmur ', 'merchant' => '1'], 1);
        self::assertSame('Toko Makmur', $u->nama);
        self::assertTrue($u->merchant && ! $u->pembuat);
        self::assertNull($this->pasar->usaha('kabel.test', $u->kode), 'usaha website lain tidak terlihat');

        $kode = $this->pasar->simpanLokasi($u, null, ['nama' => 'Cabang Pusat', 'kota' => 'Kota Medan', 'kota_id' => '12', 'lintang' => '3,5952', 'bujur' => '98.6722'], 1);
        $l    = $this->pasar->lokasiKode($u, $kode);
        self::assertSame(3.5952, $l['lintang']);
        self::assertSame(12, $l['kota_id']);
        $daftar = $this->pasar->daftarUsaha(self::W);
        self::assertSame(1, $daftar[0]['lokasi']);
        self::assertSame('Kota Medan', $daftar[0]['kota']);

        try {
            $this->pasar->simpanLokasi($u, null, ['lintang' => '95', 'bujur' => '10'], 1);
            self::fail('lintang di luar batas ditolak');
        } catch (GagalPasar) {
        }
        try {
            $this->pasar->simpanUsaha(self::W, null, ['nama' => 'Tanpa Sifat'], 1);
            self::fail('usaha tanpa merchant/pembuat ditolak');
        } catch (GagalPasar) {
        }

        $this->pasar->hapusLokasi($u, $kode, 1);
        self::assertSame([], $this->pasar->lokasi($u));
    }

    public function testTambahUsahaDenganCabangPertama(): void
    {
        $kosong = ['nama' => '', 'alamat' => ' ', 'kota' => '', 'kota_id' => '', 'lintang' => '', 'bujur' => ''];
        self::assertTrue(K::lokasiKosong($kosong));

        // Isian lokasi kosong: usaha saja.
        $a = $this->pasar->tambahUsaha(self::W, ['nama' => 'Toko A', 'merchant' => '1'], $kosong, 1);
        self::assertSame([], $this->pasar->lokasi($a));

        // Merchant dengan lokasi: cabang pertama ikut dibuat.
        $b = $this->pasar->tambahUsaha(self::W, ['nama' => 'Toko B', 'merchant' => '1'], ['alamat' => 'Jl. Sudirman 1', 'kota' => 'Kota Medan', 'kota_id' => '12', 'lintang' => '3,5952', 'bujur' => '98.6722'], 1);
        $l = $this->pasar->lokasi($b);
        self::assertCount(1, $l);
        self::assertSame('Jl. Sudirman 1', $l[0]['alamat']);
        self::assertSame(12, $l[0]['kota_id']);
        self::assertSame(3.5952, $l[0]['lintang']);

        // Pembuat saja: isian lokasi diabaikan.
        $c = $this->pasar->tambahUsaha(self::W, ['nama' => 'Pabrik C', 'pembuat' => '1'], ['kota' => 'Kota Medan'], 1);
        self::assertSame([], $this->pasar->lokasi($c));

        // Lokasi ditolak (lintang tanpa bujur): usaha juga tidak jadi ditambahkan.
        try {
            $this->pasar->tambahUsaha(self::W, ['nama' => 'Toko D', 'merchant' => '1'], ['lintang' => '3.5'], 1);
            self::fail('titik tidak lengkap ditolak');
        } catch (GagalPasar) {
        }
        self::assertSame(['Pabrik C', 'Toko A', 'Toko B'], array_map(static fn (array $b): string => $b['usaha']->nama, $this->pasar->daftarUsaha(self::W)));
    }

    public function testProdukPembuatOtomatisDanSaranMenurutMerchant(): void
    {
        $toko  = $this->pasar->simpanUsaha(self::W, null, ['nama' => 'Toko Makmur', 'merchant' => true], 1);
        $warung = $this->pasar->simpanUsaha(self::W, null, ['nama' => 'Warung Bu Tini', 'merchant' => true], 1);
        $minyak = $this->pasar->simpanProduk(self::W, null, ['nama' => 'Minyak Goreng', 'pembuat' => 'Salim Ivomas', 'merek' => 'Bimoli', 'satuan' => 'l', 'ukuran' => '2'], 1);
        $mie    = $this->pasar->simpanProduk(self::W, null, ['nama' => 'Mi Instan Goreng', 'pembuat' => 'salim ivomas', 'merek' => 'Indomie'], 1);

        self::assertSame('Salim Ivomas', $minyak->pembuat);
        self::assertSame($minyak->pembuatId, $mie->pembuatId, 'pembuat dengan nama sama tidak dibuat dua kali');
        self::assertSame(['Salim Ivomas'], $this->pasar->namaPembuat(self::W));
        self::assertSame('Minyak Goreng · Bimoli · 2 liter', $minyak->namaLengkap());

        $this->pasar->tandaiTersedia($toko, $minyak, 1);
        self::assertFalse($this->pasar->tandaiTersedia($toko, $minyak, 1), 'tidak dicatat dua kali');

        // Tanpa teks cari: hanya produk yang tersedia di merchant itu.
        $saran = $this->pasar->saranProduk(self::W, '', $toko);
        self::assertSame([$minyak->kode], array_column($saran, 'kode'));
        self::assertTrue($saran[0]['tersedia']);
        // Dengan teks cari: produk lain ikut, sesudah produk yang tersedia.
        $saran = $this->pasar->saranProduk(self::W, 'go', $toko);
        self::assertSame([$minyak->kode, $mie->kode], array_column($saran, 'kode'));
        self::assertFalse($saran[1]['tersedia']);
        self::assertSame([], $this->pasar->saranProduk(self::W, '', $warung));

        self::assertSame(['Toko Makmur'], array_column($this->pasar->saranMerchant(self::W, 'mak'), 'nama'));
        self::assertSame('Warung Bu Tini', $this->pasar->saranMerchant(self::W, 'bu')[0]['nama'], 'pola mengandung');
        self::assertSame([], $this->pasar->saranMerchant(self::W, '%'), 'tanda persen dicari apa adanya');
        self::assertCount(1, $this->pasar->daftarProduk(self::W, 'indomie'), 'cari lewat merek');
        self::assertCount(2, $this->pasar->daftarProduk(self::W, 'salim'), 'cari lewat pembuat');
    }

    public function testSeriProduk(): void
    {
        self::assertTrue($this->pasar->seriTersedia());
        $p = $this->pasar->simpanProduk(self::W, null, ['nama' => 'ZXA10', 'seri' => ' C300 ', 'pembuat' => 'Pabrik Contoh'], 1);
        self::assertSame('C300', $p->seri);
        self::assertSame('ZXA10 C300', $p->judul());
        self::assertSame('ZXA10 C300', $p->namaLengkap());
        // Isian yang tidak mengirim seri (form lama, modul lain) tidak mengosongkannya.
        $p = $this->pasar->simpanProduk(self::W, $p, ['nama' => 'ZXA10', 'pembuat' => 'Pabrik Contoh'], 1);
        self::assertSame('C300', $p->seri);
        $p = $this->pasar->simpanProduk(self::W, $p, ['nama' => 'ZXA10', 'seri' => '', 'pembuat' => 'Pabrik Contoh'], 1);
        self::assertNull($p->seri);
        self::assertSame('ZXA10', $p->judul());
        $this->pasar->simpanProduk(self::W, null, ['nama' => 'ZXA10', 'seri' => 'C320'], 1);
        self::assertCount(1, $this->pasar->daftarProduk(self::W, 'c320')['daftar'] ?? $this->pasar->daftarProduk(self::W, 'c320'));
    }

    public function testSaranMerekDanPembuat(): void
    {
        $this->pasar->simpanProduk(self::W, null, ['nama' => 'Minyak Goreng', 'pembuat' => 'Wilmar', 'merek' => 'Sania'], 1);
        $this->pasar->simpanProduk(self::W, null, ['nama' => 'Minyak Goreng', 'pembuat' => 'Wilmar', 'merek' => 'Fortune'], 1);
        $this->pasar->simpanProduk(self::W, null, ['nama' => 'Minyak Goreng', 'pembuat' => 'Salim Ivomas', 'merek' => 'Bimoli'], 1);
        $this->pasar->simpanProduk(self::W, null, ['nama' => 'Margarin', 'pembuat' => 'Salim Ivomas', 'merek' => 'Simas'], 1);

        $semua = $this->pasar->saranMerek(self::W, '');
        self::assertSame(['Bimoli', 'Fortune', 'Sania', 'Simas'], array_column($semua, 'nama'));
        self::assertSame('Salim Ivomas', $semua[0]['pembuat']);
        self::assertSame(['Fortune', 'Sania', 'Bimoli', 'Simas'], array_column($this->pasar->saranMerek(self::W, '', 'wilmar'), 'nama'), 'merek milik pembuat lebih dulu');
        self::assertSame(['Sania', 'Simas'], array_column($this->pasar->saranMerek(self::W, 's'), 'nama'));

        $pembuat = $this->pasar->saranPembuat(self::W, 'w');
        self::assertSame(['Wilmar'], array_column($pembuat, 'nama'));
        self::assertSame('2 produk', $pembuat[0]['teks']);
    }

    public function testHargaManualDanRingkasan(): void
    {
        $toko   = $this->pasar->simpanUsaha(self::W, null, ['nama' => 'Toko Makmur', 'merchant' => true], 1);
        $cabang = $this->pasar->simpanLokasi($toko, null, ['nama' => 'Pusat'], 1);
        $minyak = $this->pasar->simpanProduk(self::W, null, ['nama' => 'Minyak Goreng', 'satuan' => 'l', 'ukuran' => '2'], 1);

        $this->pasar->catatHarga($minyak, ['harga' => 3_800_000, 'tanggal' => '2026-12-01', 'merchant' => $toko->kode, 'lokasi' => $cabang], 2, '', '2026-12-11');
        $this->pasar->catatHarga($minyak, ['harga' => 3_600_000, 'tanggal' => '2026-12-10'], 1, '', '2026-12-11');
        $this->pasar->catatHarga($minyak, ['harga' => 3_000_000, 'tanggal' => '2026-06-01'], 1, '', '2026-12-11');

        $h = $this->pasar->harga($minyak);
        self::assertSame(['2026-12-10', '2026-12-01', '2026-06-01'], array_column($h, 'tanggal'));
        self::assertSame('Pusat', $h[1]['lokasi']);
        self::assertSame('B', $h[1]['pencatat']);
        self::assertCount(1, $this->pasar->merchantProduk($minyak), 'harga di merchant mencatat produk tersedia di sana');

        $r = $this->pasar->ringkasanHarga($minyak, '2026-12-11');
        self::assertSame(3_600_000, $r['terakhir']['harga']);
        self::assertSame(3_600_000, $r['terendah']['harga'], 'harga Juni di luar 90 hari');
        self::assertSame(3_700_000, $r['rata']);
        self::assertSame(1_800_000, $r['dasar'], 'Rp36.000 untuk 2 liter = Rp18.000 per liter');
        self::assertSame('liter', $r['labelDasar']);

        foreach ([['harga' => 0], ['harga' => 100, 'tanggal' => '2026-12-31'], ['harga' => 100, 'tanggal' => '2026-02-30'], ['harga' => 100, 'merchant' => 'xxxxxxxxxxxxxxxxxxxxxx']] as $salah) {
            try {
                $this->pasar->catatHarga($minyak, $salah, 1, '', '2026-12-11');
                self::fail('harga tidak sah ditolak: ' . json_encode($salah));
            } catch (GagalPasar) {
            }
        }

        $this->pasar->hapusHarga($minyak, $h[0]['kode'], 1);
        self::assertCount(2, $this->pasar->harga($minyak));
    }

    public function testHakUbahRiwayatDanHapus(): void
    {
        self::assertTrue(K::bolehUbah(1, 1, false));
        self::assertFalse(K::bolehUbah(1, 2, false));
        self::assertTrue(K::bolehUbah(1, 2, true), 'admin website boleh');
        self::assertFalse(K::bolehUbah(null, 2, false));

        $toko   = $this->pasar->simpanUsaha(self::W, null, ['nama' => 'Toko Lama', 'merchant' => true], 1);
        $toko   = $this->pasar->simpanUsaha(self::W, $toko, ['nama' => 'Toko Baru', 'merchant' => true, 'daring' => true, 'situs' => 'https://toko.contoh'], 1);
        $produk = $this->pasar->simpanProduk(self::W, null, ['nama' => 'Gula', 'satuan' => 'kg'], 1);
        $this->pasar->catatHarga($produk, ['harga' => 1_500_000, 'merchant' => $toko->kode], 1);
        self::assertSame('Merchant daring', $toko->sifat());
        $toko = $this->pasar->simpanUsaha(self::W, $toko, ['nama' => 'Toko Baru', 'merchant' => true, 'situs' => 'toko.contoh/beli'], 1);
        self::assertSame('https://toko.contoh/beli', $toko->situs, 'situs tanpa http(s) diberi https://');

        $this->pasar->hapusUsaha($toko, 1);
        self::assertSame('', $this->pasar->harga($produk)[0]['merchant'], 'harga tetap ada tanpa merchant');
        self::assertSame([], $this->pasar->merchantProduk($produk));

        $riwayat = $this->pasar->riwayat(self::W);
        self::assertSame(K::HAPUS, $riwayat[0]['peristiwa']);
        self::assertSame('A', $riwayat[0]['pelaku']);
        self::assertContains('dulu Toko Lama', array_column($riwayat, 'keterangan'));
    }

    public function testSatuanDanUkuran(): void
    {
        self::assertSame(2_000_000, Satuan::hargaDasar(1_000_000, 'g', 500.0), 'Rp10.000 per 500 g = Rp20.000 per kg');
        self::assertSame(100_000, Satuan::hargaDasar(1_200_000, 'lusin', null), 'per buah');
        self::assertSame('0,5 kg', Satuan::teksUkuran('kg', 0.5));
        self::assertSame('', Satuan::teksUkuran('pcs', null));
        self::assertTrue(Satuan::sah('unit'));
        self::assertSame('', Satuan::teksUkuran('unit', null));
        self::assertSame('2 unit', Satuan::teksUkuran('unit', 2.0));
        self::assertSame('unit', Satuan::labelDasar('unit'));
        self::assertSame('1000', K::angkaIndonesia('1.000'));
        self::assertSame('0.5', K::angkaIndonesia('0,5'));
        self::assertSame('0.5', K::angkaIndonesia('0.5'));

        $p = $this->pasar->simpanProduk(self::W, null, ['nama' => 'Beras', 'satuan' => 'kg', 'ukuran' => '5'], 1);
        self::assertSame(5.0, $p->ukuran);
        $this->expectException(GagalPasar::class);
        $this->pasar->simpanProduk(self::W, null, ['nama' => 'Aneh', 'satuan' => 'ton'], 1);
    }
}
