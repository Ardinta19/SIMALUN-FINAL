<?php

namespace App\Support;

use App\Models\RentalOrderUnit;
use App\Services\RentalAutoClose;
use Carbon\CarbonImmutable;

/**
 * Kapan sebuah pesanan boleh dinilai.
 *
 * Aturan ini dulu ditulis dua kali: sekali di `RentalFeedbackController`
 * (penentu sah/tidaknya kiriman rating) dan sekali lagi di
 * `rental/show.blade.php` (penentu tampil/tidaknya formulir). Dua salinan untuk
 * satu aturan berarti satu perubahan di sisi server bisa meninggalkan formulir
 * yang tetap tampil padahal kirimannya pasti ditolak — atau sebaliknya,
 * formulir hilang padahal server menerimanya.
 *
 * Sekarang keduanya memanggil kelas ini, jadi tampilan dan penjaga server tidak
 * mungkin berbeda pendapat.
 */
final class OrderRating
{
    /**
     * Batas "tanggal acara sudah lewat jauh".
     *
     * Unit yang telanjur menggantung (admin belum menandai kembali) tidak boleh
     * memblokir rating selamanya, jadi setelah tenggang penutupan otomatis unit
     * dianggap tuntas.
     */
    public static function graceCutoff(?CarbonImmutable $now = null): CarbonImmutable
    {
        return ($now ?? CarbonImmutable::now('Asia/Jakarta'))
            ->startOfDay()
            ->subDays(RentalAutoClose::GRACE_DAYS);
    }

    public static function unitSettled(RentalOrderUnit $unit, ?CarbonImmutable $cutoff = null): bool
    {
        $cutoff ??= self::graceCutoff();

        if ($unit->status === 'cancelled') {
            return true;
        }

        if ($unit->status !== 'confirmed') {
            return false;
        }

        if ($unit->progress === 'returned') {
            return true;
        }

        return $unit->event_on !== null && $unit->event_on->lessThanOrEqualTo($cutoff);
    }

    /**
     * Syarat lengkap: minimal satu unit tidak dibatalkan, dan **semua** unit
     * sudah tuntas. Pesanan yang seluruhnya batal tidak bisa dinilai.
     *
     * @param  iterable<int, RentalOrderUnit>  $units
     */
    public static function eligible(iterable $units, ?CarbonImmutable $cutoff = null): bool
    {
        $cutoff ??= self::graceCutoff();
        $adaYangBerlaku = false;
        $semuaTuntas = true;

        foreach ($units as $unit) {
            if ($unit->status !== 'cancelled') {
                $adaYangBerlaku = true;
            }

            if (! self::unitSettled($unit, $cutoff)) {
                $semuaTuntas = false;
            }
        }

        return $adaYangBerlaku && $semuaTuntas;
    }

    /** Kalimat penolakan yang sama dipakai controller dan (bila perlu) tampilan. */
    public static function rejectionMessage(): string
    {
        return 'Rating pesanan tersedia setelah seluruh unit selesai atau dibatalkan, '
            .'atau setelah tanggal acara lewat lebih dari '.RentalAutoClose::GRACE_DAYS
            .' hari, dengan minimal satu unit yang tidak dibatalkan.';
    }
}
