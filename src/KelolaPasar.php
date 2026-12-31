<?php

declare(strict_types=1);

namespace AdeMS\Pasar;

use AdeMS\Dapur\Database\IdBaru;
use DateTimeImmutable;
use Laminas\Db\Adapter\Adapter;
use Laminas\Db\Adapter\AdapterInterface;
use Throwable;

/**
 * Data Pasar satu website: usaha (merchant dan pembuat), cabang, produk, produk yang tersedia di merchant, catatan harga
 * manual, dan riwayat perubahan.
 *
 * Semua data milik bersama website itu (lingkup). Siapa pun yang punya akses ke website boleh menambah; mengubah dan
 * menghapus hanya pembuat entri itu atau admin website (lihat bolehUbah(), diperiksa di halaman). Aturan isian dijaga
 * di sini, agar berlaku juga untuk modul lain (Uang AdeMS) yang menambah merchant atau produk dari form-nya.
 */
final class KelolaPasar
{
    public const PANJANG_NAMA       = 150;
    public const PANJANG_MEREK      = 100;
    public const PANJANG_KETERANGAN = 500;
    public const PANJANG_ALAMAT     = 255;
    public const PANJANG_CATATAN    = 255;
    public const PANJANG_SITUS      = 255;
    public const BATAS_SARAN        = 10;
    public const BATAS_DAFTAR       = 200;
    /** Hari ke belakang untuk harga terendah dan rata-rata. */
    public const HARI_RINGKASAN = 90;

    // Sasaran dan peristiwa riwayat.
    public const USAHA    = 'usaha';
    public const LOKASI   = 'lokasi';
    public const PRODUK   = 'produk';
    public const TERSEDIA = 'tersedia';
    public const HARGA    = 'harga';

    public const TAMBAH = 'tambah';
    public const UBAH   = 'ubah';
    public const HAPUS  = 'hapus';

    public const LABEL_SASARAN   = [self::USAHA => 'Usaha', self::LOKASI => 'Cabang', self::PRODUK => 'Produk', self::TERSEDIA => 'Produk di merchant', self::HARGA => 'Harga'];
    public const LABEL_PERISTIWA = [self::TAMBAH => 'Ditambahkan', self::UBAH => 'Diubah', self::HAPUS => 'Dihapus'];

    public const PESAN_GAMBAR_BELUM = 'Kolom gambar belum dibuat. Jalankan "php dapur pasang" dari folder inti Dapur.';
    public const PESAN_BELUM_DIPASANG = 'Tabel Pasar belum dibuat. Jalankan "php dapur pasang" dari folder inti Dapur.';

    private const HURUF_KODE = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';

    private ?bool $tersedia = null;
    private ?bool $seriAda = null;

    public function __construct(
        private readonly AdapterInterface $db,
        private readonly NamaTabel $t,
    ) {
    }

    public function tersedia(): bool
    {
        if ($this->tersedia === null) {
            try {
                foreach ([$this->t->usaha, $this->t->lokasi, $this->t->produk, $this->t->tersedia, $this->t->harga, $this->t->riwayat] as $tabel) {
                    $this->baris('SELECT 1 FROM ' . $this->q($tabel) . ' WHERE 1 = 0');
                }
                $this->tersedia = true;
            } catch (Throwable) {
                $this->tersedia = false;
            }
        }

        return $this->tersedia;
    }

    public static function kode(): string
    {
        $hasil = '';
        for ($i = 0; $i < 22; $i++) {
            $hasil .= self::HURUF_KODE[random_int(0, 61)];
        }

        return $hasil;
    }

    public static function kodeSah(string $kode): bool
    {
        return preg_match('/^[0-9A-Za-z]{22}$/', $kode) === 1;
    }

    /** Entri boleh diubah atau dihapus oleh pembuatnya dan admin website. */
    public static function bolehUbah(?int $dibuatOleh, int $userId, bool $adminWebsite): bool
    {
        return $adminWebsite || ($dibuatOleh !== null && $dibuatOleh === $userId);
    }

    // ---------------------------------------------------------------- usaha

    /**
     * Menambah usaha (lama null) atau mengubahnya. Isian: nama, merchant, pembuat, daring (bool), situs, keterangan.
     *
     * @param array<string, mixed> $isi
     * @throws GagalPasar
     */
    public function simpanUsaha(string $lingkup, ?Usaha $lama, array $isi, ?int $pelakuId, string $ip = ''): Usaha
    {
        $nama       = self::teks($isi['nama'] ?? '', self::PANJANG_NAMA, 'Nama usaha', true);
        $merchant   = ! empty($isi['merchant']);
        $pembuat    = ! empty($isi['pembuat']);
        $daring     = $merchant && ! empty($isi['daring']);
        $situs      = self::teks($isi['situs'] ?? '', self::PANJANG_SITUS, 'Situs');
        $keterangan = self::teksBaris($isi['keterangan'] ?? '', self::PANJANG_KETERANGAN, 'Keterangan');
        if (! $merchant && ! $pembuat) {
            throw new GagalPasar('Pilih paling sedikit satu: merchant (tempat membeli) atau pembuat (merek/manufaktur).');
        }
        // Alamat tanpa http(s), mis. "toko.contoh.com", dianggap https://.
        if ($situs !== '' && preg_match('#^[a-z][a-z0-9+.-]*://#i', $situs) !== 1) {
            $situs = 'https://' . $situs;
        }
        if (strlen($situs) > self::PANJANG_SITUS) {
            throw new GagalPasar('Situs terlalu panjang.');
        }
        if ($situs !== '' && preg_match('#^https?://[^\s/$.?\#].[^\s]*$#i', $situs) !== 1) {
            throw new GagalPasar('Situs tidak sah, mis. contoh.com atau https://contoh.com.');
        }

        $nilai = [$nama, $merchant ? 1 : 0, $pembuat ? 1 : 0, $daring ? 1 : 0, $situs === '' ? null : $situs, $keterangan === '' ? null : $keterangan];
        if ($lama === null) {
            $kode = self::kode();
            $this->jalankan(
                'INSERT INTO ' . $this->q($this->t->usaha) . ' (kode, lingkup, nama, merchant, pembuat, daring, situs, keterangan, dibuat_oleh, dibuat_pada) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$kode, $lingkup, ...$nilai, $pelakuId, self::sekarang()],
            );
            $this->catat($lingkup, self::USAHA, $kode, $nama, self::TAMBAH, '', $pelakuId, $ip);

            return $this->usaha($lingkup, $kode) ?? throw new GagalPasar('Usaha gagal disimpan.');
        }

        $this->jalankan(
            'UPDATE ' . $this->q($this->t->usaha) . ' SET nama = ?, merchant = ?, pembuat = ?, daring = ?, situs = ?, keterangan = ?, diubah_pada = ? WHERE id = ?',
            [...$nilai, self::sekarang(), $lama->id],
        );
        $this->catat($lingkup, self::USAHA, $lama->kode, $nama, self::UBAH, $lama->nama !== $nama ? "dulu {$lama->nama}" : '', $pelakuId, $ip);

        return $this->usahaId($lama->id) ?? throw new GagalPasar('Usaha gagal disimpan.');
    }

