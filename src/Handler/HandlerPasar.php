<?php

declare(strict_types=1);

namespace AdeMS\Pasar\Handler;

use AdeMS\Dapur\User\DaftarUser;
use AdeMS\Dapur\User\Middleware\WajibMasukMiddleware;
use AdeMS\Dapur\User\PenyajiHalaman;
use AdeMS\Dapur\User\Sesi;
use AdeMS\Dapur\User\TokenCsrf;
use AdeMS\Dapur\User\User;
use AdeMS\Pasar\GagalPasar;
use AdeMS\Pasar\GambarPasar;
use AdeMS\Pasar\HargaPembelian;
use AdeMS\Pasar\KelolaPasar;
use DateTimeZone;
use Laminas\Diactoros\Response\EmptyResponse;
use Laminas\Diactoros\Response\JsonResponse;
use Laminas\Diactoros\Response\RedirectResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Bagian yang sama untuk halaman Pasar: tabel sudah dipasang, user yang masuk, token CSRF, pesan sesudah menyimpan
 * (disimpan di session dan tampil sekali), dan siapa yang boleh mengubah.
 *
 * Halaman dipasang lewat dashboard ('dashboard' => ['halaman' => ...]), jadi sudah melewati WajibMasuk. Kiriman dengan
 * json=1 dijawab JSON (dipakai form modul lain, mis. Uang AdeMS, untuk menambah merchant atau produk tanpa pindah
 * halaman).
 */
abstract class HandlerPasar implements RequestHandlerInterface
{
    public const SESI_PESAN = 'pasar.pesan';
    public const SESI_GALAT = 'pasar.galat';

    public function __construct(
        protected readonly KelolaPasar $pasar,
        protected readonly PenyajiHalaman $penyaji,
        /** Lingkup website ini: 'dashboard' di inti, atau domain website. */
        protected readonly string $lingkup,
        /** Alamat halaman Pasar: merchant, produk, saran, riwayat, dan saran kota (null bila tidak diatur). */
        protected readonly array $alamat,
        protected readonly DateTimeZone $zona,
        /** Harga pembelian user yang sedang login dari modul lain (mis. Uang AdeMS), atau null. */
        protected readonly ?HargaPembelian $pembelian = null,
        /** Penyimpan gambar merchant dan produk, atau null (server tanpa GD/WebP). */
        protected readonly ?GambarPasar $gambar = null,
    ) {
    }

    final public function handle(ServerRequestInterface $request): ResponseInterface
    {
        if (! $this->pasar->tersedia()) {
            return $this->penyaji->halaman('pasar::belum-siap', $request, ['pesanBelumSiap' => KelolaPasar::PESAN_BELUM_DIPASANG], 503);
        }

        $user = $request->getAttribute(User::class);
        $sesi = $request->getAttribute(Sesi::class);
        assert($user instanceof User && $sesi instanceof Sesi);

        if ($request->getMethod() === 'POST') {
            $isi = (array) $request->getParsedBody();
            if (! (new TokenCsrf($sesi))->sah($isi[TokenCsrf::FIELD] ?? null)) {
                return self::json($isi) ? new JsonResponse(['galat' => 'Halaman sudah kedaluwarsa. Muat ulang halaman.'], 400) : new EmptyResponse(400);
            }

            try {
                return $this->kirim($request, $user, $sesi, $isi);
            } catch (GagalPasar $e) {
                if (self::json($isi)) {
                    return new JsonResponse(['galat' => $e->getMessage()], 422);
                }

                return $this->alihkan($sesi, $this->kembaliGalat($request), null, $e->getMessage());
            }
        }

        $pesan = $sesi->ambil(self::SESI_PESAN);
        $galat = $sesi->ambil(self::SESI_GALAT);
        $sesi->hapus(self::SESI_PESAN);
        $sesi->hapus(self::SESI_GALAT);

        return $this->tampil($request, $user, [
            'pesan' => is_string($pesan) ? $pesan : null,
            'galat' => is_string($galat) ? $galat : null,
        ]);
    }

    /** @param array{pesan: ?string, galat: ?string} $pesan */
    abstract protected function tampil(ServerRequestInterface $request, User $user, array $pesan): ResponseInterface;

    /**
     * @param array<mixed> $isi
     * @throws GagalPasar ditampilkan sebagai pesan galat (atau JSON 422)
     */
    abstract protected function kirim(ServerRequestInterface $request, User $user, Sesi $sesi, array $isi): ResponseInterface;

    /** Alamat tujuan bila kiriman gagal: halaman yang sama. */
    protected function kembaliGalat(ServerRequestInterface $request): string
    {
        return $request->getUri()->getPath();
    }

