<?php

namespace App\Console\Commands;

use App\Services\XenditEventSweep;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Pemindai kandidat review, belum memverifikasi atau mencatat pembayaran. */
final class SweepXenditReview extends Command
{
    protected $signature = 'xendit:sweep-review';

    protected $description = 'Cari pasangan event Xendit test untuk pemeriksaan';

    public function handle(XenditEventSweep $sweep): int
    {
        // Tidak ada konfigurasi publik untuk mengaktifkannya. Jangan buka
        // webhook sampai monitoring, review dan rekonsiliasi siap.
        if (config('xendit.internal_worker_enabled') !== true) {
            $this->error('Pemindaian Xendit belum diaktifkan.');

            return self::FAILURE;
        }
        try {
            $result = $sweep->run();
        } catch (Throwable) {
            // Jangan catat exception mentah yang dapat memuat identitas atau
            // data sensitif query. Event tetap tersimpan untuk putaran ulang.
            Log::error('Pemindaian kandidat Xendit gagal; perlu pemeriksaan operator.');
            $this->error('Pemindaian Xendit gagal; perlu pemeriksaan operator.');

            return self::FAILURE;
        }
        $this->info('Diperiksa: '.$result['scanned'].'; kandidat: '.$result['matched']
            .'; menunggu: '.$result['waiting'].'; ditahan: '.$result['held'].'.');

        return self::SUCCESS;
    }
}
