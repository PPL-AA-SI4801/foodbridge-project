<?php

namespace App\Support;

/**
 * Canonical handling status for "laporan makanan tidak layak" (PBI-14).
 *
 * The three values are shared with PBI-13 (report creation) and PBI-24
 * (donor-facing status display); do not introduce new values.
 */
final class ReportStatus
{
    public const MENUNGGU = 'menunggu';

    public const DIPROSES = 'diproses';

    public const SELESAI = 'selesai';

    /**
     * Status values accepted by the admin filter.
     */
    public const FILTERS = [
        self::MENUNGGU,
        self::DIPROSES,
        self::SELESAI,
    ];

    /**
     * Badge labels used on the administrator screens.
     */
    public const LABELS = [
        self::MENUNGGU => 'Baru',
        self::DIPROSES => 'Diproses',
        self::SELESAI => 'Selesai',
    ];

    /**
     * Badge colour classes, reusing the design-system palette.
     */
    public const BADGE_CLASSES = [
        self::MENUNGGU => 'bg-[#FEF9C3] text-[#854D0E] border-[#FDE047]',
        self::DIPROSES => 'bg-[#FCE7F3] text-[#9D174D] border-[#F9A8D4]',
        self::SELESAI => 'bg-[#DCFCE7] text-[#166534] border-[#86EFAC]',
    ];

    /**
     * Fixed prefix that marks a report as "not proven" (A1).
     */
    public const DISMISS_PREFIX = 'Tidak terbukti: ';

    public static function label(?string $status): string
    {
        return self::LABELS[$status] ?? '—';
    }

    public static function badgeClass(?string $status): string
    {
        return self::BADGE_CLASSES[$status] ?? 'bg-muted text-foreground border-border';
    }

    public static function isFinished(?string $status): bool
    {
        return $status === self::SELESAI;
    }

    public static function isDismissed(?string $tindakLanjut): bool
    {
        return is_string($tindakLanjut)
            && str_starts_with(trim($tindakLanjut), self::DISMISS_PREFIX);
    }

    public static function dismissNote(string $catatan): string
    {
        return self::DISMISS_PREFIX.trim($catatan);
    }
}