    /**
     * Unggah atau hapus gambar merchant/produk (aksi 'gambar' dengan file 'gambar', atau 'hapus_gambar').
     *
     * @throws GagalPasar
     */
    protected function kirimGambar(ServerRequestInterface $request, User $user, \AdeMS\Pasar\Usaha|\AdeMS\Pasar\Produk $x, string $aksi): string
    {
        $this->wajibBoleh($request, $user, $x->dibuatOleh);
        if ($this->gambar === null) {
            throw new GagalPasar('Server ini belum bisa mengolah gambar (ekstensi PHP GD dengan WebP belum aktif).');
        }
        $ip = self::ip($request);
        if ($aksi === 'hapus_gambar') {
            $this->gambar->hapus($this->pasar->aturGambar($x, null, $user->id, $ip));

            return 'Gambar dihapus.';
        }
        $file = $request->getUploadedFiles()['gambar'] ?? null;
        if (! $file instanceof \Psr\Http\Message\UploadedFileInterface || $file->getError() !== UPLOAD_ERR_OK) {
            throw new GagalPasar($file instanceof \Psr\Http\Message\UploadedFileInterface && in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
                ? 'Gambar terlalu besar.' : 'Pilih gambar dulu.');
        }
        $sementara = tempnam(sys_get_temp_dir(), 'pasar');
        try {
            $file->moveTo($sementara);
            $kode = $this->gambar->simpan($sementara);
        } finally {
            @unlink($sementara);
        }
        try {
            $this->gambar->hapus($this->pasar->aturGambar($x, $kode, $user->id, $ip));
        } catch (GagalPasar $e) {
            $this->gambar->hapus($kode);
            throw $e;
        }

        return 'Gambar disimpan.';
    }

    /**
     * Isian Gambar di form Tambah/Ubah usaha dan produk: file 'gambar' (diganti) atau 'hapus_gambar' = 1 (dihapus).
     * Data utamanya sudah tersimpan; bila gambar gagal, pesan galatnya dikembalikan (bukan dilempar) agar ditampilkan
     * bersama pesan berhasil.
     *
     * @param array<mixed> $isi
     */
    protected function gambarDariForm(ServerRequestInterface $request, User $user, \AdeMS\Pasar\Usaha|\AdeMS\Pasar\Produk $x, array $isi): ?string
    {
        $file = $request->getUploadedFiles()['gambar'] ?? null;
        $ada  = $file instanceof \Psr\Http\Message\UploadedFileInterface && $file->getError() !== UPLOAD_ERR_NO_FILE;
        try {
            if ($ada) {
                $this->kirimGambar($request, $user, $x, 'gambar');
            } elseif (self::teks($isi, 'hapus_gambar') === '1' && $x->gambar !== null) {
                $this->kirimGambar($request, $user, $x, 'hapus_gambar');
            }
        } catch (GagalPasar $e) {
            return 'Data tersimpan, tetapi gambarnya tidak: ' . $e->getMessage();
        }

        return null;
    }

    /** Admin website ini (admin web atau admin super). */
    protected function adminWebsite(ServerRequestInterface $request): bool
    {
        return DaftarUser::peranAdmin($request->getAttribute(WajibMasukMiddleware::ATRIBUT_PERAN));
    }

    protected function boleh(ServerRequestInterface $request, User $user, ?int $dibuatOleh): bool
    {
        return KelolaPasar::bolehUbah($dibuatOleh, $user->id, $this->adminWebsite($request));
    }

    /** @throws GagalPasar bila user bukan pembuat entri dan bukan admin website */
    protected function wajibBoleh(ServerRequestInterface $request, User $user, ?int $dibuatOleh): void
    {
        if (! $this->boleh($request, $user, $dibuatOleh)) {
            throw new GagalPasar('Hanya yang menambahkannya atau admin website yang boleh mengubah atau menghapus ini.');
        }
    }

    /** Data bersama untuk template. */
    protected function data(): array
    {
        return ['alamat' => $this->alamat, 'zona' => $this->zona, 'gambarSiap' => $this->gambar !== null && $this->pasar->gambarTersedia(), 'seriSiap' => $this->pasar->seriTersedia()];
    }

    protected function alihkan(Sesi $sesi, string $alamat, ?string $pesan, ?string $galat = null): ResponseInterface
    {
        if ($pesan !== null) {
            $sesi->simpan(self::SESI_PESAN, $pesan);
        }
        if ($galat !== null) {
            $sesi->simpan(self::SESI_GALAT, $galat);
        }

        return new RedirectResponse($alamat);
    }

    /** @param array<mixed> $isi */
    protected static function json(array $isi): bool
    {
        return ($isi['json'] ?? null) === '1';
    }

    protected static function ip(ServerRequestInterface $request): string
    {
        $ip = $request->getServerParams()['REMOTE_ADDR'] ?? '';

        return is_string($ip) ? $ip : '';
    }

    /** @param array<mixed> $isi */
    protected static function teks(array $isi, string $kunci): string
    {
        return is_string($isi[$kunci] ?? null) ? trim($isi[$kunci]) : '';
    }

    /** @param array<string, mixed> $isi */
    protected static function centang(array $isi, string $kunci): bool
    {
        return in_array($isi[$kunci] ?? null, ['1', 'on', 1, true], true);
    }
}
