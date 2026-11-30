<?php

namespace App\Console\Commands;

use App\Enums\FoodPostStatus;
use App\Models\FoodPost;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('foodbridge:cleanup-dusk-test-posts {--dry-run : Hanya tampilkan calon data test} {--force : Lewati konfirmasi}')]
#[Description('Nonaktifkan postingan artefak Dusk tanpa menghapus pengguna, klaim, atau transaksi')]
class CleanupDuskTestPosts extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $posts = FoodPost::query()
            ->where('status', FoodPostStatus::Tersedia->value)
            ->where('sisa_porsi', '>', 0)
            ->where('judul', 'like', 'Postingan Berklaim %')
            ->whereHas('claims', fn ($query) => $query->where('kode_verifikasi', 'ABC123'))
            ->get()
            ->filter(fn (FoodPost $post): bool => preg_match('/^Postingan Berklaim [a-f0-9]{13}$/', (string) $post->judul) === 1)
            ->values();

        if ($posts->isEmpty()) {
            $this->info('Tidak ada postingan artefak Dusk yang perlu dinonaktifkan.');

            return self::SUCCESS;
        }

        foreach ($posts as $post) {
            $this->line("#{$post->id} {$post->judul}");
        }

        if ($this->option('dry-run')) {
            $this->info("{$posts->count()} postingan akan dinonaktifkan (dry-run).");

            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->confirm('Nonaktifkan postingan tersebut?', true)) {
            return self::SUCCESS;
        }

        FoodPost::query()
            ->whereIn('id', $posts->modelKeys())
            ->update([
                'status' => FoodPostStatus::Habis->value,
                'sisa_porsi' => 0,
            ]);

        $this->info("{$posts->count()} postingan artefak Dusk dinonaktifkan.");

        return self::SUCCESS;
    }
}
