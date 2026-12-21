<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Symfony\Component\Process\Process;

#[Signature('dusk:courier-handover
    {--slowmo=500 : Jeda antar aksi browser dalam milidetik (0 = tanpa jeda)}
    {--tc= : Jalankan hanya TC tertentu, contoh: 03 atau test_tc23_03}
    {--headless : Jalankan Chrome tanpa jendela (default: Chrome pop up)}')]
#[Description('Jalankan CourierHandoverTest dengan slow motion dan Chrome pop up')]
class DuskCourierHandoverCommand extends Command
{
    private const DEFAULT_SLOW_MS = 500;

    public function handle(): int
    {
        $slowmo = $this->option('slowmo');
        $slowMs = ($slowmo === null || $slowmo === '')
            ? self::DEFAULT_SLOW_MS
            : max(0, (int) $slowmo);

        $filter = 'CourierHandoverTest';
        $tc = trim((string) $this->option('tc'));

        if ($tc !== '') {
            $filter = preg_match('/^\d{1,2}$/', $tc) === 1
                ? 'test_tc23_'.str_pad($tc, 2, '0', STR_PAD_LEFT)
                : $tc;
        }

        $browse = ! $this->option('headless');

        $command = [
            PHP_BINARY,
            base_path('artisan'),
            'dusk',
            '--without-tty',
        ];

        if ($browse) {
            $command[] = '--browse';
        }

        // --filter adalah opsi PHPUnit; taruh setelah opsi Dusk agar terbaca.
        $command[] = '--filter='.$filter;

        $this->info(sprintf(
            'Menjalankan %s | slow-mo %d ms | Chrome %s',
            $filter,
            $slowMs,
            $browse ? 'pop up' : 'headless',
        ));

        $process = new Process($command, base_path(), [
            'DUSK_SLOW_MS' => (string) $slowMs,
            'DUSK_HEADLESS_DISABLED' => $browse ? 'true' : false,
        ]);

        $process->setTimeout(null);

        return $process->run(function (string $type, string $line): void {
            $this->output->write($line);
        });
    }
}