    /**
     * Menambah usaha sekaligus cabang pertamanya (form Tambah Usaha). Cabang hanya dibuat untuk merchant dan bila
     * isiannya tidak kosong (nama cabang, alamat, kota, atau titik peta). Keduanya dalam satu transaksi: bila cabang
     * ditolak, usaha juga tidak jadi ditambahkan.
     *
     * @param array<string, mixed> $isi isian usaha (lihat simpanUsaha)
     * @param array<string, mixed>|null $lokasi isian cabang (lihat simpanLokasi), null = tanpa cabang
     * @throws GagalPasar
     */
    public function tambahUsaha(string $lingkup, array $isi, ?array $lokasi, ?int $pelakuId, string $ip = ''): Usaha
    {
        return $this->transaksiDb(function () use ($lingkup, $isi, $lokasi, $pelakuId, $ip): Usaha {
            $u = $this->simpanUsaha($lingkup, null, $isi, $pelakuId, $ip);
            if ($u->merchant && $lokasi !== null && ! self::lokasiKosong($lokasi)) {
                $this->simpanLokasi($u, null, $lokasi, $pelakuId, $ip);
            }

            return $u;
        });
    }

    /**
     * Isian cabang tanpa nama, alamat, kota, maupun titik peta.
     *
     * @param array<string, mixed> $lokasi
     */
    public static function lokasiKosong(array $lokasi): bool
    {
        foreach (['nama', 'alamat', 'kota', 'lintang', 'bujur'] as $k) {
            if (is_string($lokasi[$k] ?? null) ? trim($lokasi[$k]) !== '' : ($lokasi[$k] ?? null) !== null) {
                return false;
            }
        }

        return true;
    }

    /** Usaha dengan kode ini di lingkup ini (usaha website lain tidak pernah ditemukan). */
    public function usaha(string $lingkup, string $kode): ?Usaha
    {
        if (! self::kodeSah($kode)) {
            return null;
        }
        $b = $this->baris('SELECT * FROM ' . $this->q($this->t->usaha) . ' WHERE kode = ? AND lingkup = ?', [$kode, $lingkup]);

        return $b === [] ? null : Usaha::dariBaris($b[0]);
    }

    public function usahaId(int $id): ?Usaha
    {
        $b = $this->baris('SELECT * FROM ' . $this->q($this->t->usaha) . ' WHERE id = ?', [$id]);

        return $b === [] ? null : Usaha::dariBaris($b[0]);
    }

    /**
     * Daftar usaha, dengan jumlah cabang dan produk. sifat: 'merchant', 'pembuat', atau null (semua).
     *
     * @return list<array{usaha: Usaha, lokasi: int, produk: int, kota: string}>
     */
    public function daftarUsaha(string $lingkup, string $cari = '', ?string $sifat = null, int $batas = self::BATAS_DAFTAR, string $urut = 'nama'): array
    {
        $u = $this->q($this->t->usaha);
        $l = $this->q($this->t->lokasi);
        [$saring, $nilai] = $this->saringUsaha($lingkup, $cari, $sifat);
        $produk = $sifat === 'pembuat'
            ? '(SELECT COUNT(*) FROM ' . $this->q($this->t->produk) . ' p WHERE p.pembuat_id = u.id)'
            : '(SELECT COUNT(*) FROM ' . $this->q($this->t->tersedia) . ' s WHERE s.usaha_id = u.id)';

        return array_map(fn (array $b): array => [
            'usaha'  => Usaha::dariBaris($b),
            'lokasi' => (int) $b['jumlah_lokasi'],
            'produk' => (int) $b['jumlah_produk'],
            'kota'   => (string) ($b['kota_pertama'] ?? ''),
        ], $this->baris(
            "SELECT u.*, (SELECT COUNT(*) FROM {$l} l WHERE l.usaha_id = u.id) AS jumlah_lokasi, {$produk} AS jumlah_produk,"
            . " (SELECT MIN(l2.kota) FROM {$l} l2 WHERE l2.usaha_id = u.id) AS kota_pertama"
            . " FROM {$u} u WHERE {$saring} ORDER BY " . match ($urut) {
                'terbaru' => 'u.dibuat_pada DESC, u.id DESC',
                'produk'  => 'jumlah_produk DESC, LOWER(u.nama), u.id',
                default   => 'LOWER(u.nama), u.id',
            } . self::batas($batas),
            $nilai,
        ));
    }

    /**
     * Saran merchant untuk isian form (nama diawali teks lebih dulu). Teks tambahan: kota cabang atau "daring".
     *
     * @return list<array{kode: string, nama: string, teks: string}>
     */
    public function saranMerchant(string $lingkup, string $cari, int $batas = self::BATAS_SARAN): array
    {
        $hasil = [];
        foreach ($this->daftarUsaha($lingkup, $cari, 'merchant', max($batas * 3, 30)) as $b) {
            $hasil[] = ['kode' => $b['usaha']->kode, 'nama' => $b['usaha']->nama, 'teks' => $b['usaha']->daring ? 'daring' : $b['kota'], 'gambar' => $b['usaha']->gambar, 'awal' => self::diawali($b['usaha']->nama, $cari)];
        }
        usort($hasil, static fn (array $a, array $b): int => [$b['awal'], mb_strtolower($a['nama'])] <=> [$a['awal'], mb_strtolower($b['nama'])]);

        return array_map(static fn (array $s): array => ['kode' => $s['kode'], 'nama' => $s['nama'], 'teks' => $s['teks'], 'gambar' => $s['gambar']], array_slice($hasil, 0, $batas));
    }

    /**
     * Saran pembuat untuk isian produk (nama diawali teks lebih dulu). Teks tambahan: jumlah produknya.
     *
     * @return list<array{kode: string, nama: string, teks: string}>
     */
    public function saranPembuat(string $lingkup, string $cari, int $batas = self::BATAS_SARAN): array
    {
        $hasil = [];
        foreach ($this->daftarUsaha($lingkup, $cari, 'pembuat', max($batas * 3, 30)) as $b) {
            $hasil[] = ['kode' => $b['usaha']->kode, 'nama' => $b['usaha']->nama, 'teks' => $b['produk'] > 0 ? $b['produk'] . ' produk' : '', 'awal' => self::diawali($b['usaha']->nama, $cari)];
        }
        usort($hasil, static fn (array $a, array $b): int => [$b['awal'], mb_strtolower($a['nama'])] <=> [$a['awal'], mb_strtolower($b['nama'])]);

        return array_map(static fn (array $s): array => ['kode' => $s['kode'], 'nama' => $s['nama'], 'teks' => $s['teks']], array_slice($hasil, 0, $batas));
    }

