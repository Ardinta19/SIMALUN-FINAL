<?php

namespace App\Services;

use App\Models\RentalOrderUnit;
use App\Models\RentalPayment;
use App\Models\User;
use App\Support\DemoPaymentCapability;
use App\Support\DepositPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Konsumsi internal; belum terhubung ke route/QR. */
final class DemoPaymentLinkConsumer
{
    /**
     * @return array{payment_id: int, created: bool}
     * Pemanggil bertanggung jawab menghapus berkas $proofPath yang baru
     * disimpan jika transaksi gagal atau hasilnya merupakan retry.
     */
    public function consume(string $secret, ?string $proofPath = null): array
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        $digest = DemoPaymentCapability::digest($secret);
        abort_if($digest === null, 404);
        // Pencarian ini hanya petunjuk untuk urutan kunci. Baris diverifikasi
        // kembali dengan locking read sebelum keputusan atau perubahan apa pun.
        $hint = DB::table('rental_demo_payment_links')->where('token_digest', $digest)
            ->first(['unit_id', 'issued_by']);
        abort_unless($hint, 404);

        return DB::transaction(function () use ($digest, $hint, $proofPath) {
            $customer = User::whereKey($hint->issued_by)->lockForUpdate()->first();
            abort_unless($customer && $customer->role === 'customer' && $customer->is_active, 404);
            $unit = RentalOrderUnit::whereKey($hint->unit_id)->lockForUpdate()->firstOrFail();
            abort_unless($unit->order()->where('customer_id', $customer->id)->exists(), 404);
            $link = DB::table('rental_demo_payment_links')->where('token_digest', $digest)
                ->where('unit_id', $unit->id)->where('issued_by', $customer->id)->lockForUpdate()->first();
            abort_unless($link, 404);
            // Kedaluwarsa dan pembatalan berlaku pula untuk retry. Caller tidak
            // boleh menafsirkan 404 sebagai izin membuat pembayaran baru.
            abort_if($link->revoked_at !== null || ! now()->lessThan(CarbonImmutable::parse($link->expires_at)), 404);
            if ($link->payment_id !== null) {
                return ['payment_id' => (int) $link->payment_id, 'created' => false];
            }

            $amount = (int) $link->amount;
            $policy = app(RentalPaymentDeadline::class);
            $late = $policy->eligibleForLatePayment($unit);
            if (($unit->status !== 'confirmed' && ! $late)
                || (! $late && $policy->isDue($unit) && ! $unit->payment_review_hold)) {
                throw ValidationException::withMessages(['payment' => 'Unit tidak dapat menerima konfirmasi demo saat ini.']);
            }
            $total = $unit->payableAmount();
            if ($total === null) throw ValidationException::withMessages(['payment' => 'Setujui penawaran ongkos terlebih dahulu.']);
            $allocation = app(XenditReservationProtection::class)->allocation($unit, 'payment');
            app(DemoPaymentPendingGuard::class)->requireNoPendingPayment($unit);
            if ($amount < 1 || $allocation['protected'] + $amount > $total) {
                throw ValidationException::withMessages(['amount' => 'Nominal melebihi sisa tagihan yang tersedia.']);
            }
            if ($allocation['manual'] === 0 && ! DepositPolicy::acceptsFirstPayment($amount, (int) $total)) {
                throw ValidationException::withMessages(['amount' => 'Nominal pertama kurang dari DP minimum.']);
            }
            $payment = $unit->payments()->create([
                'amount' => $amount,
                'proof_path' => $proofPath ?? RentalPayment::DEMO_PHONE_NO_PROOF_PREFIX.$unit->id.'-'.Str::uuid(),
                'status' => 'pending',
                'submitted_at' => now(),
            ]);
            DB::table('rental_demo_payment_links')->where('id', $link->id)->update([
                'payment_id' => $payment->id, 'updated_at' => now(),
            ]);
            app(RentalNotifications::class)->adminsForUnit(
                $unit, 'Konfirmasi demo dari HP',
                'Konfirmasi pembayaran demo unit '.$unit->product_name
                    .($proofPath ? ' dengan bukti' : ' tanpa berkas').' menunggu pemeriksaan.'
            );

            return ['payment_id' => (int) $payment->id, 'created' => true];
        }, 3);
    }
}
