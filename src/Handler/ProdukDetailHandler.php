<?php

declare(strict_types=1);

namespace AdeMS\Pasar\Handler;

use AdeMS\Dapur\User\Sesi;
use AdeMS\Dapur\User\User;
use AdeMS\Pasar\GagalPasar;
use AdeMS\Pasar\Produk;
use AdeMS\Pasar\Tampilan;
use Laminas\Diactoros\Response\EmptyResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Halaman satu produk: data produk, ringkasan harga, catatan harga manual, dan merchant yang menjualnya.
 *
 * Aksi (POST): ubah, hapus (pembuat entri atau admin website), harga (catat harga; siapa saja), harga_hapus (pencatat
 * atau admin), tersedia (catat dijual di merchant; siapa saja), tersedia_lepas (admin website).
 */
final class ProdukDetailHandler extends HandlerPasar
{
    protected function tampil(ServerRequestInterface $request, User $user, array $pesan): ResponseInterface
    {
        $p = $this->produk($request);
        if ($p === null) {
            return $this->penyaji->halaman('pasar::tidak-ada', $request, $this->data() + ['apa' => 'Produk'], 404);
        }

        $harga = $this->pasar->harga($p);
        foreach ($harga as $i => $h) {
            $harga[$i]['boleh'] = $this->boleh($request, $user, $h['dibuat_oleh']);
        }

        // Pembelian user ini dari modul lain (mis. transaksi di Uang AdeMS); kegagalan sumber itu tidak menggagalkan halaman.
        $pembelian = [];
        if ($this->pembelian !== null) {
            try {
                $pembelian = $this->pembelian->pembelian($request, $p->kode);
            } catch (\Throwable $e) {
                error_log('adems-pasar: harga pembelian tidak terbaca: ' . $e->getMessage());
            }
        }

        return $this->penyaji->halaman('pasar::produk-detail', $request, $pesan + $this->data() + [
            'produk'    => $p,
            'boleh'     => $this->boleh($request, $user, $p->dibuatOleh),
            'gambarSiap' => $this->gambar !== null && $this->pasar->gambarTersedia(),
            'seriSiap'   => $this->pasar->seriTersedia(),
            'admin'     => $this->adminWebsite($request),
            'ringkasan' => $this->pasar->ringkasanHarga($p, $this->hariIni(), $pembelian),
            'pembelian' => $pembelian,
            'adaSumberPembelian' => $this->pembelian !== null,
            'harga'     => $harga,
            'merchant'  => $this->pasar->merchantProduk($p),
            'pembuatKode' => $p->pembuatId === null ? null : $this->pasar->usahaId($p->pembuatId)?->kode,
            'riwayat'   => $this->pasar->riwayat($this->lingkup, 20, $p->kode),
        ]);
    }

    protected function kirim(ServerRequestInterface $request, User $user, Sesi $sesi, array $isi): ResponseInterface
    {
        $p = $this->produk($request);
        if ($p === null) {
            return new EmptyResponse(404);
        }
        $alamat = $this->alamat['produk'] . '/' . $p->kode;
        $ip     = self::ip($request);

        switch ($isi['aksi'] ?? null) {
            case 'gambar':
            case 'hapus_gambar':
                return $this->alihkan($sesi, $alamat, $this->kirimGambar($request, $user, $p, (string) $isi['aksi']));

            case 'ubah':
                $this->wajibBoleh($request, $user, $p->dibuatOleh);
                $p = $this->pasar->simpanProduk($this->lingkup, $p, ProdukHandler::isiProduk($isi), $user->id, $ip);

                return $this->alihkan($sesi, $alamat, "{$p->nama} disimpan.", $this->gambarDariForm($request, $user, $p, $isi));

            case 'hapus':
                $this->wajibBoleh($request, $user, $p->dibuatOleh);
                $this->pasar->hapusProduk($p, $user->id, $ip);
                $this->gambar?->hapus($p->gambar);

                return $this->alihkan($sesi, $this->alamat['produk'], "{$p->nama} dihapus.");

            case 'harga':
                $sen = Tampilan::bacaHarga(self::teks($isi, 'harga')) ?? throw new GagalPasar('Harga harus berupa angka, mis. 38.000.');
                $this->pasar->catatHarga($p, [
                    'harga'    => $sen,
                    'tanggal'  => self::teks($isi, 'tanggal'),
                    'merchant' => self::teks($isi, 'merchant'),
                    'lokasi'   => self::teks($isi, 'lokasi'),
                    'catatan'  => self::teks($isi, 'catatan'),
                ], $user->id, $ip, $this->hariIni());

                return $this->alihkan($sesi, $alamat, 'Harga dicatat.');

            case 'harga_hapus':
                $h = $this->pasar->hargaKode($p, self::teks($isi, 'kode')) ?? throw new GagalPasar('Catatan harga tidak ditemukan.');
                $this->wajibBoleh($request, $user, $h['dibuat_oleh']);
                $this->pasar->hapusHarga($p, $h['kode'], $user->id, $ip);

                return $this->alihkan($sesi, $alamat, 'Catatan harga dihapus.');

            case 'tersedia':
                $u = $this->pasar->usaha($this->lingkup, self::teks($isi, 'merchant')) ?? throw new GagalPasar('Merchant tidak ditemukan.');
                $baru = $this->pasar->tandaiTersedia($u, $p, $user->id, $ip);

                return $this->alihkan($sesi, $alamat, $baru ? "{$p->nama} dicatat dijual di {$u->nama}." : null);

            case 'tersedia_lepas':
                $this->wajibBoleh($request, $user, null);
                $u = $this->pasar->usaha($this->lingkup, self::teks($isi, 'merchant')) ?? throw new GagalPasar('Merchant tidak ditemukan.');
                $this->pasar->lepasTersedia($u, $p, $user->id, $ip);

                return $this->alihkan($sesi, $alamat, "{$p->nama} tidak lagi dicatat dijual di {$u->nama}.");
        }

        return new EmptyResponse(400);
    }

    private function produk(ServerRequestInterface $request): ?Produk
    {
        $kode = $request->getAttribute('kode');

        return is_string($kode) ? $this->pasar->produk($this->lingkup, $kode) : null;
    }

    private function hariIni(): string
    {
        return (new \DateTimeImmutable('now', $this->zona))->format('Y-m-d');
    }
}
