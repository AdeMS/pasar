<?php

declare(strict_types=1);

namespace AdeMS\Pasar;

use AdeMS\Dapur\User\FotoUser;
use RuntimeException;

/**
 * Gambar merchant dan produk (logo, foto kemasan): diolah ulang menjadi WebP paling besar SISI x SISI piksel (tidak
 * dipotong; transparansi PNG/WebP dipertahankan; EXIF dan lokasi GPS terbuang), disimpan di luar folder public dengan
 * nama kode acak, dan dibuka lewat PHP (wajib login). Foto asli tidak disimpan.
 *
 * Folder bawaan <folder inti>/data/upload/pasar; diganti dengan 'pasar' => ['folder_gambar' => '/path/ke/folder'].
 */
final class GambarPasar
{
    public const SISI      = 512;
    public const POLA_KODE = '[a-f0-9]{32}';

    public function __construct(public readonly string $folder)
    {
    }

    public static function kodeSah(mixed $kode): bool
    {
        return is_string($kode) && preg_match('/^' . self::POLA_KODE . '$/', $kode) === 1;
    }

    public function siap(): bool
    {
        if (! FotoUser::didukung()) {
            return false;
        }
        if (! is_dir($this->folder)) {
            // Dibuat satu per satu dengan izin 2770 (lihat FotoUser::folderSiap()).
            $baru = [];
            for ($f = $this->folder; ! is_dir($f) && $f !== dirname($f); $f = dirname($f)) {
                $baru[] = $f;
            }
            foreach (array_reverse($baru) as $f) {
                if (@mkdir($f) || is_dir($f)) {
                    @chmod($f, 02770);
                }
            }
        }

        return is_dir($this->folder) && is_writable($this->folder);
    }

    public function file(string $kode): ?string
    {
        if (! self::kodeSah($kode)) {
            return null;
        }
        $file = $this->folder . '/' . $kode . '.webp';

        return is_file($file) ? $file : null;
    }

    /**
     * Mengolah file unggahan menjadi gambar baru.
     *
     * @return string kode gambar
     * @throws GagalPasar dengan pesan yang bisa ditampilkan kepada user
     */
    public function simpan(string $fileUnggahan): string
    {
        try {
            $jenis = FotoUser::periksa($fileUnggahan);
        } catch (RuntimeException $e) {
            throw new GagalPasar(str_replace('Foto', 'Gambar', $e->getMessage()));
        }
        if (! $this->siap()) {
            throw new GagalPasar('Folder gambar belum bisa ditulis oleh web server. Hubungi admin website.');
        }

        $kode = bin2hex(random_bytes(16));
        self::buat($fileUnggahan, $jenis, $this->folder . '/' . $kode . '.webp', self::SISI);

        return $kode;
    }

    public function hapus(?string $kode): void
    {
        $file = $kode === null ? null : $this->file($kode);
        if ($file !== null) {
            @unlink($file);
        }
    }

    /**
     * Gambar WebP yang diluruskan menurut EXIF dan diperkecil agar muat dalam $sisi x $sisi (perbandingan tetap).
     *
     * @throws GagalPasar
     */
    public static function buat(string $file, string $jenis, string $tujuan, int $sisi): void
    {
        $asli = @imagecreatefromstring((string) file_get_contents($file));
        if ($asli === false) {
            throw new GagalPasar('File itu bukan gambar yang bisa dibaca.');
        }
        $asli = self::luruskan($asli, $file, $jenis);

        $l = imagesx($asli);
        $t = imagesy($asli);
        $skala = min(1, $sisi / max($l, $t));
        $lb = max(1, (int) round($l * $skala));
        $tb = max(1, (int) round($t * $skala));
        $hasil = imagecreatetruecolor($lb, $tb);
        imagealphablending($hasil, false);
        imagesavealpha($hasil, true);
        imagefill($hasil, 0, 0, imagecolorallocatealpha($hasil, 0, 0, 0, 127));
        imagecopyresampled($hasil, $asli, 0, 0, 0, 0, $lb, $tb, $l, $t);
        imagedestroy($asli);

        $sementara = $tujuan . '.tmp';
        $berhasil  = imagewebp($hasil, $sementara, 85);
        imagedestroy($hasil);
        if (! $berhasil || ! @rename($sementara, $tujuan)) {
            @unlink($sementara);
            throw new GagalPasar('Gambar gagal disimpan. Coba lagi.');
        }
        @chmod($tujuan, 0660);
    }

    private static function luruskan(\GdImage $g, string $file, string $jenis): \GdImage
    {
        if ($jenis !== 'image/jpeg' || ! function_exists('exif_read_data')) {
            return $g;
        }
        $exif  = @exif_read_data($file);
        $arah  = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;
        $sudut = match ($arah) {
            3, 4 => 180,
            5, 6 => -90,
            7, 8 => 90,
            default => 0,
        };
        if ($sudut !== 0 && ($putar = imagerotate($g, $sudut, 0)) !== false) {
            imagedestroy($g);
            $g = $putar;
        }
        if (in_array($arah, [2, 4, 5, 7], true)) {
            imageflip($g, IMG_FLIP_HORIZONTAL);
        }

        return $g;
    }
}
