<?php

namespace App\Support;

use App\Models\RentalOrder;
use App\Models\RentalOrderUnit;
use App\Models\User;

/**
 * Tautan WhatsApp siap kirim untuk alur sewa.
 *
 * Semua titik tunggu di alur sewa bergantung pada orang membuka aplikasi.
 * Tautan ini tidak mengirim pesan otomatis (tidak butuh kredensial gateway),
 * hanya menyiapkan chat dengan penerima yang benar dan pesan yang sudah mengisi
 * konteks unit, sehingga admin/pelanggan tinggal menekan kirim.
 */
class RentalWhatsApp
{
    /** Tautan pelanggan → admin toko (nomor dari konfigurasi laundry). */
    public static function adminLink(RentalOrder $order, RentalOrderUnit $unit): ?string
    {
        $brand = Laundry::name();
        $message = 'Halo admin '.$brand.', saya pelanggan pesanan '.$order->reference
            .' (unit '.$unit->product_name.'). Status unit: '.self::state($unit).'. Mohon dibantu. Terima kasih.';

        return WhatsApp::link(Laundry::whatsapp(), $message);
    }

    /** Tautan admin → pelanggan (nomor HP pelanggan). */
    public static function customerLink(RentalOrder $order, RentalOrderUnit $unit): ?string
    {
        $customer = $order->customer;
        if (! $customer instanceof User) {
            return null;
        }

        $message = 'Halo '.$customer->name.', ini admin '.Laundry::name().' terkait pesanan '.$order->reference
            .' (unit '.$unit->product_name.'). Status unit: '.self::state($unit).'. Mohon dibalas ya. Terima kasih.';

        return WhatsApp::link($customer->phone, $message);
    }

    /**
     * Ringkasan keadaan unit untuk kedua arah chat.
     *
     * Dulu fungsi ini adalah salinan ketiga aturan alur (setelah panel
     * pelanggan dan panel admin), sehingga admin bisa mengirim pesan "sedang
     * dikerjakan" untuk unit yang sebenarnya menunggu bukti bayar. Sekarang
     * kalimatnya diturunkan dari `UnitJourney` — satu tempat yang sama dengan
     * halaman unit — tetapi tetap memakai kata benda (bukan kalimat perintah),
     * karena yang dibaca penerima chat adalah keadaan, bukan tugas admin.
     *
     * Sengaja tidak memuat nominal pembayaran atau alamat lengkap: pesan
     * WhatsApp keluar dari sistem dan tidak bisa ditarik kembali.
     */
    public static function state(RentalOrderUnit $unit): string
    {
        $journey = UnitJourney::for($unit);

        return match ($journey['key']) {
            'cancelled' => 'dibatalkan',
            'confirm' => 'menunggu konfirmasi admin',
            'schedule_decide' => 'menunggu keputusan admin untuk perubahan jadwal',
            'transport_quote' => 'menunggu penawaran ongkos dari admin',
            'transport_approve' => 'menunggu persetujuan ongkos versi '.$unit->transport_quote_version,
            'design_review' => 'menunggu persetujuan desain'.($unit->previews->max('version') ? ' versi '.$unit->previews->max('version') : ''),
            'design_upload' => 'menunggu pratinjau desain dari admin',
            'payment_retry' => 'bukti pembayaran ditolak, menunggu bukti baru',
            'payment_verify' => 'menunggu verifikasi bukti pembayaran',
            'payment_submit' => 'menunggu pelunasan',
            'start_work' => 'menunggu pengerjaan',
            'mark_ready' => 'sedang dikerjakan',
            'hand_over' => 'siap diserahkan',
            'mark_return' => 'sudah diserahkan, menunggu pengembalian',
            'rating', 'done' => 'sudah selesai',
            default => 'dalam proses',
        };
    }
}
