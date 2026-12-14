<?php

declare(strict_types=1);

namespace AdeMS\Pasar\Handler;

use AdeMS\Dapur\User\Sesi;
use AdeMS\Dapur\User\User;
use AdeMS\Pasar\KelolaPasar;
use Laminas\Diactoros\Response\EmptyResponse;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Halaman Merchant: daftar usaha di website ini (?tampil=merchant bawaan, pembuat, atau semua; ?cari=) dan form
 * menambah usaha.
 *
 * Aksi (POST): simpan (usaha baru, dengan cabang pertama dari isian lokasi_nama, lokasi_alamat, lokasi_kota,
 * lokasi_kota_id, lokasi_lintang, lokasi_bujur bila diisi). Dengan json=1 dijawab {kode, nama} atau {galat}.
 */
final class MerchantHandler extends HandlerPasar
{
    public const TAMPIL = ['merchant' => 'Merchant', 'pembuat' => 'Pembuat', 'semua' => 'Semua'];

    /** Pilihan urutan daftar: kunci => teks. */
    public const URUT = ['nama' => 'Nama (A–Z)', 'terbaru' => 'Terbaru ditambahkan', 'produk' => 'Paling banyak produk'];

    protected function tampil(ServerRequestInterface $request, User $user, array $pesan): ResponseInterface
    {
        $q      = $request->getQueryParams();
        $cari   = is_string($q['cari'] ?? null) ? mb_substr(trim($q['cari']), 0, 100) : '';
        $tampil = is_string($q['tampil'] ?? null) && isset(self::TAMPIL[$q['tampil']]) ? $q['tampil'] : 'merchant';
        $urut   = is_string($q['urut'] ?? null) && isset(self::URUT[$q['urut']]) ? $q['urut'] : 'nama';

        return $this->penyaji->halaman('pasar::merchant', $request, $pesan + $this->data() + [
            'daftar' => $this->pasar->daftarUsaha($this->lingkup, $cari, $tampil === 'semua' ? null : $tampil, KelolaPasar::BATAS_DAFTAR, $urut),
            'cari'   => $cari,
            'urut'   => $urut,
            'tampil' => $tampil,
        ]);
    }

    protected function kirim(ServerRequestInterface $request, User $user, Sesi $sesi, array $isi): ResponseInterface
    {
        if (($isi['aksi'] ?? null) !== 'simpan') {
            return new EmptyResponse(400);
        }

        $lokasi = [];
        foreach (['nama', 'alamat', 'kota', 'kota_id', 'lintang', 'bujur'] as $k) {
            $lokasi[$k] = self::teks($isi, 'lokasi_' . $k);
        }
        $u = $this->pasar->tambahUsaha($this->lingkup, [
            'nama'       => self::teks($isi, 'nama'),
            'merchant'   => self::json($isi) || self::centang($isi, 'merchant'),
            'pembuat'    => self::centang($isi, 'pembuat'),
            'daring'     => self::centang($isi, 'daring'),
            'situs'      => self::teks($isi, 'situs'),
            'keterangan' => self::teks($isi, 'keterangan'),
        ], $lokasi, $user->id, self::ip($request));

        if (self::json($isi)) {
            return new JsonResponse(['kode' => $u->kode, 'nama' => $u->nama]);
        }

        $galat = $this->gambarDariForm($request, $user, $u, $isi);

        return $this->alihkan($sesi, $this->alamat['merchant'] . '/' . $u->kode, "{$u->nama} ditambahkan.", $galat);
    }
}
