<?php

namespace App\Services;

use App\Models\RentalOrderUnit;
use App\Models\User;
use App\Support\DemoPaymentCapability;
use App\Support\DepositPolicy;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Penerbit internal; belum terhubung ke endpoint atau QR. */
final class DemoPaymentLinkIssuer
{
    public function issue(User $requester, int $unitId, int $amount): string
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        if ($amount < 1 || $amount > 100000000) {
            throw ValidationException::withMessages(['amount' => 'Nominal demo tidak valid.']);
        }

        return DB::transaction(function () use ($requester, $unitId, $amount) {
            // Selaras dengan penghapusan profil: user sebelum unit.
            $customer = User::whereKey($requester->getKey())->lockForUpdate()->first();
            abort_unless($customer && $customer->role === 'customer' && $customer->is_active, 403);
            $unit = RentalOrderUnit::whereKey($unitId)->lockForUpdate()->firstOrFail();
            abort_unless($unit->order()->where('customer_id', $customer->id)->exists(), 404);

            $policy = app(RentalPaymentDeadline::class);
            $late = $policy->eligibleForLatePayment($unit);
            if (($unit->status !== 'confirmed' && ! $late)
                || (! $late && $policy->isDue($unit) && ! $unit->payment_review_hold)) {
                throw ValidationException::withMessages(['payment' => 'Unit belum dapat menerima konfirmasi demo.']);
            }
            $total = $unit->payableAmount();
            if ($total === null) {
                throw ValidationException::withMessages(['payment' => 'Setujui penawaran ongkos terlebih dahulu.']);
            }
            $allocation = app(XenditReservationProtection::class)->allocation($unit, 'payment');
            app(DemoPaymentPendingGuard::class)->requireNoPendingPayment($unit);
            if ($allocation['protected'] + $amount > $total) {
                throw ValidationException::withMessages(['amount' => 'Nominal melebihi sisa tagihan yang tersedia.']);
            }
            if ($allocation['manual'] === 0 && ! DepositPolicy::acceptsFirstPayment($amount, (int) $total)) {
                throw ValidationException::withMessages(['amount' => 'Nominal pertama kurang dari DP minimum.']);
            }

            // Semua penerbit untuk unit ini memegang lock unit yang sama.
            // Tautan yang sudah dikonsumsi tetap menyimpan hasil untuk retry.
            DB::table('rental_demo_payment_links')->where('unit_id', $unit->id)
                ->whereNull('payment_id')->whereNull('revoked_at')
                ->update(['revoked_at' => now(), 'updated_at' => now()]);
            $secret = DemoPaymentCapability::generate();
            DB::table('rental_demo_payment_links')->insert([
                'unit_id' => $unit->id,
                'issued_by' => $customer->id,
                'token_digest' => DemoPaymentCapability::digest($secret),
                'amount' => $amount,
                'expires_at' => now()->addMinutes(10),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $secret;
        }, 3);
    }
}