    /**
     * Saran merek dari merek yang sudah dipakai produk. Bila nama pembuat diisi, merek milik pembuat itu lebih dulu;
     * lalu merek yang diawali teks. 'pembuat' = pembuat yang paling sering memakai merek itu (boleh kosong).
     *
     * @return list<array{nama: string, pembuat: string, teks: string}>
     */
    public function saranMerek(string $lingkup, string $cari, string $pembuat = '', int $batas = self::BATAS_SARAN): array
    {
        $p = $this->q($this->t->produk);
        $u = $this->q($this->t->usaha);
        $syarat = 'p.lingkup = ? AND p.merek IS NOT NULL AND p.merek <> \'\'';
        $nilai  = [$lingkup];
        if (trim($cari) !== '') {
            $syarat .= " AND LOWER(p.merek) LIKE ? ESCAPE '!'";
            $nilai[] = self::pola($cari);
        }
        $per = [];
        foreach ($this->baris("SELECT p.merek, u.nama AS pembuat, COUNT(*) AS jumlah FROM {$p} p LEFT JOIN {$u} u ON u.id = p.pembuat_id
                WHERE {$syarat} GROUP BY p.merek, u.nama", $nilai) as $b) {
            $kunci = mb_strtolower(trim((string) $b['merek']));
            $per[$kunci] ??= ['nama' => trim((string) $b['merek']), 'pembuat' => '', 'jumlah' => 0, 'terbanyak' => 0, 'milik' => false];
            $per[$kunci]['jumlah'] += (int) $b['jumlah'];
            $namaPembuat = (string) ($b['pembuat'] ?? '');
            if ($namaPembuat !== '' && (int) $b['jumlah'] > $per[$kunci]['terbanyak']) {
                $per[$kunci]['pembuat']   = $namaPembuat;
                $per[$kunci]['terbanyak'] = (int) $b['jumlah'];
            }
            if ($namaPembuat !== '' && mb_strtolower($namaPembuat) === mb_strtolower(trim($pembuat))) {
                $per[$kunci]['milik'] = true;
            }
        }
        $hasil = array_values($per);
        usort($hasil, static fn (array $a, array $b): int => [$b['milik'], self::diawali($b['nama'], $cari), mb_strtolower($a['nama'])]
            <=> [$a['milik'], self::diawali($a['nama'], $cari), mb_strtolower($b['nama'])]);

        return array_map(static fn (array $s): array => ['nama' => $s['nama'], 'pembuat' => $s['pembuat'], 'teks' => $s['pembuat']], array_slice($hasil, 0, $batas));
    }

    /** Usaha pembuat bernama persis ini (huruf besar/kecil tidak dibedakan), dibuat bila belum ada. */
    public function pembuat(string $lingkup, string $nama, ?int $pelakuId, string $ip = ''): ?Usaha
    {
        $nama = self::teks($nama, self::PANJANG_NAMA, 'Pembuat');
        if ($nama === '') {
            return null;
        }
        $b = $this->baris('SELECT * FROM ' . $this->q($this->t->usaha) . ' WHERE lingkup = ? AND LOWER(nama) = ? ORDER BY pembuat DESC, id', [$lingkup, mb_strtolower($nama)]);
        if ($b !== []) {
            $u = Usaha::dariBaris($b[0]);
            if (! $u->pembuat) {
                $this->jalankan('UPDATE ' . $this->q($this->t->usaha) . ' SET pembuat = 1, diubah_pada = ? WHERE id = ?', [self::sekarang(), $u->id]);
                $this->catat($lingkup, self::USAHA, $u->kode, $u->nama, self::UBAH, 'juga pembuat', $pelakuId, $ip);
                $u = $this->usahaId($u->id);
            }

            return $u;
        }

        return $this->simpanUsaha($lingkup, null, ['nama' => $nama, 'merchant' => false, 'pembuat' => true], $pelakuId, $ip);
    }

    /** @return list<string> nama semua pembuat (untuk saran isian Pembuat) */
    public function namaPembuat(string $lingkup): array
    {
        return array_map(static fn (array $b): string => (string) $b['nama'], $this->baris(
            'SELECT nama FROM ' . $this->q($this->t->usaha) . ' WHERE lingkup = ? AND pembuat = 1 ORDER BY LOWER(nama)',
            [$lingkup],
        ));
    }

    /** Kolom gambar merchant dan produk sudah dipasang (Pasar 1.2, lewat php dapur pasang). */
    /** Kolom seri produk (Pasar 1.4) sudah dipasang. */
    public function seriTersedia(): bool
    {
        if ($this->seriAda === null) {
            try {
                $this->baris('SELECT seri FROM ' . $this->q($this->t->produk) . ' WHERE 1 = 0');
                $this->seriAda = true;
            } catch (Throwable) {
                $this->seriAda = false;
            }
        }

        return $this->seriAda;
    }

    public function gambarTersedia(): bool
    {
        if ($this->gambarAda === null) {
            try {
                $this->baris('SELECT gambar FROM ' . $this->q($this->t->usaha) . ' WHERE 1 = 0');
                $this->baris('SELECT gambar FROM ' . $this->q($this->t->produk) . ' WHERE 1 = 0');
                $this->gambarAda = true;
            } catch (Throwable) {
                $this->gambarAda = false;
            }
        }

        return $this->gambarAda;
    }

    private ?bool $gambarAda = null;

    /** Kode gambar dipakai merchant atau produk di website (lingkup) ini. */
    public function gambarDipakai(string $lingkup, string $kode): bool
    {
        if (! $this->gambarTersedia() || ! GambarPasar::kodeSah($kode)) {
            return false;
        }
        foreach ([$this->t->usaha, $this->t->produk] as $tabel) {
            if ($this->baris('SELECT 1 FROM ' . $this->q($tabel) . ' WHERE lingkup = ? AND gambar = ?', [$lingkup, $kode]) !== []) {
                return true;
            }
        }

        return false;
    }

    /**
     * Mengganti (kode baru) atau melepas (null) gambar merchant atau produk. Mengembalikan kode gambar lama agar
     * pemanggil bisa menghapus filenya.
     */
    public function aturGambar(Usaha|Produk $x, ?string $kode, ?int $pelakuId, string $ip = ''): ?string
    {
        if (! $this->gambarTersedia()) {
            throw new GagalPasar(self::PESAN_GAMBAR_BELUM);
        }
        $tabel = $x instanceof Usaha ? $this->t->usaha : $this->t->produk;
        $this->jalankan('UPDATE ' . $this->q($tabel) . ' SET gambar = ?, diubah_pada = ? WHERE id = ?', [$kode, self::sekarang(), $x->id]);
        $this->catat($x->lingkup, $x instanceof Usaha ? self::USAHA : self::PRODUK, $x->kode, $x->nama, self::UBAH, $kode === null ? 'gambar dihapus' : 'gambar diganti', $pelakuId, $ip);

        return $x->gambar;
    }

    public function hapusUsaha(Usaha $u, ?int $pelakuId, string $ip = ''): void
    {
        $this->jalankan('DELETE FROM ' . $this->q($this->t->usaha) . ' WHERE id = ?', [$u->id]);
        $this->catat($u->lingkup, self::USAHA, $u->kode, $u->nama, self::HAPUS, '', $pelakuId, $ip);
    }

    // ---------------------------------------------------------------- cabang (lokasi)

    /**
     * Menambah cabang (kodeLama null) atau mengubahnya. Isian: nama, alamat, kota, kota_id, lintang, bujur. Titik peta
     * boleh kosong, tetapi lintang dan bujur harus terisi berdua.
     *
     * @param array<string, mixed> $isi
     * @throws GagalPasar
     */
    public function simpanLokasi(Usaha $u, ?string $kodeLama, array $isi, ?int $pelakuId, string $ip = ''): string
    {
        $nama   = self::teks($isi['nama'] ?? '', self::PANJANG_NAMA, 'Nama cabang');
        $alamat = self::teks($isi['alamat'] ?? '', self::PANJANG_ALAMAT, 'Alamat');
        $kota   = self::teks($isi['kota'] ?? '', self::PANJANG_NAMA, 'Kota');
        $kotaId = is_numeric($isi['kota_id'] ?? null) && (int) $isi['kota_id'] > 0 && $kota !== '' ? (int) $isi['kota_id'] : null;
        [$lintang, $bujur] = self::titik($isi['lintang'] ?? null, $isi['bujur'] ?? null);
        if ($nama === '' && $alamat === '' && $kota === '' && $lintang === null) {
            throw new GagalPasar('Isi paling sedikit nama cabang, alamat, kota, atau titik peta.');
        }

        $nilai = [$nama ?: null, $alamat ?: null, $kota ?: null, $kotaId, $lintang, $bujur];
        $judul = $nama !== '' ? $nama : ($kota !== '' ? $kota : $alamat);
        if ($kodeLama === null) {
            $kode = self::kode();
            $this->jalankan(
                'INSERT INTO ' . $this->q($this->t->lokasi) . ' (kode, usaha_id, nama, alamat, kota, kota_id, lintang, bujur, dibuat_oleh, dibuat_pada) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$kode, $u->id, ...$nilai, $pelakuId, self::sekarang()],
            );
            $this->catat($u->lingkup, self::LOKASI, $u->kode, $u->nama, self::TAMBAH, $judul, $pelakuId, $ip);

            return $kode;
        }

        if ($this->lokasiKode($u, $kodeLama) === null) {
            throw new GagalPasar('Cabang tidak ditemukan.');
        }
        $this->jalankan(
            'UPDATE ' . $this->q($this->t->lokasi) . ' SET nama = ?, alamat = ?, kota = ?, kota_id = ?, lintang = ?, bujur = ? WHERE kode = ? AND usaha_id = ?',
            [...$nilai, $kodeLama, $u->id],
        );
        $this->catat($u->lingkup, self::LOKASI, $u->kode, $u->nama, self::UBAH, $judul, $pelakuId, $ip);

        return $kodeLama;
    }

    /**
     * Cabang satu usaha, urut nama.
     *
     * @return list<array{kode: string, nama: string, alamat: string, kota: string, kota_id: ?int, lintang: ?float, bujur: ?float, dibuat_oleh: ?int}>
     */
    public function lokasi(Usaha $u): array
    {
        return array_map(self::barisLokasi(...), $this->baris(
            'SELECT * FROM ' . $this->q($this->t->lokasi) . ' WHERE usaha_id = ? ORDER BY LOWER(COALESCE(nama, kota, alamat, \'\')), id',
            [$u->id],
        ));
    }

    /** @return array{kode: string, nama: string, alamat: string, kota: string, kota_id: ?int, lintang: ?float, bujur: ?float, dibuat_oleh: ?int}|null */
    public function lokasiKode(Usaha $u, string $kode): ?array
    {
        if (! self::kodeSah($kode)) {
            return null;
        }
        $b = $this->baris('SELECT * FROM ' . $this->q($this->t->lokasi) . ' WHERE kode = ? AND usaha_id = ?', [$kode, $u->id]);

        return $b === [] ? null : self::barisLokasi($b[0]);
    }

    public function hapusLokasi(Usaha $u, string $kode, ?int $pelakuId, string $ip = ''): void
    {
        $l = $this->lokasiKode($u, $kode);
        if ($l === null) {
            return;
        }
        $this->jalankan('DELETE FROM ' . $this->q($this->t->lokasi) . ' WHERE kode = ? AND usaha_id = ?', [$kode, $u->id]);
        $this->catat($u->lingkup, self::LOKASI, $u->kode, $u->nama, self::HAPUS, self::judulLokasi($l), $pelakuId, $ip);
    }

    /** Nama cabang untuk dibaca: nama, atau kota, atau alamat. */
    public static function judulLokasi(array $l): string
    {
        foreach (['nama', 'kota', 'alamat'] as $k) {
            if (($l[$k] ?? '') !== '') {
                return (string) $l[$k];
            }
        }

        return 'Titik peta';
    }

    // ---------------------------------------------------------------- produk

    /**
     * Menambah produk (lama null) atau mengubahnya. Isian: nama, pembuat (nama usaha pembuat; dibuat bila belum ada),
     * merek, satuan, ukuran, keterangan.
     *
     * @param array<string, mixed> $isi
     * @throws GagalPasar
     */
    public function simpanProduk(string $lingkup, ?Produk $lama, array $isi, ?int $pelakuId, string $ip = ''): Produk
    {
        $nama       = self::teks($isi['nama'] ?? '', self::PANJANG_NAMA, 'Nama produk', true);
        $merek      = self::teks($isi['merek'] ?? '', self::PANJANG_MEREK, 'Merek');
        // Seri hanya disimpan bila kolomnya sudah dipasang; isian yang tidak dikirim saat mengubah tetap seperti semula.
        $seri       = $this->seriTersedia() ? (array_key_exists('seri', $isi) ? self::teks($isi['seri'] ?? '', self::PANJANG_MEREK, 'Seri') : ($lama?->seri ?? '')) : null;
        $keterangan = self::teksBaris($isi['keterangan'] ?? '', self::PANJANG_KETERANGAN, 'Keterangan');
        $satuan     = is_string($isi['satuan'] ?? null) && $isi['satuan'] !== '' ? $isi['satuan'] : Satuan::BAWAAN;
        if (! Satuan::sah($satuan)) {
            throw new GagalPasar('Satuan tidak dikenal.');
        }
        $ukuran = self::ukuran($isi['ukuran'] ?? null);

        return $this->transaksiDb(function () use ($lingkup, $lama, $isi, $nama, $merek, $seri, $keterangan, $satuan, $ukuran, $pelakuId, $ip): Produk {
            $pembuat = $this->pembuat($lingkup, is_string($isi['pembuat'] ?? null) ? $isi['pembuat'] : '', $pelakuId, $ip);
            $nilai   = [$nama, $pembuat?->id, $merek ?: null, $satuan, $ukuran, $keterangan ?: null];
            if ($lama === null) {
                $kode = self::kode();
                $this->jalankan(
                    'INSERT INTO ' . $this->q($this->t->produk) . ' (kode, lingkup, nama, pembuat_id, merek, satuan, ukuran, keterangan, dibuat_oleh, dibuat_pada) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [$kode, $lingkup, ...$nilai, $pelakuId, self::sekarang()],
                );
                if ($seri !== null && $seri !== '') {
                    $this->jalankan('UPDATE ' . $this->q($this->t->produk) . ' SET seri = ? WHERE kode = ?', [$seri, $kode]);
                }
                $this->catat($lingkup, self::PRODUK, $kode, $nama, self::TAMBAH, '', $pelakuId, $ip);

                return $this->produk($lingkup, $kode) ?? throw new GagalPasar('Produk gagal disimpan.');
            }

            $this->jalankan(
                'UPDATE ' . $this->q($this->t->produk) . ' SET nama = ?, pembuat_id = ?, merek = ?, satuan = ?, ukuran = ?, keterangan = ?, diubah_pada = ? WHERE id = ?',
                [...$nilai, self::sekarang(), $lama->id],
            );
            if ($seri !== null) {
                $this->jalankan('UPDATE ' . $this->q($this->t->produk) . ' SET seri = ? WHERE id = ?', [$seri === '' ? null : $seri, $lama->id]);
            }
            $this->catat($lingkup, self::PRODUK, $lama->kode, $nama, self::UBAH, $lama->nama !== $nama ? "dulu {$lama->nama}" : '', $pelakuId, $ip);

            return $this->produkId($lama->id) ?? throw new GagalPasar('Produk gagal disimpan.');
        });
    }

    public function produk(string $lingkup, string $kode): ?Produk
    {
        if (! self::kodeSah($kode)) {
            return null;
        }
        $b = $this->baris($this->sqlProduk() . ' WHERE p.kode = ? AND p.lingkup = ?', [$kode, $lingkup]);

        return $b === [] ? null : Produk::dariBaris($b[0]);
    }

    public function produkId(int $id): ?Produk
    {
        $b = $this->baris($this->sqlProduk() . ' WHERE p.id = ?', [$id]);

        return $b === [] ? null : Produk::dariBaris($b[0]);
    }

    /**
     * Daftar produk, dengan jumlah merchant dan harga manual terakhir. Saringan merchant: hanya produk yang tersedia di
     * merchant itu; pembuat: hanya produk buatan usaha itu.
     *
     * @return list<array{produk: Produk, merchant: int, harga: ?array<string, mixed>}>
     */
    public function daftarProduk(string $lingkup, string $cari = '', ?Usaha $merchant = null, ?Usaha $pembuat = null, int $batas = self::BATAS_DAFTAR, string $urut = 'nama'): array
    {
        $s = $this->q($this->t->tersedia);
        [$saring, $nilai] = $this->saringProduk($lingkup, $cari);
        if ($merchant !== null) {
            $saring .= " AND EXISTS (SELECT 1 FROM {$s} s WHERE s.produk_id = p.id AND s.usaha_id = ?)";
            $nilai[]  = $merchant->id;
        }
        if ($pembuat !== null) {
            $saring .= ' AND p.pembuat_id = ?';
            $nilai[]  = $pembuat->id;
        }

        $baris = $this->baris(
            $this->sqlProduk(", (SELECT COUNT(*) FROM {$s} s2 WHERE s2.produk_id = p.id) AS jumlah_merchant") . " WHERE {$saring} ORDER BY " . match ($urut) {
                'terbaru'  => 'p.dibuat_pada DESC, p.id DESC',
                'merchant' => 'jumlah_merchant DESC, LOWER(p.nama), p.id',
                default    => 'LOWER(p.nama), p.id',
            } . self::batas($batas),
            $nilai,
        );
        $terakhir = $this->hargaTerakhir(array_map(static fn (array $b): int => (int) $b['id'], $baris), $merchant);

        return array_map(static fn (array $b): array => [
            'produk'   => Produk::dariBaris($b),
            'merchant' => (int) $b['jumlah_merchant'],
            'harga'    => $terakhir[(int) $b['id']] ?? null,
        ], $baris);
    }

    /**
     * Saran produk untuk isian form. Dengan merchant: produk yang tersedia di merchant itu lebih dulu (tersedia = true);
     * produk lain ikut hanya bila ada teks cari, agar produk baru bagi merchant itu tetap bisa dipilih.
     *
     * @return list<array{kode: string, nama: string, teks: string, tersedia: bool, satuan: string, ukuran: ?float, harga: ?int}>
     */
    public function saranProduk(string $lingkup, string $cari, ?Usaha $merchant = null, int $batas = self::BATAS_SARAN): array
    {
        $hasil = [];
        $ada   = [];
        if ($merchant !== null) {
            foreach ($this->daftarProduk($lingkup, $cari, $merchant, null, max($batas * 3, 30)) as $b) {
                $hasil[]                    = self::saran($b['produk'], true, $b['harga'], $cari);
                $ada[$b['produk']->id] = true;
            }
        }
        if ($merchant === null || trim($cari) !== '') {
            foreach ($this->daftarProduk($lingkup, $cari, null, null, max($batas * 3, 30)) as $b) {
                if (! isset($ada[$b['produk']->id])) {
                    $hasil[] = self::saran($b['produk'], $merchant === null, null, $cari);
                }
            }
        }
        usort($hasil, static fn (array $a, array $b): int => [$b['tersedia'], $b['awal'], mb_strtolower($a['nama'])] <=> [$a['tersedia'], $a['awal'], mb_strtolower($b['nama'])]);

        return array_map(static function (array $s): array {
            unset($s['awal']);

            return $s;
        }, array_slice($hasil, 0, $batas));
    }

    public function hapusProduk(Produk $p, ?int $pelakuId, string $ip = ''): void
    {
        $this->jalankan('DELETE FROM ' . $this->q($this->t->produk) . ' WHERE id = ?', [$p->id]);
        $this->catat($p->lingkup, self::PRODUK, $p->kode, $p->nama, self::HAPUS, '', $pelakuId, $ip);
    }

    // ---------------------------------------------------------------- produk di merchant

    /** Mencatat bahwa merchant menjual produk ini. Mengembalikan true bila baru dicatat. */
    public function tandaiTersedia(Usaha $merchant, Produk $p, ?int $pelakuId, string $ip = ''): bool
    {
        if ($merchant->lingkup !== $p->lingkup) {
            throw new GagalPasar('Merchant dan produk harus di website yang sama.');
        }
        if (! $merchant->merchant) {
            throw new GagalPasar("{$merchant->nama} bukan merchant.");
        }
        if ($this->baris('SELECT 1 FROM ' . $this->q($this->t->tersedia) . ' WHERE usaha_id = ? AND produk_id = ?', [$merchant->id, $p->id]) !== []) {
            return false;
        }
        $this->jalankan('INSERT INTO ' . $this->q($this->t->tersedia) . ' (usaha_id, produk_id, dibuat_pada) VALUES (?, ?, ?)', [$merchant->id, $p->id, self::sekarang()]);
        $this->catat($p->lingkup, self::TERSEDIA, $p->kode, $p->nama, self::TAMBAH, "di {$merchant->nama}", $pelakuId, $ip);

        return true;
    }

    public function lepasTersedia(Usaha $merchant, Produk $p, ?int $pelakuId, string $ip = ''): void
    {
        $this->jalankan('DELETE FROM ' . $this->q($this->t->tersedia) . ' WHERE usaha_id = ? AND produk_id = ?', [$merchant->id, $p->id]);
        $this->catat($p->lingkup, self::TERSEDIA, $p->kode, $p->nama, self::HAPUS, "di {$merchant->nama}", $pelakuId, $ip);
    }

    /**
     * Merchant yang menjual produk ini, dengan harga manual terakhir di tiap merchant.
     *
     * @return list<array{usaha: Usaha, harga: ?array<string, mixed>}>
     */
    public function merchantProduk(Produk $p): array
    {
        $u = $this->q($this->t->usaha);
        $s = $this->q($this->t->tersedia);
        $hasil = [];
        foreach ($this->baris("SELECT u.* FROM {$u} u JOIN {$s} s ON s.usaha_id = u.id WHERE s.produk_id = ? ORDER BY LOWER(u.nama)", [$p->id]) as $b) {
            $usaha   = Usaha::dariBaris($b);
            $hasil[] = ['usaha' => $usaha, 'harga' => $this->hargaTerakhir([$p->id], $usaha)[$p->id] ?? null];
        }

        return $hasil;
    }

    // ---------------------------------------------------------------- harga manual

    /**
     * Mencatat harga yang dilihat (tanpa membeli). Isian: harga (sen, > 0), tanggal (Y-m-d, bawaan hari ini),
     * merchant (kode, boleh kosong), lokasi (kode cabang merchant itu, boleh kosong), catatan, mata_uang (bawaan IDR).
     * Merchant yang diisi otomatis dicatat menjual produk ini.
     *
     * @param array<string, mixed> $isi
     * @throws GagalPasar
     */
    public function catatHarga(Produk $p, array $isi, ?int $pelakuId, string $ip = '', string $hariIni = ''): string
    {
        $harga = $isi['harga'] ?? null;
        if (! is_int($harga) || $harga <= 0) {
            throw new GagalPasar('Harga harus lebih dari nol.');
        }
        $hariIni = $hariIni !== '' ? $hariIni : gmdate('Y-m-d');
        $tanggal = is_string($isi['tanggal'] ?? null) && $isi['tanggal'] !== '' ? $isi['tanggal'] : $hariIni;
        $t       = DateTimeImmutable::createFromFormat('!Y-m-d', $tanggal);
        if ($t === false || $t->format('Y-m-d') !== $tanggal) {
            throw new GagalPasar('Tanggal tidak sah.');
        }
        if ($tanggal > (new DateTimeImmutable($hariIni))->modify('+1 day')->format('Y-m-d')) {
            throw new GagalPasar('Tanggal harga tidak boleh di masa depan.');
        }
        $mataUang = is_string($isi['mata_uang'] ?? null) && preg_match('/^[A-Z]{3}$/', $isi['mata_uang']) === 1 ? $isi['mata_uang'] : 'IDR';
        $catatan  = self::teks($isi['catatan'] ?? '', self::PANJANG_CATATAN, 'Catatan');

        $merchant = null;
        $lokasi   = null;
        $kodeU    = is_string($isi['merchant'] ?? null) ? trim($isi['merchant']) : '';
        if ($kodeU !== '') {
            $merchant = $this->usaha($p->lingkup, $kodeU);
            if ($merchant === null || ! $merchant->merchant) {
                throw new GagalPasar('Merchant tidak ditemukan.');
            }
            $kodeL = is_string($isi['lokasi'] ?? null) ? trim($isi['lokasi']) : '';
            if ($kodeL !== '') {
                $lokasi = $this->lokasiKode($merchant, $kodeL) ?? throw new GagalPasar('Cabang tidak ditemukan di merchant itu.');
            }
        }

        return $this->transaksiDb(function () use ($p, $merchant, $lokasi, $harga, $mataUang, $tanggal, $catatan, $pelakuId, $ip): string {
            $kode    = self::kode();
            $lokasiId = null;
            if ($lokasi !== null) {
                $lokasiId = (int) $this->baris('SELECT id FROM ' . $this->q($this->t->lokasi) . ' WHERE kode = ?', [$lokasi['kode']])[0]['id'];
            }
            $this->jalankan(
                'INSERT INTO ' . $this->q($this->t->harga) . ' (kode, produk_id, usaha_id, lokasi_id, harga, mata_uang, tanggal, catatan, dibuat_oleh, dibuat_pada) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$kode, $p->id, $merchant?->id, $lokasiId, $harga, $mataUang, $tanggal, $catatan ?: null, $pelakuId, self::sekarang()],
            );
            if ($merchant !== null) {
                $this->tandaiTersedia($merchant, $p, $pelakuId, $ip);
            }
            $this->catat($p->lingkup, self::HARGA, $p->kode, $p->nama, self::TAMBAH, $tanggal . ($merchant !== null ? " di {$merchant->nama}" : ''), $pelakuId, $ip);

            return $kode;
        });
    }

    /**
     * Catatan harga manual satu produk, terbaru dulu.
     *
     * @return list<array{kode: string, harga: int, mata_uang: string, tanggal: string, catatan: string, merchant: string, merchant_kode: string, lokasi: string, pencatat: string, dibuat_oleh: ?int}>
     */
    public function harga(Produk $p, int $batas = 50): array
    {
        return array_map(self::barisHarga(...), $this->baris(
            $this->sqlHarga() . ' WHERE h.produk_id = ? ORDER BY h.tanggal DESC, h.id DESC' . self::batas($batas),
            [$p->id],
        ));
    }

    public function hapusHarga(Produk $p, string $kode, ?int $pelakuId, string $ip = ''): void
    {
        $b = $this->baris('SELECT tanggal FROM ' . $this->q($this->t->harga) . ' WHERE kode = ? AND produk_id = ?', [$kode, $p->id]);
        if ($b === []) {
            return;
        }
        $this->jalankan('DELETE FROM ' . $this->q($this->t->harga) . ' WHERE kode = ? AND produk_id = ?', [$kode, $p->id]);
        $this->catat($p->lingkup, self::HARGA, $p->kode, $p->nama, self::HAPUS, (string) $b[0]['tanggal'], $pelakuId, $ip);
    }

    /** @return array<string, mixed>|null satu catatan harga produk ini (untuk memeriksa hak hapus) */
    public function hargaKode(Produk $p, string $kode): ?array
    {
        if (! self::kodeSah($kode)) {
            return null;
        }
        $b = $this->baris($this->sqlHarga() . ' WHERE h.kode = ? AND h.produk_id = ?', [$kode, $p->id]);

        return $b === [] ? null : self::barisHarga($b[0]);
    }

    /**
     * Ringkasan harga produk (hanya rupiah): harga terakhir, termurah dan rata-rata dalam 90 hari terakhir, harga per
     * satuan dasar. Sumbernya catatan harga manual di Pasar ditambah $pembelian (pembelian user yang sedang login dari
     * modul lain, lihat HargaPembelian). Setiap harga membawa 'sumber': 'catatan' atau 'pembelian'.
     *
     * @param list<array{harga: int, mata_uang: string, tanggal: string, merchant: string}> $pembelian
     * @return array{terakhir: ?array<string, mixed>, terendah: ?array<string, mixed>, rata: ?int, jumlah: int, dasar: ?int, labelDasar: string}
     */
    public function ringkasanHarga(Produk $p, string $hariIni = '', array $pembelian = []): array
    {
        $hariIni = $hariIni !== '' ? $hariIni : gmdate('Y-m-d');
        $dari    = (new DateTimeImmutable($hariIni))->modify('-' . self::HARI_RINGKASAN . ' days')->format('Y-m-d');
        $semua   = [];
        foreach ($pembelian as $h) {
            $semua[] = $h + ['sumber' => 'pembelian'];
        }
        foreach ($this->harga($p, 500) as $h) {
            $semua[] = $h + ['sumber' => 'catatan'];
        }
        $semua = array_values(array_filter($semua, static fn (array $h): bool => $h['mata_uang'] === 'IDR'));
        // Terbaru dulu; pada tanggal yang sama pembelian sendiri lebih dulu (urutan stabil dari penggabungan di atas).
        usort($semua, static fn (array $x, array $y): int => strcmp($y['tanggal'], $x['tanggal']));
        $baru    = array_values(array_filter($semua, static fn (array $h): bool => $h['tanggal'] >= $dari));
        $terendah = null;
        foreach ($baru as $h) {
            if ($terendah === null || $h['harga'] < $terendah['harga']) {
                $terendah = $h;
            }
        }
        $terakhir = $semua[0] ?? null;

        return [
            'terakhir'   => $terakhir,
            'terendah'   => $terendah,
            'rata'       => $baru === [] ? null : (int) round(array_sum(array_column($baru, 'harga')) / count($baru)),
            'jumlah'     => count($baru),
            'dasar'      => $terakhir === null ? null : Satuan::hargaDasar($terakhir['harga'], $p->satuan, $p->ukuran),
            'labelDasar' => Satuan::labelDasar($p->satuan),
        ];
    }

    // ---------------------------------------------------------------- riwayat

    /**
     * Perubahan terbaru di Pasar website ini.
     *
     * @return list<array{sasaran: string, sasaran_kode: string, nama: string, peristiwa: string, keterangan: string, pelaku: string, waktu: string}>
     */
    public function riwayat(string $lingkup, int $batas = 50, string $sasaranKode = ''): array
    {
        $r = $this->q($this->t->riwayat);
        $u = $this->q($this->t->user);
        $sql   = "SELECT r.*, u.nama AS pelaku_nama FROM {$r} r LEFT JOIN {$u} u ON u.id = r.pelaku_id WHERE r.lingkup = ?";
        $nilai = [$lingkup];
        if ($sasaranKode !== '') {
            $sql    .= ' AND r.sasaran_kode = ?';
            $nilai[] = $sasaranKode;
        }

        return array_map(static fn (array $b): array => [
            'sasaran'      => (string) $b['sasaran'],
            'sasaran_kode' => (string) ($b['sasaran_kode'] ?? ''),
            'nama'         => (string) ($b['nama'] ?? ''),
            'peristiwa'    => (string) $b['peristiwa'],
            'keterangan'   => (string) ($b['keterangan'] ?? ''),
            'pelaku'       => (string) ($b['pelaku_nama'] ?? ''),
            'waktu'        => (string) $b['waktu'],
        ], $this->baris($sql . ' ORDER BY r.waktu DESC, r.id DESC' . self::batas($batas), $nilai));
    }

    // ---------------------------------------------------------------- bantuan

    /** @return array{0: string, 1: list<mixed>} */
    private function saringUsaha(string $lingkup, string $cari, ?string $sifat): array
    {
        $saring = 'u.lingkup = ?';
        $nilai  = [$lingkup];
        if ($sifat === 'merchant' || $sifat === 'pembuat') {
            $saring .= " AND u.{$sifat} = 1";
        }
        if (trim($cari) !== '') {
            $saring .= " AND LOWER(u.nama) LIKE ? ESCAPE '!'";
            $nilai[]  = self::pola($cari);
        }

        return [$saring, $nilai];
    }

    /** @return array{0: string, 1: list<mixed>} */
    private function saringProduk(string $lingkup, string $cari): array
    {
        $saring = 'p.lingkup = ?';
        $nilai  = [$lingkup];
        if (trim($cari) !== '') {
            $pola    = self::pola($cari);
            $saring .= " AND (LOWER(p.nama) LIKE ? ESCAPE '!' OR LOWER(COALESCE(p.merek, '')) LIKE ? ESCAPE '!' OR LOWER(COALESCE(b.nama, '')) LIKE ? ESCAPE '!'"
                . ($this->seriTersedia() ? " OR LOWER(COALESCE(p.seri, '')) LIKE ? ESCAPE '!')" : ')');
            array_push($nilai, $pola, $pola, $pola, ...($this->seriTersedia() ? [$pola] : []));
        }

        return [$saring, $nilai];
    }

    private function sqlProduk(string $tambahan = ''): string
    {
        return 'SELECT p.*, b.nama AS pembuat_nama' . $tambahan . ' FROM ' . $this->q($this->t->produk) . ' p LEFT JOIN ' . $this->q($this->t->usaha) . ' b ON b.id = p.pembuat_id';
    }

    private function sqlHarga(): string
    {
        return 'SELECT h.*, u.nama AS merchant_nama, u.kode AS merchant_kode, l.nama AS lokasi_nama, l.kota AS lokasi_kota, l.alamat AS lokasi_alamat, l.lintang AS lokasi_lintang, us.nama AS pencatat_nama'
            . ' FROM ' . $this->q($this->t->harga) . ' h'
            . ' LEFT JOIN ' . $this->q($this->t->usaha) . ' u ON u.id = h.usaha_id'
            . ' LEFT JOIN ' . $this->q($this->t->lokasi) . ' l ON l.id = h.lokasi_id'
            . ' LEFT JOIN ' . $this->q($this->t->user) . ' us ON us.id = h.dibuat_oleh';
    }

    /**
     * Harga manual terakhir per produk (opsional: hanya di satu merchant).
     *
     * @param list<int> $produkId
     * @return array<int, array<string, mixed>>
     */
    private function hargaTerakhir(array $produkId, ?Usaha $merchant = null): array
    {
        if ($produkId === []) {
            return [];
        }
        $tanda = implode(', ', array_fill(0, count($produkId), '?'));
        $sql   = $this->sqlHarga() . " WHERE h.produk_id IN ({$tanda})";
        $nilai = $produkId;
        if ($merchant !== null) {
            $sql    .= ' AND h.usaha_id = ?';
            $nilai[] = $merchant->id;
        }
        $hasil = [];
        foreach ($this->baris($sql . ' ORDER BY h.tanggal DESC, h.id DESC', $nilai) as $b) {
            $hasil[(int) $b['produk_id']] ??= self::barisHarga($b);
        }

        return $hasil;
    }

    /** @return array{kode: string, harga: int, mata_uang: string, tanggal: string, catatan: string, merchant: string, merchant_kode: string, lokasi: string, pencatat: string, dibuat_oleh: ?int} */
    private static function barisHarga(array $b): array
    {
        return [
            'kode'          => (string) $b['kode'],
            'harga'         => (int) $b['harga'],
            'mata_uang'     => (string) $b['mata_uang'],
            'tanggal'       => substr((string) $b['tanggal'], 0, 10),
            'catatan'       => (string) ($b['catatan'] ?? ''),
            'merchant'      => (string) ($b['merchant_nama'] ?? ''),
            'merchant_kode' => (string) ($b['merchant_kode'] ?? ''),
            'lokasi'        => ($b['lokasi_nama'] ?? null) !== null || ($b['lokasi_kota'] ?? null) !== null || ($b['lokasi_alamat'] ?? null) !== null || ($b['lokasi_lintang'] ?? null) !== null
                ? self::judulLokasi(['nama' => $b['lokasi_nama'] ?? '', 'kota' => $b['lokasi_kota'] ?? '', 'alamat' => $b['lokasi_alamat'] ?? ''])
                : '',
            'pencatat'      => (string) ($b['pencatat_nama'] ?? ''),
            'dibuat_oleh'   => $b['dibuat_oleh'] === null ? null : (int) $b['dibuat_oleh'],
        ];
    }

    /** @return array{kode: string, nama: string, alamat: string, kota: string, kota_id: ?int, lintang: ?float, bujur: ?float, dibuat_oleh: ?int} */
    private static function barisLokasi(array $b): array
    {
        return [
            'kode'        => (string) $b['kode'],
            'nama'        => (string) ($b['nama'] ?? ''),
            'alamat'      => (string) ($b['alamat'] ?? ''),
            'kota'        => (string) ($b['kota'] ?? ''),
            'kota_id'     => $b['kota_id'] === null ? null : (int) $b['kota_id'],
            'lintang'     => $b['lintang'] === null ? null : (float) $b['lintang'],
            'bujur'       => $b['bujur'] === null ? null : (float) $b['bujur'],
            'dibuat_oleh' => $b['dibuat_oleh'] === null ? null : (int) $b['dibuat_oleh'],
        ];
    }

    /** @param array<string, mixed>|null $harga */
    private static function saran(Produk $p, bool $tersedia, ?array $harga, string $cari): array
    {
        return [
            'kode'     => $p->kode,
            'nama'     => $p->namaLengkap(),
            'teks'     => (string) $p->pembuat,
            'tersedia' => $tersedia,
            'satuan'   => $p->satuan,
            'ukuran'   => $p->ukuran,
            'harga'    => $harga['harga'] ?? null,
            'gambar'   => $p->gambar,
            'awal'     => self::diawali($p->nama, $cari),
        ];
    }

    private static function diawali(string $nama, string $cari): bool
    {
        $cari = mb_strtolower(trim($cari));

        return $cari !== '' && str_starts_with(mb_strtolower($nama), $cari);
    }

    /** Pola LIKE "mengandung", huruf kecil, dengan tanda ! sebagai pelolos % _ !. */
    private static function pola(string $cari): string
    {
        return '%' . strtr(mb_strtolower(trim($cari)), ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
    }

    private static function batas(int $batas): string
    {
        return ' LIMIT ' . max(1, min($batas, 1000));
    }

    /** @return array{0: ?float, 1: ?float} */
    private static function titik(mixed $lintang, mixed $bujur): array
    {
        $kosong = static fn (mixed $n): bool => $n === null || (is_string($n) && trim($n) === '');
        if ($kosong($lintang) && $kosong($bujur)) {
            return [null, null];
        }
        $lat = is_string($lintang) ? str_replace(',', '.', trim($lintang)) : $lintang;
        $lng = is_string($bujur) ? str_replace(',', '.', trim($bujur)) : $bujur;
        if (! is_numeric($lat) || ! is_numeric($lng) || abs((float) $lat) > 90 || abs((float) $lng) > 180) {
            throw new GagalPasar('Titik peta tidak sah: lintang -90 sampai 90, bujur -180 sampai 180.');
        }

        return [round((float) $lat, 7), round((float) $lng, 7)];
    }

    private static function ukuran(mixed $n): ?float
    {
        if ($n === null || (is_string($n) && trim($n) === '')) {
            return null;
        }
        if (is_string($n)) {
            $n = self::angkaIndonesia(trim($n));
        }
        if (! is_numeric($n) || (float) $n <= 0 || (float) $n > 9999999) {
            throw new GagalPasar('Ukuran harus angka lebih dari nol, mis. 2 atau 0,5.');
        }

        return round((float) $n, 4);
    }

    /**
     * Angka tulisan Indonesia atau biasa: "1.000,5" -> "1000.5", "0,5" -> "0.5", "1.000" -> "1000", "0.5" -> "0.5".
     */
    public static function angkaIndonesia(string $s): string
    {
        if (str_contains($s, ',')) {
            return str_replace(',', '.', str_replace('.', '', $s));
        }

        return preg_match('/^\d{1,3}(\.\d{3})+$/', $s) === 1 ? str_replace('.', '', $s) : $s;
    }

    /** Teks satu baris: spasi dirapatkan, panjang dibatasi. */
    private static function teks(mixed $nilai, int $maks, string $label, bool $wajib = false): string
    {
        $s = is_string($nilai) ? trim((string) preg_replace('/\s+/u', ' ', $nilai)) : '';
        if ($wajib && $s === '') {
            throw new GagalPasar("{$label} wajib diisi.");
        }
        if (mb_strlen($s) > $maks) {
            throw new GagalPasar("{$label} paling panjang {$maks} karakter.");
        }

        return $s;
    }

    /** Teks beberapa baris: baris kosong berderet jadi satu. */
    private static function teksBaris(mixed $nilai, int $maks, string $label): string
    {
        $s = is_string($nilai) ? str_replace("\r", '', $nilai) : '';
        $s = trim((string) preg_replace(["/[ \t]+/u", "/\n{3,}/"], [' ', "\n\n"], $s));
        if (mb_strlen($s) > $maks) {
            throw new GagalPasar("{$label} paling panjang {$maks} karakter.");
        }

        return $s;
    }

    private function catat(string $lingkup, string $sasaran, string $kode, string $nama, string $peristiwa, string $keterangan, ?int $pelakuId, string $ip): void
    {
        $this->jalankan(
            'INSERT INTO ' . $this->q($this->t->riwayat) . ' (lingkup, sasaran, sasaran_kode, nama, peristiwa, keterangan, pelaku_id, ip, waktu) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$lingkup, $sasaran, $kode, mb_substr($nama, 0, self::PANJANG_NAMA), $peristiwa, $keterangan === '' ? null : mb_substr($keterangan, 0, 255), $pelakuId, $ip === '' ? null : substr($ip, 0, 45), self::sekarang()],
        );
    }

    private static function sekarang(): string
    {
        return gmdate('Y-m-d H:i:s');
    }

    private function q(string $nama): string
    {
        return $this->db->getPlatform()->quoteIdentifier($nama);
    }

    /** @param list<mixed> $nilai */
    private function jalankan(string $sql, array $nilai = []): void
    {
        $this->db->query($sql, $nilai === [] ? Adapter::QUERY_MODE_EXECUTE : $nilai);
    }

    /**
     * @param list<mixed> $nilai
     * @return list<array<string, mixed>>
     */
    private function baris(string $sql, array $nilai = []): array
    {
        $hasil = [];
        foreach ($this->db->query($sql, $nilai === [] ? Adapter::QUERY_MODE_EXECUTE : $nilai) as $r) {
            $hasil[] = is_array($r) ? $r : (array) $r->getArrayCopy();
        }

        return $hasil;
    }

    private function transaksiDb(callable $kerja): mixed
    {
        $koneksi = $this->db->getDriver()->getConnection();
        $pdo     = $koneksi->getResource();
        if (($pdo instanceof \PDO && $pdo->inTransaction()) || $koneksi->inTransaction()) {
            return $kerja();
        }
        $koneksi->beginTransaction();
        try {
            $hasil = $kerja();
            $koneksi->commit();

            return $hasil;
        } catch (Throwable $e) {
            $koneksi->rollback();
            throw $e;
        }
    }
}
