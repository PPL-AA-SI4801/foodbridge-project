<?php

namespace App\Support;

final class DemoAccounts
{
    /**
     * Seeded accounts offered by the development-only quick login panel.
     *
     * @return array<int, array{email: string, role: string, label: string}>
     */
    public static function options(): array
    {
        return [
            ['email' => 'admin@foodbridge.test', 'role' => 'administrator', 'label' => 'Administrator Demo'],
            ['email' => 'admin2@foodbridge.test', 'role' => 'administrator', 'label' => 'Administrator Kedua'],
            ['email' => 'donor@foodbridge.test', 'role' => 'donor', 'label' => 'Donor Demo'],
            ['email' => 'donor2@foodbridge.test', 'role' => 'donor', 'label' => 'Budi Santoso'],
            ['email' => 'donor3@foodbridge.test', 'role' => 'donor', 'label' => 'Siti Aminah'],
            ['email' => 'penerima@foodbridge.test', 'role' => 'penerima', 'label' => 'Penerima Demo'],
            ['email' => 'penerima2@foodbridge.test', 'role' => 'penerima', 'label' => 'Andi Wijaya'],
            ['email' => 'penerima3@foodbridge.test', 'role' => 'penerima', 'label' => 'Dewi Lestari'],
        ];
    }

    /**
     * Emails that may be used by the development-only quick login.
     *
     * @return array<int, string>
     */
    public static function emails(): array
    {
        return array_column(self::options(), 'email');
    }
}
