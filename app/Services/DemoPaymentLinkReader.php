<?php

namespace App\Services;

use App\Models\RentalOrderUnit;
use App\Models\User;
use App\Support\DemoPaymentCapability;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Pembacaan untuk lembar demo. Hasil adalah snapshot, bukan izin mencatat. */
final class DemoPaymentLinkReader
{
    /** @return array{unit: RentalOrderUnit, amount: int, used: bool} */
    public function read(string $secret): array
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        $digest = DemoPaymentCapability::digest($secret);
        abort_if($digest === null, 404);
        $link = DB::table('rental_demo_payment_links')->where('token_digest', $digest)->first();
        abort_unless($link && $link->revoked_at === null && now()->lessThan(CarbonImmutable::parse($link->expires_at)), 404);
        $customer = User::whereKey($link->issued_by)->where('role', 'customer')->where('is_active', true)->first();
        abort_unless($customer, 404);
        $unit = RentalOrderUnit::with(['order', 'payments.refunds'])->find($link->unit_id);
        abort_unless($unit && $unit->order && (int) $unit->order->customer_id === (int) $customer->id, 404);

        // Tidak mengirim id payment atau status transaksi kepada pembawa token.
        // Consumer wajib memvalidasi dan mengunci ulang saat POST.
        return ['unit' => $unit, 'amount' => (int) $link->amount, 'used' => $link->payment_id !== null];
    }
}
