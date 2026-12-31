<?php

declare(strict_types=1);

namespace AdeMS\Pasar;

/** Produk dengan pembuat, merek, satuan, dan ukuran kemasan. */
final class Produk
{
    public function __construct(
        public readonly int $id,
        public readonly string $kode,
        public readonly string $lingkup,
        public readonly string $nama,
        public readonly ?int $pembuatId,
        public readonly ?string $pembuat,
        public readonly ?string $merek,
        public readonly string $satuan,
        public readonly ?float $ukuran,
        public readonly ?string $keterangan,
        public readonly ?int $dibuatOleh,
        public readonly string $dibuatPada,
        /** Kode gambar (GambarPasar), atau null. */
        public readonly ?string $gambar = null,
        /** Seri atau tipe, mis. "C300" untuk produk "ZXA10"; null bila tidak ada. */
        public readonly ?string $seri = null,
    ) {
    }

    /** @param array<string, mixed> $b baris produk, boleh dengan kolom pembuat_nama */
    public static function dariBaris(array $b): self
    {
        return new self(
            (int) $b['id'],
            (string) $b['kode'],
            (string) $b['lingkup'],
            (string) $b['nama'],
            $b['pembuat_id'] === null ? null : (int) $b['pembuat_id'],
            isset($b['pembuat_nama']) && $b['pembuat_nama'] !== '' ? (string) $b['pembuat_nama'] : null,
            is_string($b['merek'] ?? null) && $b['merek'] !== '' ? $b['merek'] : null,
            (string) $b['satuan'],
            $b['ukuran'] === null ? null : (float) $b['ukuran'],
            is_string($b['keterangan'] ?? null) && $b['keterangan'] !== '' ? $b['keterangan'] : null,
            $b['dibuat_oleh'] === null ? null : (int) $b['dibuat_oleh'],
            (string) $b['dibuat_pada'],
            GambarPasar::kodeSah($b['gambar'] ?? null) ? (string) $b['gambar'] : null,
            is_string($b['seri'] ?? null) && $b['seri'] !== '' ? $b['seri'] : null,
        );
    }

    /** Ukuran kemasan untuk dibaca, mis. "2 liter". */
    public function teksUkuran(): string
    {
        return Satuan::teksUkuran($this->satuan, $this->ukuran);
    }

    /** Nama produk beserta serinya, mis. "ZXA10 C300". */
    public function judul(): string
    {
        return $this->seri === null ? $this->nama : $this->nama . ' ' . $this->seri;
    }

    /** Nama lengkap untuk daftar dan saran, mis. "Minyak Goreng · Bimoli · 2 liter". */
    public function namaLengkap(): string
    {
        return implode(' · ', array_filter([$this->judul(), $this->merek, $this->teksUkuran()], static fn (?string $s): bool => $s !== null && $s !== ''));
    }
}
