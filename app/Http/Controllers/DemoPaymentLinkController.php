<?php

namespace App\Http\Controllers;

use App\Models\RentalOrderUnit;
use App\Models\RentalPaymentSetting;
use App\Services\DemoPaymentLinkConsumer;
use App\Services\DemoPaymentLinkIssuer;
use App\Services\DemoPaymentLinkReader;
use App\Support\DepositPolicy;
use App\Support\UnitPaymentState;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\RedirectResponse;

/** Prototipe tertutup bawaan; tidak mengaktifkan alur demo lama. */
class DemoPaymentLinkController extends Controller
{
    private function requireEnabled(): void
    {
        abort_unless(app()->environment(['local', 'testing']) && config('rental_demo.secure_links', false), 404);
        abort_unless(RentalPaymentSetting::find(1)?->isDemoQris(), 404);
        // Jangan beralih diam-diam ke tautan lama bila migrasi belum ada.
        abort_unless(Schema::hasTable('rental_demo_payment_links'), 503, 'Tautan demo belum siap. Hubungi pengelola.');
    }

    private function privateResponse(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }

    public function issue(Request $request, RentalOrderUnit $unit, DemoPaymentLinkIssuer $issuer): Response
    {
        $this->requireEnabled();
        $data = $request->validate(['amount' => ['required', 'integer', 'min:1', 'max:100000000']]);
        $secret = $issuer->issue($request->user(), (int) $unit->id, (int) $data['amount']);
        // Relative URL mempertahankan origin yang diakses pelanggan, baik
        // loopback maupun tunnel, tanpa mempercayai input URL dari browser.
        $url = route('rental.demo.secure.show', ['token' => $secret], false);
        $response = $request->expectsJson()
            ? response()->json(['url' => $url, 'expires_in' => 600])
            // Redirector Laravel menormalisasi ke URL absolut; respons Symfony
            // mempertahankan Location relatif agar origin tetap milik browser.
            : new RedirectResponse($url, 303);

        return $this->privateResponse($response);
    }

    public function show(string $token, DemoPaymentLinkReader $reader): Response
    {
        $this->requireEnabled();
        $data = $reader->read($token);
        $unit = $data['unit'];
        $state = UnitPaymentState::for($unit);
        $unavailable = match (true) {
            $data['used'] => 'Tautan ini sudah digunakan. Periksa status pembayaran pada detail unit; jangan kirim ulang.',
            $state->payable === null => 'Setujui ongkos terlebih dahulu.',
            ! $state->canSubmit => 'Unit ini tidak dapat menerima konfirmasi saat ini. Periksa status dan tenggat di halaman unit.',
            ! $state->hasOutstanding() => 'Tagihan sudah tertutup oleh pembayaran atau kiriman yang menunggu pemeriksaan.',
            default => null,
        };
        $view = response()->view('rental.demo-payment', [
            'reference' => $unit->order->reference,
            'nominal' => $data['amount'],
            'tagihan' => $state->payable,
            'dp' => $state->payable === null ? null : DepositPolicy::minimum($state->payable),
            'sisa' => $state->outstanding(),
            'countdownVisible' => $unavailable === null && ! $unit->payment_review_hold,
            'normalDeadline' => $unit->plannedPaymentDeadline(),
            'graceDeadline' => $state->graceDeadlineBatas,
            'unitStatus' => $unit->status,
            'unitId' => $unit->id,
            'returnUrl' => route('rental.orders.unit', ['order' => $unit->rental_order_id, 'unit' => $unit->id]).'#payment-'.$unit->id,
            'unavailable' => $unavailable,
            'canConfirm' => $unavailable === null,
            'formAction' => route('rental.demo.secure.confirm', ['token' => $token], false),
        ]);

        return $this->privateResponse($view);
    }

    public function confirm(Request $request, string $token, DemoPaymentLinkReader $reader, DemoPaymentLinkConsumer $consumer): Response
    {
        $this->requireEnabled();
        // Nilai amount dan unit ditolak bila diubah, namun sumber kebenaran
        // tetap baris izin yang dikunci ulang oleh consumer.
        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:1', 'max:100000000'],
            'unit' => ['required', 'integer', 'min:1'],
            'proof' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);
        $snapshot = $reader->read($token);
        abort_unless((int) $data['amount'] === $snapshot['amount'] && (int) $data['unit'] === (int) $snapshot['unit']->id, 404);
        $path = null;
        if ($request->hasFile('proof')) {
            $path = $request->file('proof')->store('rental-payment-proofs', 'local');
            if (! $path) throw ValidationException::withMessages(['proof' => 'Bukti tidak dapat disimpan. Silakan coba lagi.']);
        }
        try {
            $result = $consumer->consume($token, $path);
        } catch (\Throwable $error) {
            if ($path) Storage::disk('local')->delete($path);
            throw $error;
        }
        if ($path && ! $result['created']) Storage::disk('local')->delete($path);
        $response = redirect()->route('rental.demo.secure.show', ['token' => $token], 303)
            ->with('success', $result['created']
                ? 'Pembayaran demo terkirim dan menunggu verifikasi admin. Belum lunas.'
                : 'Konfirmasi dari tautan ini sudah pernah dikirim. Periksa status di detail unit.');

        return $this->privateResponse($response);
    }
}
