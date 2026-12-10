<?php

namespace Database\Seeders;

use App\Enums\AccountStatus;
use App\Enums\FoodPostStatus;
use App\Models\DonorProfile;
use App\Models\FoodCategory;
use App\Models\FoodPost;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

class FoodPostSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $activeDonors = DonorProfile::query()
            ->whereHas('user', fn ($q) => $q->where('status_akun', AccountStatus::Aktif->value))
            ->get()
            ->keyBy(fn ($donor) => $donor->user->email);

        $categories = FoodCategory::query()->get()->keyBy('nama_kategori');
        $admin = User::query()->where('email', 'admin@foodbridge.test')->first();

        $posts = [
            [
                'donor' => 'donor@foodbridge.test',
                'judul' => 'Nasi Ayam Geprek Tersedia',
                'deskripsi' => 'Nasi ayam geprek siap santap, porsi cukup untuk satu orang.',
                'jumlah_porsi' => 10,
                'sisa_porsi' => 10,
                'status' => FoodPostStatus::Tersedia,
                'category' => 'Protein',
                'days' => 2,
            ],
            [
                'donor' => 'donor@foodbridge.test',
                'judul' => 'Sayur Asem Habis',
                'deskripsi' => 'Sayur asem segar, stok sudah habis.',
                'jumlah_porsi' => 5,
                'sisa_porsi' => 0,
                'status' => FoodPostStatus::Habis,
                'days' => 1,
            ],
            [
                'donor' => 'donor@foodbridge.test',
                'judul' => 'Buah Pisang Kedaluwarsa',
                'deskripsi' => 'Pisang matang, sudah melewati batas konsumsi.',
                'jumlah_porsi' => 8,
                'sisa_porsi' => 8,
                'status' => FoodPostStatus::Kedaluwarsa,
                'days' => -1,
            ],
            [
                'donor' => 'donor2@foodbridge.test',
                'judul' => 'Tempe Goreng Tersedia',
                'deskripsi' => 'Tempe goreng renyah, cocok untuk lauk.',
                'jumlah_porsi' => 6,
                'sisa_porsi' => 6,
                'status' => FoodPostStatus::Tersedia,
                'days' => 3,
            ],
            [
                'donor' => 'donor2@foodbridge.test',
                'judul' => 'Teh Manis Habis',
                'deskripsi' => 'Teh manis dingin, stok habis.',
                'jumlah_porsi' => 12,
                'sisa_porsi' => 0,
                'status' => FoodPostStatus::Habis,
                'days' => 1,
            ],
            [
                'donor' => 'donor3@foodbridge.test',
                'judul' => 'Alpukat Mentega Kedaluwarsa',
                'deskripsi' => 'Alpukat mentega sudah kedaluwarsa.',
                'jumlah_porsi' => 4,
                'sisa_porsi' => 4,
                'status' => FoodPostStatus::Kedaluwarsa,
                'days' => -2,
            ],
            [
                'donor' => 'donor3@foodbridge.test',
                'judul' => 'Roti Gandum Tersedia',
                'deskripsi' => 'Roti gandum sehat untuk sarapan.',
                'jumlah_porsi' => 7,
                'sisa_porsi' => 7,
                'status' => FoodPostStatus::Tersedia,
                'days' => 2,
            ],
            [
                'donor' => 'donor@foodbridge.test',
                'judul' => 'Nasi Ayam Box Demo Tarik',
                'deskripsi' => 'Nasi ayam box siap santap tanpa klaim, disiapkan untuk pengujian penarikan oleh Administrator.',
                'jumlah_porsi' => 12,
                'sisa_porsi' => 12,
                'status' => FoodPostStatus::Tersedia,
                'category' => 'Karbohidrat',
                'days' => 2,
            ],
            [
                'donor' => 'donor@foodbridge.test',
                'judul' => 'Nasi Goreng Ditarik Admin',
                'deskripsi' => 'Contoh postingan yang telah ditarik oleh Administrator untuk demo PBI-25.',
                'jumlah_porsi' => 10,
                'sisa_porsi' => 10,
                'status' => FoodPostStatus::Ditarik,
                'category' => 'Karbohidrat',
                'days' => 2,
                'alasan_penarikan' => 'Foto tidak sesuai dengan makanan yang dijelaskan.',
                'ditarik_at' => Carbon::now()->subHours(2),
                'ditarik_oleh' => $admin?->id,
            ],
        ];

        // Historical posts used by ClaimSeeder to demonstrate a long claim history
        // (more than ten rows) without adding stock to the recipient catalog.
        foreach (range(1, 9) as $index) {
            $posts[] = [
                'donor' => $index % 2 === 0 ? 'donor2@foodbridge.test' : 'donor@foodbridge.test',
                'judul' => sprintf('Nasi Kotak Riwayat %02d', $index),
                'deskripsi' => 'Postingan riwayat untuk data demo halaman Klaim Saya.',
                'jumlah_porsi' => 6,
                'sisa_porsi' => 0,
                'status' => FoodPostStatus::Habis,
                'category' => 'Karbohidrat',
                'days' => 1,
            ];
        }

        foreach ($posts as $data) {
            $donor = $activeDonors->get($data['donor']);

            if (! $donor) {
                continue;
            }

            FoodPost::updateOrCreate(
                ['judul' => $data['judul'], 'donor_id' => $donor->id],
                [
                    'deskripsi' => $data['deskripsi'],
                    'foto' => 'seed/placeholder.webp',
                    'jumlah_porsi' => $data['jumlah_porsi'],
                    'sisa_porsi' => $data['sisa_porsi'],
                    'lokasi_penjemputan' => $donor->nama_usaha,
                    'alamat' => $donor->alamat,
                    'catatan_kurir' => null,
                    'lat' => $donor->lat,
                    'lng' => $donor->lng,
                    'batas_konsumsi' => Carbon::now()->addDays($data['days']),
                    'status' => $data['status'],
                    'donor_id' => $donor->id,
                    'category_id' => $categories->get($data['category'] ?? 'Karbohidrat')?->id,
                    'alasan_penarikan' => $data['alasan_penarikan'] ?? null,
                    'ditarik_at' => $data['ditarik_at'] ?? null,
                    'ditarik_oleh' => $data['ditarik_oleh'] ?? null,
                ]
            );
        }
    }
}
