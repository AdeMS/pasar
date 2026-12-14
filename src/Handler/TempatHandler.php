<?php

declare(strict_types=1);

namespace AdeMS\Pasar\Handler;

use AdeMS\Dapur\User\Sesi;
use AdeMS\Dapur\User\User;
use AdeMS\Dunia\Tempat\GagalTempat;
use AdeMS\Dunia\Tempat\PencariTempat;
use Laminas\Diactoros\Response\EmptyResponse;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Pencarian tempat untuk isian lokasi cabang (JSON, GET), lewat pencari tempat adems/dunia (bawaan Nominatim):
 *
 * - ?cari=<teks>[&dekat=barat,selatan,timur,utara]: nama tempat atau alamat menjadi daftar titik
 * - ?y=<lintang>&x=<bujur>: alamat dan kota di sekitar satu titik
 *
 * Jawaban {"hasil": [...]} atau {"galat": ...}. Dibatasi per user (session) agar layanan luar tidak dibanjiri.
 */
final class TempatHandler extends HandlerPasar
{
    public const SESI_LAJU = 'pasar.tempat';
    public const PER_MENIT = 20;

    /** Pencari tempat, atau null bila pencarian tempat dimatikan; diisi PabrikLayanan. */
    public ?PencariTempat $tempat = null;

    protected function tampil(ServerRequestInterface $request, User $user, array $pesan): ResponseInterface
    {
        if ($this->tempat === null) {
            return self::galat('Pencarian tempat tidak diaktifkan di website ini.', 404);
        }
        $q    = $request->getQueryParams();
        $sesi = $request->getAttribute(Sesi::class);
        assert($sesi instanceof Sesi);

        $cari  = is_string($q['cari'] ?? null) ? trim((string) preg_replace('/\s+/u', ' ', $q['cari'])) : null;
        $titik = is_numeric($q['y'] ?? null) && is_numeric($q['x'] ?? null) ? [(float) $q['y'], (float) $q['x']] : null;
        if ($cari === null && $titik === null) {
            return new EmptyResponse(400);
        }
        if ($cari !== null && (mb_strlen($cari, 'UTF-8') < 3 || mb_strlen($cari, 'UTF-8') > 150)) {
            return self::galat('Tulis nama tempat atau alamat, 3 sampai 150 huruf.', 422);
        }
        if ($titik !== null && (abs($titik[0]) > 90 || abs($titik[1]) > 180)) {
            return self::galat('Titik peta tidak sah.', 422);
        }

        // Pembatas per user: jendela satu menit di session.
        $laju = $sesi->ambil(self::SESI_LAJU);
        $kini = time();
        if (! is_array($laju) || ! is_int($laju[0] ?? null) || ! is_int($laju[1] ?? null) || $kini - $laju[0] >= 60) {
            $laju = [$kini, 0];
        }
        if ($laju[1] >= self::PER_MENIT) {
            return self::galat('Terlalu banyak pencarian tempat. Coba lagi sebentar.', 429);
        }
        $sesi->simpan(self::SESI_LAJU, [$laju[0], $laju[1] + 1]);

        try {
            if ($cari !== null) {
                $hasil = $this->tempat->cari($cari, self::area(is_string($q['dekat'] ?? null) ? $q['dekat'] : ''));
            } else {
                $satu  = $this->tempat->dariTitik($titik[0], $titik[1]);
                $hasil = $satu === null ? [] : [$satu];
            }
        } catch (GagalTempat $e) {
            error_log('Pasar: pencarian tempat gagal: ' . $e->getMessage());

            return self::galat('Pencarian tempat sedang tidak bisa dipakai. Coba lagi sebentar.', 502);
        }

        return new JsonResponse(['hasil' => $hasil], 200, ['Cache-Control' => 'no-store']);
    }

    protected function kirim(ServerRequestInterface $request, User $user, Sesi $sesi, array $isi): ResponseInterface
    {
        return new EmptyResponse(405);
    }

    /** @return array{0: float, 1: float, 2: float, 3: float}|null barat, selatan, timur, utara */
    private static function area(string $dekat): ?array
    {
        $a = array_map('floatval', explode(',', $dekat));

        return count($a) === 4 && $a[0] < $a[2] && $a[1] < $a[3]
            ? [max(-180.0, $a[0]), max(-90.0, $a[1]), min(180.0, $a[2]), min(90.0, $a[3])]
            : null;
    }

    private static function galat(string $pesan, int $status): JsonResponse
    {
        return new JsonResponse(['galat' => $pesan], $status, ['Cache-Control' => 'no-store']);
    }
}
