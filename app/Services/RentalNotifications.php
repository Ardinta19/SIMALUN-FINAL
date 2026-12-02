<?php

namespace App\Services;

use App\Models\RentalOrder;
use App\Models\RentalOrderUnit;
use App\Models\User;
use App\Notifications\RentalUpdate;
use App\Support\UnitJourney;
use Illuminate\Support\Facades\Notification;

class RentalNotifications
{
    /**
     * Database notifications are written in the same transaction as the state change.
     * `$unit` opsional: bila notifikasi menyangkut satu papan, id unitnya ikut
     * disimpan supaya tautan notifikasi dapat membuka unit itu langsung, bukan
     * hanya halaman pesanan yang mungkin berisi beberapa papan.
     */
    public function customer(RentalOrder $order, string $title, string $message, ?RentalOrderUnit $unit = null): void
    {
        $customer = $order->customer;
        if ($customer && $customer->dapatMenerimaNotifikasi()) {
            $customer->notify(new RentalUpdate($order->id, $title, $this->denganLangkah($message, $unit, 'customer'), $unit?->id));
        }
    }

    /** Notifikasi untuk pelanggan yang menyangkut satu unit tertentu. */
    public function customerForUnit(RentalOrderUnit $unit, string $title, string $message): void
    {
        $this->customer($unit->order, $title, $message, $unit);
    }

    /** @param RentalOrderUnit|null $unit lihat catatan pada `customer()`. */
    public function admins(RentalOrder $order, string $title, string $message, ?RentalOrderUnit $unit = null): void
    {
        $admins = User::where('role', 'admin')->where('is_active', true)->get();
        Notification::send($admins, new RentalUpdate($order->id, $title, $this->denganLangkah($message, $unit, 'admin'), $unit?->id));
    }

    /**
     * Tempelkan langkah berikutnya di ujung pesan, memakai `UnitJourney`.
     *
     * Judul notifikasi tetap menyebut **peristiwa** ("Bukti pembayaran
     * diterima") — itu yang benar untuk sebuah kabar. Yang ditambahkan adalah
     * kalimat penutup berisi apa yang harus dilakukan penerimanya, dan kalimat
     * itu berasal dari kelas yang sama dengan halaman unit. Dulu setiap
     * pemanggil menulis sendiri, sehingga notifikasi bisa menyuruh langkah yang
     * sudah selesai.
     *
     * Bila unitnya tidak ada (notifikasi tingkat pesanan) atau journey tidak
     * memberi langkah, pesan tidak diubah.
     */
    private function denganLangkah(string $message, ?RentalOrderUnit $unit, string $audiens): string
    {
        if ($unit === null) {
            return $message;
        }

        try {
            $journey = UnitJourney::for($unit);
        } catch (\Throwable) {
            // Notifikasi tidak boleh gagal hanya karena satu relasi belum ada.
            return $message;
        }

        if (($journey['actor'] ?? UnitJourney::NONE) === UnitJourney::NONE) {
            return $message;
        }

        $langkah = $audiens === 'admin'
            ? (string) $journey['label']
            : UnitJourney::customerLabel($journey);

        return rtrim($message, ' ').' Langkah berikutnya: '.$langkah.'.';
    }

    /** Notifikasi admin yang menyangkut satu unit tertentu. */
    public function adminsForUnit(RentalOrderUnit $unit, string $title, string $message): void
    {
        $this->admins($unit->order, $title, $message, $unit);
    }
}
