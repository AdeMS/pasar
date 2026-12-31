<?php

declare(strict_types=1);

namespace AdeMS\Pasar\Handler;

use AdeMS\Dapur\User\Sesi;
use AdeMS\Dapur\User\User;
use AdeMS\Pasar\GagalPasar;
use AdeMS\Pasar\KelolaPasar;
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
    /** Pilihan urutan daftar: kunci => teks. */
    public const URUT = ['nama' => 'Nama (A–Z)', 'terbaru' => 'Terbaru ditambahkan', 'merchant' => 'Paling banyak merchant'];

    protected function tampil(ServerRequestInterface $request, User $user, array $pesan): ResponseInterface
    {
        $q        = $request->getQueryParams();
        $cari     = is_string($q['cari'] ?? null) ? mb_substr(trim($q['cari']), 0, 100) : '';
        $merchant = is_string($q['merchant'] ?? null) ? $this->pasar->usaha($this->lingkup, $q['merchant']) : null;
        $urut     = is_string($q['urut'] ?? null) && isset(self::URUT[$q['urut']]) ? $q['urut'] : 'nama';

        $daftar = $this->pasar->daftarProduk($this->lingkup, $cari, $merchant, null, KelolaPasar::BATAS_DAFTAR, $urut);
        $daftar = $this->denganPembelian($request, $daftar);

        return $this->penyaji->halaman('pasar::produk', $request, $pesan + $this->data() + [
            'daftar'   => $daftar,
            'cari'     => $cari,
            'urut'     => $urut,
            'merchant' => $merchant,
            'buka'     => isset($q['tambah']),
        ]);
    }

    /**
     * Produk tanpa catatan harga diberi harga pembelian terakhir user ini (bila ada modul sumber pembelian),
     * ditandai 'sumber' => 'pembelian'. Harga dari catatan diberi 'sumber' => 'catatan'.
     *
     * @param list<array{produk: \AdeMS\Pasar\Produk, merchant: int, harga: ?array<string, mixed>}> $daftar
     * @return list<array{produk: \AdeMS\Pasar\Produk, merchant: int, harga: ?array<string, mixed>}>
     */
    private function denganPembelian(ServerRequestInterface $request, array $daftar): array
    {
        $kosong = [];
        foreach ($daftar as $i => $b) {
            if ($b['harga'] !== null) {
                $daftar[$i]['harga']['sumber'] = 'catatan';
            } else {
                $kosong[] = $b['produk']->kode;
            }
        }
        if ($kosong === [] || $this->pembelian === null) {
            return $daftar;
        }
        try {
            $terakhir = $this->pembelian->terakhir($request, $kosong);
        } catch (\Throwable $e) {
            error_log('adems/pasar: harga pembelian tidak terbaca: ' . $e->getMessage());

            return $daftar;
        }
        foreach ($daftar as $i => $b) {
            $h = $terakhir[$b['produk']->kode] ?? null;
            if ($b['harga'] === null && $h !== null && ($h['mata_uang'] ?? 'IDR') === 'IDR') {
                $daftar[$i]['harga'] = $h + ['sumber' => 'pembelian'];
            }
        }

        return $daftar;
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

        $galat = $this->gambarDariForm($request, $user, $p, $isi);

        return $this->alihkan($sesi, $this->alamat['produk'] . '/' . $p->kode, "{$p->nama} ditambahkan.", $galat);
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
        // Seri hanya ikut bila form mengirimnya (form lama dan modul lain tidak mengosongkannya).
        if (array_key_exists('seri', $isi)) {
            $hasil['seri'] = self::teks($isi, 'seri');
        }

        return $hasil;
    }
}
