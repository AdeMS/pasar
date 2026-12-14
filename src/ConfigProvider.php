<?php

declare(strict_types=1);

namespace AdeMS\Pasar;

use AdeMS\Pasar\Handler\GambarHandler;
use AdeMS\Pasar\Handler\MerchantDetailHandler;
use AdeMS\Pasar\Handler\MerchantHandler;
use AdeMS\Pasar\Handler\ProdukDetailHandler;
use AdeMS\Pasar\Handler\ProdukHandler;
use AdeMS\Pasar\Handler\RiwayatHandler;
use AdeMS\Pasar\Handler\SaranHandler;
use AdeMS\Pasar\Handler\TempatHandler;

/**
 * Pasar AdeMS sebagai modul Dapur. Cantumkan SESUDAH ConfigProvider dashboard pada 'modul' di config/website.php (atau
 * config/modul.local.php di inti):
 *
 *     'modul' => [
 *         AdeMS\Dapur\Dashboard\ConfigProvider::class,
 *         AdeMS\Pasar\ConfigProvider::class,
 *     ],
 *
 * Halaman Merchant, Produk, dan Riwayat didaftarkan ke dashboard lewat 'dashboard' => ['halaman' => ...], jadi wajib
 * login. Semua user yang punya akses ke website ini memakai data Pasar yang sama.
 */
final class ConfigProvider
{
    /** @return array<string, mixed> */
    public function __invoke(): array
    {
        $menu = static fn (string $label, string $ikon, int $urutan): array => ['label' => $label, 'ikon' => $ikon, 'kelompok' => 'Pasar', 'urutan' => $urutan];
        $kode = '/{kode:[0-9A-Za-z]{22}}';

        return [
            'dashboard'    => [
                'halaman' => [
                    ['rute' => 'pasar.merchant_detail', 'jalur' => PabrikLayanan::JALUR_MERCHANT . $kode, 'handler' => MerchantDetailHandler::class, 'metode' => ['GET', 'POST']],
                    ['rute' => 'pasar.merchant', 'jalur' => PabrikLayanan::JALUR_MERCHANT, 'handler' => MerchantHandler::class, 'metode' => ['GET', 'POST'], 'menu' => $menu('Merchant', 'shop', 60)],
                    ['rute' => 'pasar.produk_detail', 'jalur' => PabrikLayanan::JALUR_PRODUK . $kode, 'handler' => ProdukDetailHandler::class, 'metode' => ['GET', 'POST']],
                    ['rute' => 'pasar.produk', 'jalur' => PabrikLayanan::JALUR_PRODUK, 'handler' => ProdukHandler::class, 'metode' => ['GET', 'POST'], 'menu' => $menu('Produk', 'box-seam', 61)],
                    ['rute' => 'pasar.riwayat', 'jalur' => PabrikLayanan::JALUR_RIWAYAT, 'handler' => RiwayatHandler::class, 'menu' => $menu('Riwayat Pasar', 'clock-history', 62)],
                    ['rute' => 'pasar.saran', 'jalur' => PabrikLayanan::JALUR_SARAN, 'handler' => SaranHandler::class],
                    ['rute' => 'pasar.tempat', 'jalur' => PabrikLayanan::JALUR_TEMPAT, 'handler' => TempatHandler::class],
                    ['rute' => 'pasar.gambar', 'jalur' => PabrikLayanan::JALUR_GAMBAR . '/{kode:[a-f0-9]{32}}', 'handler' => GambarHandler::class],
                ],
            ],
            'dapur'        => ['skema' => [PasarSkema::class]],
            'templates'    => ['paths' => ['pasar' => [dirname(__DIR__) . '/templates']]],
            'dependencies' => [
                'factories' => array_fill_keys([NamaTabel::class, KelolaPasar::class, ...PabrikLayanan::handler()], PabrikLayanan::class),
            ],
        ];
    }
}
