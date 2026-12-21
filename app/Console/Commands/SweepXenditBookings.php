<?php

namespace App\Console\Commands;

use App\Services\XenditBookingSweep;
use App\Support\ScheduleHeartbeat;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/** Pekerja TEST yang tertutup sampai integrasi benar-benar siap. */
final class SweepXenditBookings extends Command
{
    protected $signature = 'xendit:sweep-bookings';

    protected $description = 'Periksa kandidat pembukuan pembayaran Xendit test';

    public function handle(XenditBookingSweep $sweep): int
    {
        if (config('xendit.internal_booking_worker_enabled') !== true || config('xendit.internal_booking_enabled') !== true) {
            $this->error('Pemindaian pembukuan Xendit belum diaktifkan.');

            return self::FAILURE;
        }
        try {
            // Lihat SweepXenditReview: denyut wajib, pesan galat wajib generik.
            $result = ScheduleHeartbeat::record('xendit-sweep-bookings', function () use ($sweep): array {
                try {
                    return $sweep->run();
                } catch (Throwable) {
                    throw new RuntimeException('Pemindaian pembukuan Xendit gagal.');
                }
            });
        } catch (Throwable) {
            Log::error('Pemindaian pembukuan Xendit gagal; perlu pemeriksaan operator.');
            $this->error('Pemindaian pembukuan Xendit gagal; perlu pemeriksaan operator.');

            return self::FAILURE;
        }
        $this->info('Diperiksa: '.$result['scanned'].'; dicatat: '.$result['booked']
            .'; duplikat: '.$result['duplicate'].'; ditahan: '.$result['held'].'.');

        return self::SUCCESS;
    }
}
