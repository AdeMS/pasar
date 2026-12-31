<?php

declare(strict_types=1);

namespace AdeMS\Pasar;

/**
 * Satuan produk dan cara membandingkan harganya. Setiap satuan punya satuan dasar dan faktornya, sehingga harga
 * "minyak 2 liter" dan "minyak 1.000 ml" bisa dihitung per liter, "beras 5 kg" dengan "beras 500 g" per kg, dan
 * "token listrik 129,4 kWh" per kWh.
 */
final class Satuan
{
    public const BAWAAN = 'pcs';

    /** kode => [label, satuan dasar, faktor ke satuan dasar] */
    public const DAFTAR = [
        'pcs'   => ['buah', 'pcs', 1.0],
        'unit'  => ['unit', 'unit', 1.0],
        'pak'   => ['pak', 'pak', 1.0],
        'lusin' => ['lusin', 'pcs', 12.0],
        'kg'    => ['kg', 'kg', 1.0],
        'g'     => ['gram', 'kg', 0.001],
        'l'     => ['liter', 'l', 1.0],
        'ml'    => ['ml', 'l', 0.001],
        'm'     => ['meter', 'm', 1.0],
        'cm'    => ['cm', 'm', 0.01],
        'kwh'   => ['kWh', 'kwh', 1.0],
    ];

    public static function sah(string $kode): bool
    {
        return isset(self::DAFTAR[$kode]);
    }

    public static function label(string $kode): string
    {
        return self::DAFTAR[$kode][0] ?? $kode;
    }

    /** Label satuan dasar, mis. "kg", "liter", "buah". */
    public static function labelDasar(string $kode): string
    {
        return self::label(self::DAFTAR[$kode][1] ?? $kode);
    }

    /** Isi satu kemasan dalam satuan dasar, mis. 500 g = 0,5 kg; tanpa ukuran = 1 satuan. */
    public static function jumlahDasar(string $kode, ?float $ukuran): float
    {
        $faktor = self::DAFTAR[$kode][2] ?? 1.0;

        return ($ukuran !== null && $ukuran > 0 ? $ukuran : 1.0) * $faktor;
    }

    /** Harga per satuan dasar dalam sen (dibulatkan), mis. Rp38.000 untuk 2 liter = Rp19.000 per liter. */
    public static function hargaDasar(int $hargaSen, string $kode, ?float $ukuran): int
    {
        return (int) round($hargaSen / self::jumlahDasar($kode, $ukuran));
    }

    /** Ukuran kemasan untuk dibaca, mis. "2 liter", "500 gram", "" bila tanpa ukuran. */
    public static function teksUkuran(string $kode, ?float $ukuran): string
    {
        if ($ukuran === null || $ukuran <= 0) {
            // Buah dan unit adalah hitungan biasa, jadi tidak perlu disebut di samping nama produk.
            return in_array($kode, [self::BAWAAN, 'unit'], true) ? '' : 'per ' . self::label($kode);
        }
        $angka = rtrim(rtrim(number_format($ukuran, 4, ',', '.'), '0'), ',');

        return $angka . ' ' . self::label($kode);
    }
}
