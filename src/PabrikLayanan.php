<?php

declare(strict_types=1);

namespace AdeMS\Pasar;

use AdeMS\Dapur\Dashboard\Pengaturan as PengaturanDashboard;
use AdeMS\Dapur\Database\PabrikPemasang;
use AdeMS\Dapur\User\Konteks;
use AdeMS\Dapur\User\PabrikLayanan as PabrikUser;
use AdeMS\Dapur\User\Pengaturan as PengaturanUser;
use AdeMS\Dapur\User\PenyajiHalaman;
use AdeMS\Pasar\Handler\MerchantDetailHandler;
use AdeMS\Pasar\Handler\MerchantHandler;
use AdeMS\Pasar\Handler\ProdukDetailHandler;
use AdeMS\Pasar\Handler\ProdukHandler;
use AdeMS\Pasar\Handler\RiwayatHandler;
use AdeMS\Pasar\Handler\SaranHandler;
use Laminas\Db\Adapter\Adapter;
use Psr\Container\ContainerInterface;

/** Pabrik semua layanan Pasar. */
final class PabrikLayanan
{
    public const JALUR_MERCHANT = '/merchant';
    public const JALUR_PRODUK   = '/produk';
    public const JALUR_SARAN    = '/pasar/saran';
    public const JALUR_RIWAYAT  = '/pasar/riwayat';

    public function __invoke(ContainerInterface $c, string $nama): object
    {
        if ($nama === NamaTabel::class) {
            return new NamaTabel(PabrikPemasang::awalan($c->get('config')));
        }
        if ($nama === KelolaPasar::class) {
            return new KelolaPasar($c->get(Adapter::class), $c->get(NamaTabel::class));
        }

        return new $nama(
            $c->get(KelolaPasar::class),
            $c->get(PenyajiHalaman::class),
            Konteks::lingkup(),
            self::alamat($c),
            $c->get(PengaturanUser::class)->zonaWaktu,
        );
    }

    /**
     * Alamat lengkap halaman Pasar di website ini (mengikuti alamat dasar dashboard), dan alamat saran kota dari
     * adems/dapur-user bila sumber kota diatur (null bila tidak).
     *
     * @return array{merchant: string, produk: string, saran: string, riwayat: string, kota: ?string}
     */
    public static function alamat(ContainerInterface $c): array
    {
        $atur = $c->get(PengaturanDashboard::class);

        return [
            'merchant' => $atur->rute(self::JALUR_MERCHANT),
            'produk'   => $atur->rute(self::JALUR_PRODUK),
            'saran'    => $atur->rute(self::JALUR_SARAN),
            'riwayat'  => $atur->rute(self::JALUR_RIWAYAT),
            'kota'     => PabrikUser::sumberLokasi($c) !== null ? $atur->rute('/lokasi') : null,
        ];
    }

    /** @return list<class-string> */
    public static function handler(): array
    {
        return [MerchantHandler::class, MerchantDetailHandler::class, ProdukHandler::class, ProdukDetailHandler::class, SaranHandler::class, RiwayatHandler::class];
    }
}
