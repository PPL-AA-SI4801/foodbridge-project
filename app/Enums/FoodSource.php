<?php

namespace App\Enums;

enum FoodSource: string
{
    case SisaKulinerKomersial = 'Sisa Kuliner Komersial';
    case SisaProgramMbg = 'Sisa Program MBG';

    /**
     * Get all canonical source values.
     *
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Normalize legacy free-text sources into one of the supported options.
     */
    public static function fromLegacyValue(?string $value): self
    {
        $normalized = mb_strtolower(trim((string) $value));

        if (str_contains($normalized, 'mbg')
            || str_contains($normalized, 'makanan bergizi gratis')
            || str_contains($normalized, 'program bergizi')) {
            return self::SisaProgramMbg;
        }

        return self::SisaKulinerKomersial;
    }
}
