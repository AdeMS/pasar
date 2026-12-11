<?php

declare(strict_types=1);

namespace AdeMS\Pasar\Handler;

use AdeMS\Dapur\User\Sesi;
use AdeMS\Dapur\User\User;
use AdeMS\Pasar\GagalPasar;
use AdeMS\Pasar\Produk;
use Laminas\Diactoros\Response\EmptyResponse;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Halaman Produk: daftar produk (?cari=, ?merchant=<kode> hanya yang dijual merchant itu) dan form menambah produk.
 *
 * Aksi (POST): simpan (produk baru; bila 'merchant' diisi, produk sekalian dicatat dijual di merchant itu). Dengan
 * json=1 dijawab {kode, nama, satuan, ukuran} atau {galat}.
 */
final class ProdukHandler extends HandlerPasar
{
    protected function tampil(ServerRequestInterface $request, User $user, array $pesan): ResponseInterface
    {
        $q        = $request->getQueryParams();
        $cari     = is_string($q['cari'] ?? null) ? mb_substr(trim($q['cari']), 0, 100) : '';
        $merchant = is_string($q['merchant'] ?? null) ? $this->pasar->usaha($this->lingkup, $q['merchant']) : null;

        return $this->penyaji->halaman('pasar::produk', $request, $pesan + $this->data() + [
            'daftar'   => $this->pasar->daftarProduk($this->lingkup, $cari, $merchant),
            'cari'     => $cari,
            'merchant' => $merchant,
            'buka'     => isset($q['tambah']),
        ]);
    }

    protected function kirim(ServerRequestInterface $request, User $user, Sesi $sesi, array $isi): ResponseInterface
    {
        if (($isi['aksi'] ?? null) !== 'simpan') {
            return new EmptyResponse(400);
        }
        $merchant = null;
        if (self::teks($isi, 'merchant') !== '') {
            $merchant = $this->pasar->usaha($this->lingkup, self::teks($isi, 'merchant')) ?? throw new GagalPasar('Merchant tidak ditemukan.');
        }

        $p = $this->pasar->simpanProduk($this->lingkup, null, self::isiProduk($isi), $user->id, self::ip($request));
        if ($merchant !== null) {
            $this->pasar->tandaiTersedia($merchant, $p, $user->id, self::ip($request));
        }

        if (self::json($isi)) {
            return new JsonResponse(['kode' => $p->kode, 'nama' => $p->namaLengkap(), 'satuan' => $p->satuan, 'ukuran' => $p->ukuran]);
        }

        return $this->alihkan($sesi, $this->alamat['produk'] . '/' . $p->kode, "{$p->nama} ditambahkan.");
    }

    /**
     * @param array<mixed> $isi
     * @return array<string, string>
     */
    public static function isiProduk(array $isi): array
    {
        $hasil = [];
        foreach (['nama', 'pembuat', 'merek', 'satuan', 'ukuran', 'keterangan'] as $k) {
            $hasil[$k] = self::teks($isi, $k);
        }

        return $hasil;
    }
}
