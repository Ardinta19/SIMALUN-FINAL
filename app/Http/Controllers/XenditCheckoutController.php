<?php

namespace App\Http\Controllers;

use App\Models\RentalOrder;
use App\Models\RentalOrderUnit;
use App\Models\RentalXenditAttempt;
use App\Models\RentalXenditReceipt;
use App\Models\User;
use App\Services\RentalPaymentDeadline;
use App\Services\XenditReservationProtection;
use App\Services\XenditSessionDispatch;
use App\Services\XenditSessionReservation;
use App\Support\XenditSessionClient;
use App\Support\XenditTestFeature;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/** Alur customer untuk uji terisolasi; seluruh gerbang tertutup secara default. */
final class XenditCheckoutController extends Controller
{
    public function store(Request $request, RentalOrderUnit $unit)
    {
        abort_unless(XenditTestFeature::enabled(), 404);
        $data = $request->validate(['amount' => ['required', 'integer', 'min:1', 'max:100000000']]);
        $business = config('xendit.internal_business_id');
        $secret = config('xendit.internal_secret_key');
        try {
            // Validasi konfigurasi sebelum membuat reservasi yang tidak dapat
            // dilepas otomatis. Format saja tidak membuktikan test mode.
            new XenditSessionClient($secret, $business);
            $attempt = app(XenditSessionReservation::class)->reserve((int) $unit->id, (int) $request->user()->id, (int) $data['amount'], $business);
            $state = app(XenditSessionDispatch::class)->dispatch((int) $attempt->id, $business, $secret);
        } catch (DomainException|InvalidArgumentException) {
            throw ValidationException::withMessages(['xendit' => 'Pembayaran Xendit belum dapat dimulai. Periksa tagihan atau hubungi admin.']);
        }
        if ($state !== 'open') {
            throw ValidationException::withMessages(['xendit' => 'Status sesi belum pasti atau memerlukan pemeriksaan. Jangan membuat sesi baru; hubungi admin.']);
        }

        return redirect()->route('rental.xendit.checkout', $attempt)->header('Cache-Control', 'no-store');
    }

    public function checkout(Request $request, RentalXenditAttempt $attempt)
    {
        abort_unless(XenditTestFeature::enabled(), 404);
        // Lookup sebelum transaksi hanya untuk urutan lock; validasi ulang
        // pemilik, relasi, nominal dan state pada baris yang terkunci.
        $unitId = $attempt->getRawOriginal('rental_order_unit_id');
        $orderId = DB::table('rental_order_units')->where('id', $unitId)->value('rental_order_id');
        abort_if($orderId === null, 404);
        $url = DB::transaction(function () use ($request, $attempt, $unitId, $orderId): ?string {
            $user = User::query()->whereKey($request->user()->id)->lockForUpdate()->first();
            $order = RentalOrder::query()->whereKey($orderId)->lockForUpdate()->first();
            $unit = RentalOrderUnit::query()->whereKey($unitId)->lockForUpdate()->first();
            $fresh = RentalXenditAttempt::query()->whereKey($attempt->id)->lockForUpdate()->first();
            if (! $user || $user->role !== 'customer' || ! $user->is_active || ! $order || ! $unit || ! $fresh
                || (string) $order->customer_id !== (string) $user->id
                || (string) $unit->rental_order_id !== (string) $order->id
                || (string) $fresh->rental_order_unit_id !== (string) $unit->id) {
                abort(404);
            }
            if ($fresh->environment !== 'test' || $fresh->business_id !== config('xendit.internal_business_id')
                || $fresh->state !== 'open' || $fresh->provider_session_id === null
                || $unit->status !== RentalOrderUnit::STATUS_CONFIRMED || $unit->payment_review_hold
                || in_array($unit->progress, ['handed_over', 'returned'], true)
                || app(RentalPaymentDeadline::class)->isDue($unit)
                || RentalXenditAttempt::query()->where('rental_order_unit_id', $unit->id)->orderBy('id')->lockForUpdate()->get(['id'])->count() !== 1
                || RentalXenditReceipt::query()->where('rental_xendit_attempt_id', $fresh->id)->orderBy('id')->lockForUpdate()->first(['id']) !== null) {
                return null;
            }
            app(XenditReservationProtection::class)->allocation($unit, 'xendit');
            $checkoutUrl = $fresh->checkout_url;

            return XenditSessionClient::validCheckoutUrl($checkoutUrl) ? $checkoutUrl : null;
        }, 1);
        if ($url === null) {
            return redirect()->route('rental.orders.unit', [$orderId, $unitId])
                ->withErrors(['xendit' => 'Sesi tidak lagi dapat dibuka atau sedang diperiksa. Hubungi admin.']);
        }

        // Jangan bocorkan halaman asal/tautan ke cache dan jangan pernah
        // menjadikan kunjungan balik browser sebagai bukti pembayaran.
        return redirect()->away($url, 303, ['Cache-Control' => 'no-store', 'Referrer-Policy' => 'no-referrer']);
    }
}
