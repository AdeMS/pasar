<?php

declare(strict_types=1);

namespace AdeMS\Pasar\Handler;

use AdeMS\Dapur\User\Sesi;
use AdeMS\Dapur\User\User;
use AdeMS\Pasar\GagalPasar;
use AdeMS\Pasar\KelolaPasar;
use AdeMS\Pasar\Usaha;
use Laminas\Diactoros\Response\EmptyResponse;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Halaman satu usaha: data usaha, cabang (dengan peta), produk yang dijual, dan produk buatannya.
 *
 * Aksi (POST): ubah, hapus (usaha; pembuat entri atau admin website), lokasi (tambah/ubah cabang; ubah dan hapus
 * cabang: pembuat cabang atau admin), lokasi_hapus, tersedia (catat produk dijual di sini; siapa saja),
 * tersedia_lepas (admin website). Aksi lokasi dengan json=1 dijawab {kode, nama} atau {galat}.
 */
final class MerchantDetailHandler extends HandlerPasar
{
    /** Penanda untuk modul lain (mis. Uang AdeMS): cabang bisa ditambah dari form modul itu lewat JSON. */
    public const CABANG_JSON = true;

    protected function tampil(ServerRequestInterface $request, User $user, array $pesan): ResponseInterface
    {
        $u = $this->usaha($request);
        if ($u === null) {
            return $this->penyaji->halaman('pasar::tidak-ada', $request, $this->data() + ['apa' => 'Merchant'], 404);
        }

        $lokasi = $this->pasar->lokasi($u);
        foreach ($lokasi as $i => $l) {
            $lokasi[$i]['boleh'] = $this->boleh($request, $user, $l['dibuat_oleh']);
        }

        return $this->penyaji->halaman('pasar::merchant-detail', $request, $pesan + $this->data() + [
            'usaha'    => $u,
            'boleh'    => $this->boleh($request, $user, $u->dibuatOleh),
            'gambarSiap' => $this->gambar !== null && $this->pasar->gambarTersedia(),
            'admin'    => $this->adminWebsite($request),
            'lokasi'   => $lokasi,
            'dijual'   => $u->merchant ? $this->pasar->daftarProduk($this->lingkup, '', $u) : [],
            'dibuat'   => $u->pembuat ? $this->pasar->daftarProduk($this->lingkup, '', null, $u) : [],
            'riwayat'  => $this->pasar->riwayat($this->lingkup, 20, $u->kode),
        ]);
    }

    protected function kirim(ServerRequestInterface $request, User $user, Sesi $sesi, array $isi): ResponseInterface
    {
        $u = $this->usaha($request);
        if ($u === null) {
            return new EmptyResponse(404);
        }
        $alamat = $this->alamat['merchant'] . '/' . $u->kode;
        $ip     = self::ip($request);

        switch ($isi['aksi'] ?? null) {
            case 'gambar':
            case 'hapus_gambar':
                return $this->alihkan($sesi, $alamat, $this->kirimGambar($request, $user, $u, (string) $isi['aksi']));

            case 'ubah':
                $this->wajibBoleh($request, $user, $u->dibuatOleh);
                $u = $this->pasar->simpanUsaha($this->lingkup, $u, [
                    'nama'       => self::teks($isi, 'nama'),
                    'merchant'   => self::centang($isi, 'merchant'),
                    'pembuat'    => self::centang($isi, 'pembuat'),
                    'daring'     => self::centang($isi, 'daring'),
                    'situs'      => self::teks($isi, 'situs'),
                    'keterangan' => self::teks($isi, 'keterangan'),
                ], $user->id, $ip);

                return $this->alihkan($sesi, $alamat, "{$u->nama} disimpan.", $this->gambarDariForm($request, $user, $u, $isi));

            case 'hapus':
                $this->wajibBoleh($request, $user, $u->dibuatOleh);
                $this->pasar->hapusUsaha($u, $user->id, $ip);
                $this->gambar?->hapus($u->gambar);

                return $this->alihkan($sesi, $this->alamat['merchant'], "{$u->nama} dihapus.");

            case 'lokasi':
                $kode = self::teks($isi, 'kode');
                if ($kode !== '') {
                    $lama = $this->pasar->lokasiKode($u, $kode) ?? throw new GagalPasar('Cabang tidak ditemukan.');
                    $this->wajibBoleh($request, $user, $lama['dibuat_oleh']);
                }
                $hasil = $this->pasar->simpanLokasi($u, $kode === '' ? null : $kode, [
                    'nama'    => self::teks($isi, 'nama'),
                    'alamat'  => self::teks($isi, 'alamat'),
                    'kota'    => self::teks($isi, 'kota'),
                    'kota_id' => self::teks($isi, 'kota_id'),
                    'lintang' => self::teks($isi, 'lintang'),
                    'bujur'   => self::teks($isi, 'bujur'),
                ], $user->id, $ip);

                if (self::json($isi)) {
                    return new JsonResponse(['kode' => $hasil, 'nama' => KelolaPasar::judulLokasi($this->pasar->lokasiKode($u, $hasil) ?? [])]);
                }

                return $this->alihkan($sesi, $alamat, $kode === '' ? 'Cabang ditambahkan.' : 'Cabang disimpan.');

            case 'lokasi_hapus':
                $lama = $this->pasar->lokasiKode($u, self::teks($isi, 'kode')) ?? throw new GagalPasar('Cabang tidak ditemukan.');
                $this->wajibBoleh($request, $user, $lama['dibuat_oleh']);
                $this->pasar->hapusLokasi($u, $lama['kode'], $user->id, $ip);

                return $this->alihkan($sesi, $alamat, 'Cabang dihapus.');

            case 'tersedia':
                $p = $this->pasar->produk($this->lingkup, self::teks($isi, 'produk')) ?? throw new GagalPasar('Produk tidak ditemukan.');
                $baru = $this->pasar->tandaiTersedia($u, $p, $user->id, $ip);

                return $this->alihkan($sesi, $alamat, $baru ? "{$p->nama} dicatat dijual di {$u->nama}." : null);

            case 'tersedia_lepas':
                $this->wajibBoleh($request, $user, null);
                $p = $this->pasar->produk($this->lingkup, self::teks($isi, 'produk')) ?? throw new GagalPasar('Produk tidak ditemukan.');
                $this->pasar->lepasTersedia($u, $p, $user->id, $ip);

                return $this->alihkan($sesi, $alamat, "{$p->nama} tidak lagi dicatat dijual di {$u->nama}.");
        }

        return new EmptyResponse(400);
    }

    private function usaha(ServerRequestInterface $request): ?Usaha
    {
        $kode = $request->getAttribute('kode');

        return is_string($kode) ? $this->pasar->usaha($this->lingkup, $kode) : null;
    }

}
