<?php

namespace App\Support;

use App\Enums\Role;
use App\Models\User;

/**
 * Format halaman menjadi "{Judul} - {Role}".
 *
 * Cara pakai (untuk dev yang membuat halaman baru):
 *   <x-app-layout title="Klaim Saya">
 *
 * Hasil otomatis:
 * - Donor      => "Klaim Saya - Donor"
 * - Penerima   => "Klaim Saya - Penerima"
 * - Admin      => "Klaim Saya - Admin"
 * - Tanpa role => "Klaim Saya" (tanpa suffix)
 * - Tanpa judul => fallback sapaan lama ("Selamat Datang, ...").
 */
final class PageTitle
{
    /**
     * Label pendek role untuk suffix judul.
     */
    public static function labelForRole(?Role $role): ?string
    {
        return match ($role) {
            Role::Donor => 'Donor',
            Role::Penerima => 'Penerima',
            Role::Administrator => 'Admin',
            default => null,
        };
    }

    /**
     * Bangun judul akhir dari judul mentah dan user saat ini.
     */
    public static function make(?string $page, ?User $user = null): ?string
    {
        $page = trim((string) $page);

        if ($page === '') {
            return self::fallback($user);
        }

        $label = self::labelForRole($user?->role);

        if ($label === null) {
            return $page;
        }

        // Idempoten: jangan gandakan suffix bila dev sudah menulis lengkap.
        if (str_ends_with($page, ' - '.$label)) {
            return $page;
        }

        return $page.' - '.$label;
    }

    /**
     * Sapaan lama untuk halaman tanpa judul eksplisit.
     */
    private static function fallback(?User $user = null): ?string
    {
        $label = self::labelForRole($user?->role);

        return $label ? 'Selamat Datang, '.$label.' 👋' : null;
    }
}
