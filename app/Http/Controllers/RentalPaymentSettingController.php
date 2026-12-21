<?php

namespace App\Http\Controllers;

use App\Models\RentalOrder;
use App\Models\RentalOrderUnit;
use App\Models\RentalPayment;
use App\Models\RentalPaymentSetting;
use App\Services\RentalNotifications;
use App\Services\RentalPaymentDeadline;
use App\Services\XenditReservationProtection;
use App\Support\Audit;
use App\Support\DepositPolicy;
use App\Support\UnitPaymentState;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RentalPaymentSettingController extends Controller
{
    public function edit()
    {
        return view('rental.payment-settings', ['settings' => RentalPaymentSetting::find(1)]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'instructions' => ['nullable', 'string', 'max:3000'],
            'whatsapp_number' => ['nullable', 'string', 'regex:/^62[0-9]{8,13}$/'],
            'qris' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'remove_qris' => ['nullable', 'boolean'],
        ], ['whatsapp_number.regex' => 'Nomor WhatsApp harus diawali 62 dan hanya berisi angka (10–15 digit).']);
        if ($request->hasFile('qris') && $request->boolean('remove_qris')) {
            throw ValidationException::withMessages(['qris' => 'Pilih unggah QRIS baru atau hapus QRIS, bukan keduanya.']);
        }
        $path = null;
        if ($request->hasFile('qris')) {
            $path = $request->file('qris')->store('rental-qris', 'local');
            if (! $path) throw ValidationException::withMessages(['qris' => 'Gambar QRIS tidak dapat disimpan. Silakan coba lagi.']);
        }
        try {
            $oldPath = DB::transaction(function () use ($data, $path, $request) {
                $setting = RentalPaymentSetting::firstOrCreate(['id' => 1]);
                $setting = RentalPaymentSetting::lockForUpdate()->findOrFail($setting->id);
                $before = $setting->only('instructions', 'whatsapp_number', 'qris_path');
                $oldPath = $setting->qris_path;
                $newPath = $path ?: ($request->boolean('remove_qris') ? null : $oldPath);
                $setting->update(['instructions' => $data['instructions'] ?? null, 'whatsapp_number' => $data['whatsapp_number'] ?? null, 'qris_path' => $newPath]);
                Audit::log('rental.payment_settings.update', $setting, before: $before, after: $setting->only('instructions', 'whatsapp_number', 'qris_path'));
                return $oldPath !== $newPath ? $oldPath : null;
            }, 3);
        } catch (\Throwable $e) {
            if ($path) Storage::disk('local')->delete($path);
            throw $e;
        }
        if ($oldPath) Storage::disk('local')->delete($oldPath);
        return back()->with('success', 'Petunjuk pembayaran diperbarui.');
    }
    /**
     * Pasang QR demo lokal sebagai QRIS aktif, khusus local/testing.
     *
     * QR-nya hanya berisi teks petunjuk demo ("bukan pembayaran sungguhan"),
     * jadi tidak ada uang sungguhan yang bergerak atau terverifikasi otomatis.
     * Lembar unit menggambar QR dinamis ke halaman konfirmasi HP; pelanggan
     * dapat mengirim dari sana atau memakai bukti manual pada langkah 2.
     * Kedua jalur tetap menunggu pemeriksaan admin.
     * Di luar local/testing rute ini menjawab 404.
     */
    public function demoQris(Request $request)
    {
        abort_unless(app()->environment(['local', 'testing']), 404);

        $sumber = public_path('images/'.RentalPaymentSetting::DEMO_QRIS_BASENAME);
        abort_unless(is_file($sumber), 404);

        // Setiap pemasangan mempunyai berkas sendiri. Jika dua admin memasang
        // atau mengganti QR bersamaan, rollback/pembersihan satu permintaan
        // tidak boleh menghapus berkas yang dipakai permintaan lain.
        $path = 'rental-qris/'.Str::uuid().'/'.RentalPaymentSetting::DEMO_QRIS_BASENAME;

        $isi = file_get_contents($sumber);
        if ($isi === false || ! Storage::disk('local')->put($path, $isi)) {
            throw ValidationException::withMessages(['qris' => 'QR demo lokal tidak dapat disimpan. Silakan coba lagi.']);
        }

        try {
            $oldPath = DB::transaction(function () use ($path) {
                $setting = RentalPaymentSetting::firstOrCreate(['id' => 1]);
                $setting = RentalPaymentSetting::lockForUpdate()->findOrFail($setting->id);
                $before = $setting->only('instructions', 'whatsapp_number', 'qris_path');
                $oldPath = $setting->qris_path;
                $setting->update(['qris_path' => $path]);
                Audit::log('rental.payment_settings.demo_qris', $setting, before: $before, after: $setting->only('instructions', 'whatsapp_number', 'qris_path'));

                return $oldPath;
            }, 3);
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($path);
            throw $e;
        }

        if ($oldPath && $oldPath !== $path) {
            Storage::disk('local')->delete($oldPath);
        }

        return back()->with('success', 'QRIS demo lokal dipasang. Ini hanya untuk uji lokal, bukan pembayaran sungguhan.');
    }
    /**
     * Lembar pembayaran demo dari hasil pindaian QR, khusus local/testing.
     *
     * QR demo berisi tautan ke sini (bukan teks biasa) supaya kamera HP
     * membuka lembar pembayaran yang tampilannya penuh: merchant demo,
     * referensi pesanan, nominal pada QR, DP minimum, dan pelunasan sisa.
     * Di HP pelanggan dapat mengirim konfirmasi demo untuk nominal yang
     * terkunci dari QR — bukti boleh dikosongkan — dan kiriman itu tercatat
     * sebagai pembayaran pending yang baru lunas sesudah admin
     * memverifikasinya. Nominal dari tautan tidak dipercaya begitu saja:
     * pengiriman konfirmasi memeriksa ulang tagihan unit yang sebenarnya.
     */
    public function demoPayment(Request $request, string $reference)
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        abort_if(config('rental_demo.secure_links', false), 404);

        $reference = trim($reference);
        abort_if(mb_strlen($reference) > 64, 404);
        $nominal = filter_var($request->query('nominal'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 100000000],
        ]);
        $nominal = $nominal === false ? null : $nominal;
        // Parameter unit yang rusak tidak boleh dianggap QR lama tanpa unit.
        $unitId = $request->query->has('unit')
            ? (int) filter_var($request->query('unit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : null;
        $unit = $this->demoDisplayUnit($reference, $unitId);
        $state = $unit ? UnitPaymentState::for($unit) : null;
        $tagihan = $state?->payable;

        // tagihan/dp/sisa di QR lama boleh kedaluwarsa atau diedit. Halaman
        // maupun pencatatan selalu menghitung angka itu dari database.
        $unavailable = match (true) {
            $unit === null => 'Unit pada tautan ini tidak ditemukan atau pesanan memiliki beberapa unit. Buka daftar pesanan dan pilih unit yang benar, lalu buka konfirmasi lagi.',
            $nominal === null => 'Nominal pada tautan tidak valid. Pilih nominal di halaman unit lalu buka konfirmasi lagi.',
            $tagihan === null => 'Setujui penawaran ongkos di halaman unit terlebih dahulu, lalu buka konfirmasi lagi.',
            ! $state->canSubmit => 'Unit ini tidak dapat menerima konfirmasi saat ini. Periksa status dan tenggat di halaman unit atau hubungi admin.',
            ! $state->hasOutstanding() => 'Tagihan sudah tertutup oleh pembayaran atau kiriman yang menunggu pemeriksaan. Jangan kirim ulang; periksa status di halaman unit.',
            default => null,
        };

        return response()->view('rental.demo-payment', [
            'reference' => $reference,
            'nominal' => $nominal,
            'tagihan' => $tagihan,
            'dp' => $tagihan === null ? null : DepositPolicy::minimum($tagihan),
            'sisa' => $state?->outstanding(),
            // Ini hanya batas informasi untuk UI; penerimaan tetap diperiksa
            // ulang oleh server, termasuk status, hold dan masa toleransi.
            'countdownVisible' => $unavailable === null && ! $unit->payment_review_hold,
            'normalDeadline' => $unit?->plannedPaymentDeadline(),
            'graceDeadline' => $state?->graceDeadlineBatas,
            'unitStatus' => $unit?->status,
            'unitId' => $unit?->id,
            // Jangan mempercayai Referer atau parameter return dari URL. Unit
            // sudah dicocokkan dengan referensi; halaman tujuan tetap memeriksa
            // login dan kepemilikan seperti biasa.
            'returnUrl' => $unit
                ? route('rental.orders.unit', ['order' => $unit->rental_order_id, 'unit' => $unit->id]).'#payment-'.$unit->id
                : route('rental.orders.index'),
            'unavailable' => $unavailable,
            'canConfirm' => $unavailable === null,
        ])->header('Cache-Control', 'private, no-store');
    }

    /**
     * Catat konfirmasi demo dari HP sebagai pembayaran pending, khusus
     * local/testing dan tanpa login. Ini pintu demo saja: di luar
     * local/testing rute ini menjawab 404 dan tidak ada uang sungguhan yang
     * bergerak. Nominal mengikuti QR (tanpa pilihan ulang di HP), bukti
     * boleh dikosongkan, dan hasilnya tetap menunggu verifikasi admin —
     * tidak pernah lunas otomatis dari pindaian.
     */
    public function demoPaymentConfirm(Request $request, string $reference)
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        abort_if(config('rental_demo.secure_links', false), 404);

        $reference = trim($reference);
        abort_if(mb_strlen($reference) > 64, 404);
        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:1', 'max:100000000'],
            'unit' => ['nullable', 'integer', 'min:1'],
            'proof' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $submittedAt = now();
        $storedPath = null;
        if ($request->hasFile('proof')) {
            $storedPath = $request->file('proof')->store('rental-payment-proofs', 'local');
            if (! $storedPath) throw ValidationException::withMessages(['proof' => 'Bukti tidak dapat disimpan. Silakan coba lagi.']);
        }

        try {
            $unit = DB::transaction(function () use ($data, $reference, $storedPath, $submittedAt) {
                $unit = $this->demoConfirmableUnit($reference, isset($data['unit']) ? (int) $data['unit'] : null);
                $policy = app(RentalPaymentDeadline::class);
                $late = $policy->eligibleForLatePayment($unit);
                if ($unit->status !== 'confirmed' && ! $late) {
                    throw ValidationException::withMessages(['payment' => $unit->status === 'cancelled' && $unit->cancel_code === 'payment_timeout'
                        ? 'Masa toleransi pembayaran telah berakhir; konfirmasi demo tidak dapat dikirim lagi.'
                        : 'Unit ini tidak dapat menerima konfirmasi pembayaran demo saat ini.']);
                }
                if (! $late && $policy->isDue($unit) && ! $unit->payment_review_hold) throw ValidationException::withMessages(['payment' => 'Tenggat pelunasan telah lewat. Tunggu pembaruan status atau hubungi admin.']);
                $total = $unit->payableAmount();
                if ($total === null) throw ValidationException::withMessages(['payment' => 'Setujui penawaran ongkos terlebih dahulu.']);
                $allocation = app(XenditReservationProtection::class)->allocation($unit, 'payment');
                if ($allocation['protected'] + (int) $data['amount'] > $total) throw ValidationException::withMessages(['amount' => 'Nominal melebihi sisa tagihan, termasuk bukti dan sesi yang memerlukan pemeriksaan.']);
                if ($allocation['manual'] === 0 && ! DepositPolicy::acceptsFirstPayment((int) $data['amount'], (int) $total)) {
                    throw ValidationException::withMessages(['amount' => 'Pembayaran pertama minimal '
                        .DepositPolicy::labelFor((int) $total).' ('.DepositPolicy::PERCENT.'% dari total). Boleh langsung lunas.']);
                }

                $proofPath = $storedPath ?? RentalPayment::DEMO_PHONE_NO_PROOF_PREFIX.$unit->id.'-'.Str::uuid();
                $unit->payments()->create([
                    'amount' => (int) $data['amount'],
                    'proof_path' => $proofPath,
                    'status' => 'pending',
                    'submitted_at' => $submittedAt,
                ]);
                app(RentalNotifications::class)->adminsForUnit(
                    $unit,
                    'Konfirmasi demo dari HP',
                    'Konfirmasi pembayaran demo unit '.$unit->product_name
                        .($storedPath ? ' dengan bukti' : ' tanpa berkas').' menunggu pemeriksaan.'
                );

                return $unit;
            }, 3);
        } catch (\Throwable $e) {
            if ($storedPath) Storage::disk('local')->delete($storedPath);
            throw $e;
        }

        // GET setelah redirect menghitung ulang angka terkini; jangan membawa
        // snapshot tagihan lama sebagai sumber kebenaran halaman sukses.
        return redirect()->route('rental.payment.demo', [
            'reference' => $reference,
            'nominal' => (int) $data['amount'],
            'unit' => $unit->id,
        ])->with('success', 'Pembayaran demo terkirim dan menunggu verifikasi admin. Belum lunas.');
    }

    /**
     * QR lama tanpa unit hanya aman untuk pesanan dengan tepat satu unit.
     * Jangan memilih berdasarkan status: sesudah unit pertama dibayar, QR
     * lama yang sama bisa salah dialihkan ke unit kedua yang masih tertagih.
     */
    private function demoDisplayUnit(string $reference, ?int $unitId): ?RentalOrderUnit
    {
        $order = RentalOrder::where('reference', $reference)->first();
        if (! $order) return null;
        $query = $order->units()->with('payments.refunds');
        if ($unitId !== null) return $query->whereKey($unitId)->first();
        $units = $query->orderBy('id')->limit(2)->get();

        return $units->count() === 1 ? $units->first() : null;
    }

    /** Unit untuk pencatatan, dikunci dalam transaksi yang sama dengan pemeriksaan nominal. */
    private function demoConfirmableUnit(string $reference, ?int $unitId): RentalOrderUnit
    {
        $order = RentalOrder::where('reference', $reference)->first();
        if (! $order) {
            throw ValidationException::withMessages(['payment' => 'Pesanan demo tidak ditemukan untuk referensi ini. Gunakan formulir Kirim bukti di halaman unit.']);
        }

        $query = $order->units()->lockForUpdate();
        if ($unitId !== null) {
            $unit = $query->whereKey($unitId)->first();
            if (! $unit) {
                throw ValidationException::withMessages(['payment' => 'Unit demo tidak ditemukan untuk referensi ini. Gunakan formulir Kirim bukti di halaman unit.']);
            }

            return $unit;
        }

        $units = $query->orderBy('id')->limit(2)->get();
        if ($units->count() === 1) return $units->first();

        throw ValidationException::withMessages(['payment' => 'Tautan belum menunjuk satu unit dengan pasti. Buka daftar pesanan, pilih unit yang benar, lalu buka konfirmasi lagi.']);
    }

    public function qris(Request $request)
    {
        abort_unless(in_array($request->user()->role, ['admin', 'customer'], true), 403);
        $path = RentalPaymentSetting::find(1)?->qris_path;
        abort_unless($path && Storage::disk('local')->exists($path), 404);
        return Storage::disk('local')->response($path, null, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
