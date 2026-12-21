<?php

namespace App\Console\Commands;

use App\Services\XenditEventSweep;
use App\Support\ScheduleHeartbeat;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/** Pemindai kandidat review, belum memverifikasi atau mencatat pembayaran. */
final class SweepXenditReview extends Command
{
    protected $signature = 'xendit:sweep-review';

    protected $description = 'Cari pasangan event Xendit test untuk pemeriksaan';

    public function handle(XenditEventSweep $sweep): int
    {
        if (config('xendit.internal_worker_enabled') !== true) {
            $this->error('Pemindaian Xendit belum diaktifkan.');

            return self::FAILURE;
        }
        try {
            // Denyut ditulis juga saat gagal, tetapi pesannya sengaja generik:
            // exception mentah dapat memuat identitas/data sensitif query dan
            // tidak boleh masuk cache yang tampil di dasbor maupun log.
            $result = ScheduleHeartbeat::record('xendit-sweep-review', function () use ($sweep): array {
                try {
                    return $sweep->run();
                } catch (Throwable) {
                    throw new RuntimeException('Pemindaian Xendit gagal.');
                }
            });
        } catch (Throwable) {
            Log::error('Pemindaian kandidat Xendit gagal; perlu pemeriksaan operator.');
            $this->error('Pemindaian Xendit gagal; perlu pemeriksaan operator.');

            return self::FAILURE;
        }
        $this->info('Diperiksa: '.$result['scanned'].'; kandidat: '.$result['matched']
            .'; menunggu: '.$result['waiting'].'; ditahan: '.$result['held'].'.');

        return self::SUCCESS;
    }
}
