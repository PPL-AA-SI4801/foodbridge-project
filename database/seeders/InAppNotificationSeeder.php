<?php

namespace Database\Seeders;

use App\Enums\NotificationType;
use App\Models\InAppNotification;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class InAppNotificationSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $admin = User::where('email', 'admin@foodbridge.test')->first();
        $donor = User::where('email', 'donor@foodbridge.test')->first();
        $recipient = User::where('email', 'penerima@foodbridge.test')->first();
        $blockedDonor = User::where('email', 'donor-blocked@foodbridge.test')->first();
        $blockedRecipient = User::where('email', 'penerima-blocked@foodbridge.test')->first();

        $notifications = [];

        if ($admin) {
            $notifications[] = [
                'user_id' => $admin->id,
                'judul' => 'Akun Menunggu Verifikasi',
                'pesan' => 'Terdapat pendaftar baru yang menunggu verifikasi.',
                'tipe' => NotificationType::Account->value,
                'is_read' => false,
            ];
            $notifications[] = [
                'user_id' => $admin->id,
                'judul' => 'Postingan Makanan Dihapus',
                'pesan' => 'Sebuah postingan makanan telah dihapus oleh administrator.',
                'tipe' => NotificationType::FoodPost->value,
                'is_read' => true,
            ];
        }

        if ($donor) {
            $notifications[] = [
                'user_id' => $donor->id,
                'judul' => 'Pengajuan Klaim Baru',
                'pesan' => 'Penerima mengajukan klaim sebanyak 2 porsi pada postingan Nasi Ayam Geprek Tersedia.',
                'tipe' => NotificationType::Claim->value,
                'is_read' => false,
            ];
            $notifications[] = [
                'user_id' => $donor->id,
                'judul' => 'Permintaan Makanan Baru di Request Board',
                'pesan' => 'Panti Penerima Demo membutuhkan "Kebutuhan Beras Mendesak" (5 porsi) sebelum besok.',
                'tipe' => NotificationType::FoodRequest->value,
                'is_read' => false,
            ];
            $notifications[] = [
                'user_id' => $donor->id,
                'judul' => 'Laporan Makanan',
                'pesan' => 'Terdapat laporan terkait postingan makanan Anda.',
                'tipe' => NotificationType::Report->value,
                'is_read' => true,
            ];
            $notifications[] = [
                'user_id' => $donor->id,
                'judul' => 'Postingan Ditarik',
                'pesan' => 'Postingan makanan "Nasi Goreng Ditarik Admin" milik usaha Anda telah ditarik oleh Administrator. Alasan: Foto tidak sesuai dengan makanan yang dijelaskan.',
                'tipe' => NotificationType::FoodPost->value,
                'is_read' => false,
            ];
        }

        if ($recipient) {
            $notifications[] = [
                'user_id' => $recipient->id,
                'judul' => 'Klaim Disetujui',
                'pesan' => 'Klaim Anda untuk makanan "Tempe Goreng Tersedia" telah disetujui oleh donor.',
                'tipe' => NotificationType::Claim->value,
                'is_read' => false,
            ];
            $notifications[] = [
                'user_id' => $recipient->id,
                'judul' => 'Klaim Ditolak',
                'pesan' => 'Mohon maaf, klaim Anda untuk makanan "Sayur Asem Habis" ditolak oleh donor.',
                'tipe' => NotificationType::Claim->value,
                'is_read' => true,
            ];
            $notifications[] = [
                'user_id' => $recipient->id,
                'judul' => 'Permintaan Makanan Anda Direspons Donatur',
                'pesan' => 'Donatur Toko Donor Demo memenuhi permintaan "Kebutuhan Beras Mendesak".',
                'tipe' => NotificationType::FoodRequest->value,
                'is_read' => false,
            ];
        }

        if ($blockedDonor) {
            $notifications[] = [
                'user_id' => $blockedDonor->id,
                'judul' => 'Akun Anda Diblokir',
                'pesan' => 'Akun Anda telah diblokir oleh administrator. Alasan: Terbukti menyalahgunakan data penerima.',
                'tipe' => NotificationType::Account->value,
                'is_read' => false,
            ];
        }

        if ($blockedRecipient) {
            $notifications[] = [
                'user_id' => $blockedRecipient->id,
                'judul' => 'Akun Anda Diblokir',
                'pesan' => 'Akun Anda telah diblokir oleh administrator. Alasan: Terbukti membuat laporan palsu berulang kali.',
                'tipe' => NotificationType::Account->value,
                'is_read' => false,
            ];
        }

        foreach ($notifications as $data) {
            InAppNotification::firstOrCreate(
                [
                    'user_id' => $data['user_id'],
                    'judul' => $data['judul'],
                    'pesan' => $data['pesan'],
                ],
                $data
            );
        }
    }
}
