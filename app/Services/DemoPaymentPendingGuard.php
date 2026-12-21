<?php

namespace App\Services;

use App\Models\RentalOrderUnit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/** Caller wajib terlebih dahulu mengunci baris unit dalam transaksi. */
final class DemoPaymentPendingGuard
{
    /** Jangan terbitkan atau gunakan izin demo bila bukti apa pun masih pending. */
    public function requireNoPendingPayment(RentalOrderUnit $unit): void
    {
        $pending = $unit->payments()->where('status', 'pending')->orderBy('id')->lockForUpdate()->first(['id']);
        if ($pending) {
            throw ValidationException::withMessages(['payment' => 'Masih ada pembayaran yang menunggu pemeriksaan admin.']);
        }
    }

    /** Jangan kirim bukti manual saat konfirmasi dari izin demo masih pending. */
    public function requireNoPendingDemo(RentalOrderUnit $unit): void
    {
        // Tabel opsional pada instalasi yang belum dimigrasi. Di produksi fitur
        // demo tidak aktif, dan perilaku pembayaran manual tidak diubah.
        if (! app()->environment(['local', 'testing']) || ! Schema::hasTable('rental_demo_payment_links')) return;
        $pending = DB::table('rental_demo_payment_links as links')
            ->join('rental_payments as payments', 'payments.id', '=', 'links.payment_id')
            ->where('links.unit_id', $unit->id)->where('payments.status', 'pending')
            ->lockForUpdate()->first(['links.id']);
        if ($pending) {
            throw ValidationException::withMessages(['payment' => 'Konfirmasi demo sebelumnya masih menunggu pemeriksaan admin.']);
        }
    }
}
