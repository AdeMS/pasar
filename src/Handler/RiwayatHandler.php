<?php

declare(strict_types=1);

namespace AdeMS\Pasar\Handler;

use AdeMS\Dapur\User\Sesi;
use AdeMS\Dapur\User\User;
use Laminas\Diactoros\Response\EmptyResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/** Halaman Riwayat Pasar: perubahan terbaru di website ini (?jumlah= kelipatan 50, paling banyak 500). */
final class RiwayatHandler extends HandlerPasar
{
    protected function tampil(ServerRequestInterface $request, User $user, array $pesan): ResponseInterface
    {
        $jumlah = (int) ($request->getQueryParams()['jumlah'] ?? 50);
        $jumlah = max(50, min(500, intdiv($jumlah, 50) * 50));
        $baris  = $this->pasar->riwayat($this->lingkup, $jumlah + 1);

        return $this->penyaji->halaman('pasar::riwayat', $request, $pesan + $this->data() + [
            'riwayat' => array_slice($baris, 0, $jumlah),
            'lagi'    => count($baris) > $jumlah,
            'jumlah'  => $jumlah,
        ]);
    }

    protected function kirim(ServerRequestInterface $request, User $user, Sesi $sesi, array $isi): ResponseInterface
    {
        return new EmptyResponse(405);
    }
}
