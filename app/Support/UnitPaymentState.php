<?php

namespace App\Support;

use App\Models\RentalOrderUnit;
use App\Services\RentalDesignDeadline;
use App\Services\RentalPaymentDeadline;

/**
 * Angka dan tenggat pembayaran satu unit, dihitung sekali di luar Blade.
 *
 * Halaman detail unit dulu memanggil dua kebijakan langsung dari tampilan:
 *
 *     $deadlinePolicy = app(\App\Services\RentalPaymentDeadline::class);
 *     $designPolicy   = app(\App\Services\RentalDesignDeadline::class);
 *
 * Cara itu membuat aturan bisnis (boleh kirim bukti atau tidak, batas tenggat,
 * batas desain) hidup di dalam berkas tampilan. Akibatnya aturan tersebut tidak
 * bisa diuji tanpa merender halaman, dan pengendali tidak punya cara mengetahui
 * keadaan yang sama dengan yang dilihat pelanggan.
 *
 * Kelas ini memindahkan seluruh perhitungan itu ke satu tempat. Pengendali
 * membuatnya sekali, tampilan hanya membaca propertinya, dan aturan yang sama
 * tetap dapat dipakai di tempat lain (misalnya pengingat atau panel admin).
 */
final class UnitPaymentState
{
    public function __construct(
        /** Sudah dibayar dan diverifikasi, dikurangi dana yang sudah dikembalikan. */
        public readonly int $netPaid,
        /** Bukti yang masih menunggu pemeriksaan admin. */
        public readonly int $pendingAmount,
        /** Sisa yang harus dibayar; null bila unit belum punya tagihan. */
        public readonly ?int $payable,
        /** Pelanggan masih boleh mengirim bukti setelah tenggat (masa tenggang). */
        public readonly bool $lateEligible,
        /** Formulir bukti pembayaran boleh ditampilkan sekarang. */
        public readonly bool $canSubmit,
        /** Batas kirim bukti (12.00 WIB sehari setelah penerimaan). */
        public readonly \Carbon\CarbonImmutable $graceDeadlineBatas,
        /** Batas yang sama, hanya diisi bila unit batal karena tenggat pembayaran. */
        public readonly ?\Carbon\CarbonImmutable $graceDeadline,
        public readonly ?\Carbon\CarbonImmutable $designDeadline,
        public readonly bool $designOverridden,
    ) {}

    public static function for(
        RentalOrderUnit $unit,
        ?RentalPaymentDeadline $payment = null,
        ?RentalDesignDeadline $design = null,
    ): self {
        $payment ??= app(RentalPaymentDeadline::class);
        $design ??= app(RentalDesignDeadline::class);

        // Refund mengurangi uang yang benar-benar diterima, jadi ikut dikurangkan
        // dari total terverifikasi — persis seperti perhitungan sebelumnya.
        $netPaid = (int) $unit->payments->where('status', 'verified')->sum('amount')
            - (int) $unit->payments->sum(fn ($item) => $item->refunds->sum('amount'));
        $pendingAmount = (int) $unit->payments->where('status', 'pending')->sum('amount');
        $payable = $unit->payableAmount();
        $lateEligible = $payment->eligibleForLatePayment($unit);
        $canSubmit = $lateEligible
            || ($unit->status === 'confirmed' && (! $payment->isDue($unit) || $unit->payment_review_hold));

        return new self(
            netPaid: $netPaid,
            pendingAmount: $pendingAmount,
            payable: $payable === null ? null : (int) $payable,
            lateEligible: $lateEligible,
            canSubmit: $canSubmit,
            graceDeadlineBatas: $payment->graceDeadline($unit),
            graceDeadline: $unit->cancel_code === 'payment_timeout' ? $payment->graceDeadline($unit) : null,
            designDeadline: $design->deadline($unit),
            designOverridden: (bool) $unit->designOverrideActive(),
        );
    }

    /** Sisa tagihan yang belum tertutup oleh uang terverifikasi maupun bukti tertunda. */
    public function outstanding(): ?int
    {
        return $this->payable === null ? null : max(0, $this->payable - $this->netPaid - $this->pendingAmount);
    }

    public function hasOutstanding(): bool
    {
        return ($this->outstanding() ?? 0) > 0;
    }
}
