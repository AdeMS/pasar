<?php

declare(strict_types=1);

namespace AdeMS\Pasar;

use Psr\Http\Message\ServerRequestInterface;

/**
 * Sumber harga pembelian dari modul lain (mis. Uang AdeMS): pembelian produk oleh user yang sedang login, dari
 * transaksinya sendiri. Data ini pribadi: hanya ditampilkan kepada user itu, tidak disimpan di Pasar, dan tidak terlihat
 * oleh user lain di website ini.
 *
 * Modul mendaftarkan layanan dengan nama HargaPembelian::class di container; tanpa itu Pasar hanya memakai catatan
 * harga manual.
 */
interface HargaPembelian
{
    /**
     * Pembelian satu produk oleh user yang sedang login, terbaru dulu. Harga dalam sen per satuan produk.
     *
     * @return list<array{harga: int, mata_uang: string, tanggal: string, merchant: string, merchant_kode: string, banyak: ?string, tautan: ?string}>
     */
    public function pembelian(ServerRequestInterface $request, string $produkKode, int $batas = 50): array;

    /**
     * Pembelian terakhir untuk beberapa produk sekaligus (daftar produk), kode produk => pembelian.
     *
     * @param list<string> $produkKode
     * @return array<string, array{harga: int, mata_uang: string, tanggal: string, merchant: string}>
     */
    public function terakhir(ServerRequestInterface $request, array $produkKode): array;
}
