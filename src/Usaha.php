<?php

declare(strict_types=1);

namespace AdeMS\Pasar;

/** Badan usaha: merchant (tempat membeli), pembuat (merek/manufaktur), atau keduanya. */
final class Usaha
{
    public function __construct(
        public readonly int $id,
        public readonly string $kode,
        public readonly string $lingkup,
        public readonly string $nama,
        public readonly bool $merchant,
        public readonly bool $pembuat,
        public readonly bool $daring,
        public readonly ?string $situs,
        public readonly ?string $keterangan,
        public readonly ?int $organisasiId,
        public readonly ?int $dibuatOleh,
        public readonly string $dibuatPada,
        /** Kode gambar (GambarPasar), atau null. */
        public readonly ?string $gambar = null,
    ) {
    }

    /** @param array<string, mixed> $b */
    public static function dariBaris(array $b): self
    {
        return new self(
            (int) $b['id'],
            (string) $b['kode'],
            (string) $b['lingkup'],
            (string) $b['nama'],
            (int) $b['merchant'] === 1,
            (int) $b['pembuat'] === 1,
            (int) $b['daring'] === 1,
            self::teks($b['situs'] ?? null),
            self::teks($b['keterangan'] ?? null),
            $b['organisasi_id'] === null ? null : (int) $b['organisasi_id'],
            $b['dibuat_oleh'] === null ? null : (int) $b['dibuat_oleh'],
            (string) $b['dibuat_pada'],
            GambarPasar::kodeSah($b['gambar'] ?? null) ? (string) $b['gambar'] : null,
        );
    }

    /** "Merchant", "Pembuat", atau "Merchant · Pembuat", ditambah "daring" bila toko online. */
    public function sifat(): string
    {
        $s = array_filter([$this->merchant ? ($this->daring ? 'Merchant daring' : 'Merchant') : '', $this->pembuat ? 'Pembuat' : '']);

        return implode(' · ', $s);
    }

    private static function teks(mixed $n): ?string
    {
        return is_string($n) && $n !== '' ? $n : null;
    }
}
