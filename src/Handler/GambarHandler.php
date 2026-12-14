<?php

declare(strict_types=1);

namespace AdeMS\Pasar\Handler;

use AdeMS\Dapur\User\Sesi;
use AdeMS\Dapur\User\User;
use Laminas\Diactoros\Response;
use Laminas\Diactoros\Response\EmptyResponse;
use Laminas\Diactoros\Stream;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * GET <alamat dasar>/pasar/gambar/<kode>: gambar merchant atau produk (WebP). Wajib login; hanya gambar yang dipakai
 * merchant/produk di website ini. Kode berganti setiap gambar diganti, jadi boleh disimpan browser selamanya.
 */
final class GambarHandler extends HandlerPasar
{
    protected function tampil(ServerRequestInterface $request, User $user, array $pesan): ResponseInterface
    {
        $kode = (string) $request->getAttribute('kode');
        $file = $this->gambar?->file($kode);
        if ($file === null || ! $this->pasar->gambarDipakai($this->lingkup, $kode)) {
            return new EmptyResponse(404, ['Cache-Control' => 'no-store']);
        }

        return new Response(new Stream($file, 'r'), 200, [
            'Content-Type'           => 'image/webp',
            'Content-Length'         => (string) filesize($file),
            'Cache-Control'          => 'private, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    protected function kirim(ServerRequestInterface $request, User $user, Sesi $sesi, array $isi): ResponseInterface
    {
        return new EmptyResponse(405);
    }
}
