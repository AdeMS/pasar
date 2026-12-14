<?php

declare(strict_types=1);

namespace AdeMS\Pasar;

use AdeMS\Dapur\Dashboard\Pengaturan as PengaturanDashboard;
use AdeMS\Dapur\Database\PabrikPemasang;
use AdeMS\Dapur\User\Konteks;
use AdeMS\Dapur\User\PabrikLayanan as PabrikUser;
use AdeMS\Dapur\User\Pengaturan as PengaturanUser;
use AdeMS\Dapur\User\PenyajiHalaman;
use AdeMS\Dunia\Tempat\PabrikTempat;
use AdeMS\Dunia\Tempat\PencariTempat;
use AdeMS\Pasar\Handler\GambarHandler;
use AdeMS\Pasar\Handler\MerchantDetailHandler;
use AdeMS\Pasar\Handler\MerchantHandler;
use AdeMS\Pasar\Handler\ProdukDetailHandler;
use AdeMS\Pasar\Handler\ProdukHandler;
use AdeMS\Pasar\Handler\RiwayatHandler;
use AdeMS\Pasar\Handler\SaranHandler;
use AdeMS\Pasar\Handler\TempatHandler;
use Laminas\Db\Adapter\Adapter;
use Psr\Container\ContainerInterface;

/** Pabrik semua layanan Pasar. */
final class PabrikLayanan
{
    public const JALUR_MERCHANT = '/merchant';
    public const JALUR_PRODUK   = '/produk';
    public const JALUR_SARAN    = '/pasar/saran';
    public const JALUR_RIWAYAT  = '/pasar/riwayat';
    public const JALUR_GAMBAR   = '/pasar/gambar';
    public const JALUR_TEMPAT   = '/pasar/tempat';

    public function __invoke(ContainerInterface $c, string $nama): object
    {
        if ($nama === NamaTabel::class) {
            return new NamaTabel(PabrikPemasang::awalan($c->get('config')));
        }
        if ($nama === KelolaPasar::class) {
            return new KelolaPasar($c->get(Adapter::class), $c->get(NamaTabel::class));
        }

        $h = new $nama(
            $c->get(KelolaPasar::class),
            $c->get(PenyajiHalaman::class),
            Konteks::lingkup(),
            self::alamat($c),
            $c->get(PengaturanUser::class)->zonaWaktu,
            // Modul lain (mis. Uang AdeMS) boleh menyediakan harga pembelian user; tanpa itu hanya catatan manual.
            $c->has(HargaPembelian::class) ? $c->get(HargaPembelian::class) : null,
            self::gambar($c),
        );
        if ($h instanceof TempatHandler) {
            $h->tempat = self::tempat($c);
        }

        return $h;
    }

    /**
     * Pencari tempat (adems/dunia) untuk isian lokasi cabang: layanan PencariTempat di container, atau Nominatim
     * menurut 'dunia' => ['tempat' => [...]]. Null bila dimatikan.
     */
    public static function tempat(ContainerInterface $c): ?PencariTempat
    {
        return PabrikTempat::dari($c, 'PasarAdeMS/1.2', [], Konteks::websiteAktif());
    }

    /** Penyimpan gambar merchant/produk ('pasar' => ['folder_gambar']), atau null bila server tidak bisa mengolah gambar. */
    public static function gambar(ContainerInterface $c): ?GambarPasar
    {
        if (! \AdeMS\Dapur\User\FotoUser::didukung()) {
            return null;
        }
        $config = $c->get('config');
        $folder = is_array($config) ? ($config['pasar']['folder_gambar'] ?? null) : null;

        return new GambarPasar(is_string($folder) && $folder !== '' ? rtrim($folder, '/') : Konteks::folderInti() . '/data/upload/pasar');
    }

    /**
     * Alamat lengkap halaman Pasar di website ini (mengikuti alamat dasar dashboard), alamat saran kota dari
     * adems/dapur-user bila sumber kota diatur, dan alamat pencarian tempat bila diaktifkan (null bila tidak).
     *
     * @return array{merchant: string, produk: string, saran: string, riwayat: string, gambar: string, kota: ?string, tempat: ?string}
     */
    public static function alamat(ContainerInterface $c): array
    {
        $atur = $c->get(PengaturanDashboard::class);

        return [
            'merchant' => $atur->rute(self::JALUR_MERCHANT),
            'produk'   => $atur->rute(self::JALUR_PRODUK),
            'saran'    => $atur->rute(self::JALUR_SARAN),
            'riwayat'  => $atur->rute(self::JALUR_RIWAYAT),
            'gambar'   => $atur->rute(self::JALUR_GAMBAR),
            'kota'     => PabrikUser::sumberLokasi($c) !== null ? $atur->rute('/lokasi') : null,
            'tempat'   => self::tempat($c) !== null ? $atur->rute(self::JALUR_TEMPAT) : null,
        ];
    }

    /** @return list<class-string> */
    public static function handler(): array
    {
        return [GambarHandler::class, MerchantHandler::class, MerchantDetailHandler::class, ProdukHandler::class, ProdukDetailHandler::class, SaranHandler::class, TempatHandler::class, RiwayatHandler::class];
    }
}
