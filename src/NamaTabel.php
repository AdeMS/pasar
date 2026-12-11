<?php

declare(strict_types=1);

namespace AdeMS\Pasar;

/** Nama tabel Pasar, dengan awalan yang sama dengan tabel Dapur lain ('database' => ['awalan_tabel']). */
final class NamaTabel
{
    public readonly string $usaha;
    public readonly string $lokasi;
    public readonly string $produk;
    public readonly string $tersedia;
    public readonly string $harga;
    public readonly string $riwayat;
    /** Tabel akun dari adems/dapur-user. */
    public readonly string $user;

    public function __construct(public readonly string $awalan = '')
    {
        $this->usaha    = $awalan . 'pasar_usaha';
        $this->lokasi   = $awalan . 'pasar_lokasi';
        $this->produk   = $awalan . 'pasar_produk';
        $this->tersedia = $awalan . 'pasar_tersedia';
        $this->harga    = $awalan . 'pasar_harga';
        $this->riwayat  = $awalan . 'pasar_riwayat';
        $this->user     = $awalan . 'user';
    }
}
