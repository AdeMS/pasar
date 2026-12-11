<?php

declare(strict_types=1);

namespace AdeMS\Pasar;

use DateTimeImmutable;
use DateTimeZone;

/** Pembantu kecil untuk template Pasar: alamat aset, uang, dan waktu. */
final class Tampilan
{
    /**
     * Alamat file aset adems/pasar (CSS, JS, Leaflet) lewat helper aset() adems/dapur-aset. Alamat berversi disimpan
     * browser lama, jadi ditambah ?v=<waktu ubah file> agar perubahan langsung sampai.
     */
    public static function aset(object $view, string $file): string
    {
        try {
            $alamat = (string) $view->aset('adems/pasar', $file, '');
        } catch (\Throwable) {
            return '';
        }
        $waktu = @filemtime(dirname(__DIR__) . '/aset/' . $file);

        return $alamat === '' || $waktu === false ? $alamat : $alamat . (str_contains($alamat, '?') ? '&' : '?') . 'v=' . dechex($waktu);
    }

    /**
     * Tag <link> CSS untuk ditulis di awal isi halaman. Halaman modul dirender lebih dulu, terpisah dari kerangka dan
     * layout, jadi headLink() dan inlineScript() dari template halaman tidak sampai ke layout; tag ditulis langsung.
     */
    public static function css(object $view, string ...$file): string
    {
        $html = '';
        foreach ($file as $f) {
            $alamat = self::aset($view, $f);
            if ($alamat !== '') {
                $html .= '<link rel="stylesheet" href="' . htmlspecialchars($alamat, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">' . "\n";
            }
        }

        return $html;
    }

    /**
     * Tag <script defer> untuk ditulis di akhir isi halaman. Dengan defer, skrip berjalan berurutan sesudah seluruh
     * halaman dibaca, jadi sesudah Bootstrap yang dimuat layout di akhir <body>.
     */
    public static function js(object $view, string ...$file): string
    {
        $html = '';
        foreach ($file as $f) {
            $alamat = self::aset($view, $f);
            if ($alamat !== '') {
                $html .= '<script defer src="' . htmlspecialchars($alamat, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"></script>' . "\n";
            }
        }

        return $html;
    }

    /** Waktu UTC dari database dalam zona waktu tampilan, 'd-m-Y H:i'. */
    public static function waktu(string $utc, DateTimeZone $zona): string
    {
        try {
            return (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->setTimezone($zona)->format('d-m-Y H:i');
        } catch (\Exception) {
            return $utc;
        }
    }

    /** Harga dalam sen untuk isian form, mis. 3800000 -> "38.000", 3850 -> "38,50". */
    public static function isianHarga(int $sen): string
    {
        $rupiah = intdiv($sen, 100);
        $sisa   = $sen % 100;

        return number_format($rupiah, 0, ',', '.') . ($sisa !== 0 ? ',' . str_pad((string) $sisa, 2, '0', STR_PAD_LEFT) : '');
    }

    /**
     * Isian harga tulisan Indonesia menjadi sen: "38.000", "38000", "Rp 38.000,50". Null bila bukan angka.
     */
    public static function bacaHarga(string $teks): ?int
    {
        $s = preg_replace('/^\s*rp\.?\s*/i', '', trim($teks)) ?? '';
        if (preg_match('/^\d{1,3}(\.\d{3})*(,\d{1,2})?$|^\d+(,\d{1,2})?$/', $s) !== 1) {
            return null;
        }
        [$utuh, $desimal] = array_pad(explode(',', str_replace('.', '', $s)), 2, '0');

        return (int) $utuh * 100 + (int) str_pad($desimal, 2, '0');
    }
}
