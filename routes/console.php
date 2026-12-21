<?php

use Illuminate\Support\Facades\Artisan;

// Requires a running Laravel scheduler; execution is idempotent.
//
// Setiap perintah menulis DENYUT lewat `ScheduleHeartbeat::record()`. Denyut
// itu yang dibaca dasbor admin: tanpa itu, penjadwal yang mati tidak punya
// gejala apa pun — konfirmasi tidak dibatalkan, pengingat tidak terkirim, dan
// tidak ada satu pun layar yang berubah. Bila pekerjaan melempar galat, denyut
// tetap ditulis beserta pesannya, lalu galat diteruskan ke penjadwal.
//
// `withoutOverlapping(menit)` diberi batas waktu eksplisit: tanpa argumen,
// Laravel mengunci tugas selama 1440 menit. Bila satu proses mati di tengah
// jalan (mis. server restart), kunci itu tertinggal dan tugas yang berjalan
// tiap menit berhenti sehari penuh — unit yang seharusnya batal atau
// pengingat yang seharusnya terkirim tidak pernah diproses.
//
// `onOneServer()` memakai cache store bersama (bawaan `database`), jadi bila
// cron terpasang di lebih dari satu server tetap hanya satu yang menjalankan.
Artisan::command('rental:expire-confirmations', function (\App\Services\ExpireRentalConfirmations $expiry) {
    $jumlah = \App\Support\ScheduleHeartbeat::record('expire-confirmations', fn () => $expiry->run());
    $this->info('Unit dibatalkan: '.$jumlah);
})->purpose('Batalkan unit yang melewati batas konfirmasi admin');

\Illuminate\Support\Facades\Schedule::command('rental:expire-confirmations')->everyMinute()->withoutOverlapping(5)->onOneServer();

Artisan::command('rental:expire-payments', function (\App\Services\ExpireRentalPayments $expiry) {
    $result = \App\Support\ScheduleHeartbeat::record('expire-payments', fn () => $expiry->run());
    $this->info('Unit dibatalkan: '.$result['cancelled'].'; masa kelanjutan berakhir: '.$result['forfeited']);
})->purpose('Proses tenggat pelunasan sewa');
\Illuminate\Support\Facades\Schedule::command('rental:expire-payments')->everyMinute()->withoutOverlapping(5)->onOneServer();

// Pengingat dua arah: bukti bayar yang menganggur, pelunasan H-1, toleransi
// pembayaran terlambat (H+1 pukul 12.00 WIB), dan respons desain. Tidak mengubah
// status apa pun; hanya memberi tahu pihak yang seharusnya bergerak. Idempoten
// per unit+jenis+penerima+tanggal.
Artisan::command('rental:remind', function (\App\Services\RentalReminders $reminders) {
    $result = \App\Support\ScheduleHeartbeat::record('remind', fn () => $reminders->run());
    $this->info('Pengingat terkirim: bukti='.$result['proof'].', pelunasan='.$result['due'].', toleransi='.$result['grace'].' (admin '.$result['grace_admin'].'), desain='.$result['design'].', eskalasi='.$result['design_escalation'].', kembali='.$result['return'].', ongkos_admin='.$result['transport_quote'].', ongkos_pelanggan='.$result['transport_approval'].', acara_lewat='.$result['event_overdue']);
})->purpose('Kirim pengingat bukti bayar, pelunasan, toleransi, desain, ongkos, acara lewat, dan pengembalian');

\Illuminate\Support\Facades\Schedule::command('rental:remind')->everyFiveMinutes()->withoutOverlapping(10)->onOneServer();

// Worker Xendit hanya menyiapkan kandidat review, bukan pembayaran. Tetap
// tertutup tanpa opt-in internal dan tidak boleh dipakai untuk dana nyata.
\Illuminate\Support\Facades\Schedule::command('xendit:sweep-review')->everyMinute()
    ->withoutOverlapping(5)->onOneServer()
    ->when(static fn () => config('xendit.internal_worker_enabled') === true);
\Illuminate\Support\Facades\Schedule::command('xendit:sweep-bookings')->everyMinute()
    ->withoutOverlapping(5)->onOneServer()
    ->when(static fn () => config('xendit.internal_booking_worker_enabled') === true
        && config('xendit.internal_booking_enabled') === true);

// Penutupan otomatis unit yang telanjur tidak ditandai kembali oleh admin.
// Berjalan sekali sehari dini hari agar antrean "aktif" dan rating pelanggan
// tidak menggantung selamanya; setiap penutupan tercatat di riwayat progres
// sebagai tindakan Sistem dan memberi tahu pelanggan serta admin.
Artisan::command('rental:close-events', function (\App\Services\RentalAutoClose $closer) {
    $result = \App\Support\ScheduleHeartbeat::record('close-events', fn () => $closer->run());
    $this->info('Unit ditutup otomatis: '.$result['closed'].' (toleransi '.\App\Services\RentalAutoClose::GRACE_DAYS.' hari setelah tanggal kembali).');
})->purpose('Tutup unit yang tidak ditandai kembali setelah masa tenggang');

\Illuminate\Support\Facades\Schedule::command('rental:close-events')->dailyAt('02:00')->timezone('Asia/Jakarta')->withoutOverlapping(30)->onOneServer();

// Pemberitahuan lama: hanya yang sudah dibaca dan lebih tua dari 90 hari.
// Perintahnya kelas biasa di `app/Console/Commands`, jadi didaftarkan otomatis
// oleh Laravel (tidak perlu dibungkus Artisan::command di sini).
\Illuminate\Support\Facades\Schedule::command('rental:prune-notifications')->dailyAt('03:10')->timezone('Asia/Jakarta')->withoutOverlapping(30)->onOneServer();
