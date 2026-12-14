<?php

declare(strict_types=1);

namespace AdeMS\Pasar\Handler;

use AdeMS\Dapur\User\Sesi;
use AdeMS\Dapur\User\User;
use AdeMS\Pasar\Satuan;
use Laminas\Diactoros\Response\EmptyResponse;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Saran isian untuk form (JSON, GET): ?jenis=merchant&cari=..., atau ?jenis=produk&cari=...&merchant=<kode>
 * (produk yang dijual merchant itu lebih dulu), ?jenis=lokasi&merchant=<kode> (cabang merchant), ?jenis=pembuat&cari=...,
 * atau ?jenis=merek&cari=...&pembuat=<nama> (merek milik pembuat itu lebih dulu).
 */
final class SaranHandler extends HandlerPasar
{
    protected function tampil(ServerRequestInterface $request, User $user, array $pesan): ResponseInterface
    {
        $q    = $request->getQueryParams();
        $cari = is_string($q['cari'] ?? null) ? mb_substr(trim($q['cari']), 0, 100) : '';
        $u    = is_string($q['merchant'] ?? null) && $q['merchant'] !== '' ? $this->pasar->usaha($this->lingkup, $q['merchant']) : null;

        $hasil = match ($q['jenis'] ?? null) {
            'merchant' => $this->pasar->saranMerchant($this->lingkup, $cari),
            'pembuat'  => $this->pasar->saranPembuat($this->lingkup, $cari),
            'merek'    => $this->pasar->saranMerek($this->lingkup, $cari, is_string($q['pembuat'] ?? null) ? mb_substr(trim($q['pembuat']), 0, 150) : ''),
            'produk'   => array_map(static fn (array $s): array => $s + [
                'labelSatuan' => Satuan::label($s['satuan']),
            ], $this->pasar->saranProduk($this->lingkup, $cari, $u)),
            'lokasi'   => $u === null ? [] : array_map(static fn (array $l): array => [
                'kode' => $l['kode'],
                'nama' => \AdeMS\Pasar\KelolaPasar::judulLokasi($l),
                'teks' => $l['nama'] !== '' ? $l['kota'] : '',
            ], $this->pasar->lokasi($u)),
            default    => null,
        };
        if ($hasil === null) {
            return new EmptyResponse(400);
        }
        // Kode gambar menjadi alamat gambar (merchant dan produk).
        $hasil = array_map(fn (array $s): array => array_key_exists('gambar', $s)
            ? ['gambar' => $s['gambar'] === null ? null : $this->alamat['gambar'] . '/' . $s['gambar']] + $s : $s, $hasil);

        return new JsonResponse(['hasil' => $hasil], 200, ['Cache-Control' => 'no-store']);
    }

    protected function kirim(ServerRequestInterface $request, User $user, Sesi $sesi, array $isi): ResponseInterface
    {
        return new EmptyResponse(405);
    }
}
