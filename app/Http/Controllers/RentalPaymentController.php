<?php

namespace App\Http\Controllers;

use App\Models\FinanceEntry;
use App\Models\RentalOrderUnit;
use App\Models\RentalPayment;
use App\Models\RentalPaymentRefund;
use App\Services\RentalPaymentDeadline;
use App\Services\DemoPaymentPendingGuard;
use App\Services\RentalNotifications;
use App\Services\XenditReservationProtection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class RentalPaymentController extends Controller
{
    public function store(Request $request, RentalOrderUnit $unit)
    {
        abort_unless($unit->order->customer_id === $request->user()->id, 403);
        $submittedAt = now();
        $data = $request->validate(['amount' => ['required', 'integer', 'min:1', 'max:100000000'], 'proof' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120']]);
        $path = $request->file('proof')->store('rental-payment-proofs', 'local');
        if (! $path) throw ValidationException::withMessages(['proof' => 'Bukti tidak dapat disimpan. Silakan coba lagi.']);
        try {
            DB::transaction(function () use ($unit, $data, $path, $submittedAt) {
                $unit = RentalOrderUnit::lockForUpdate()->findOrFail($unit->id);
                $policy = app(RentalPaymentDeadline::class);
                $late = $policy->eligibleForLatePayment($unit);
                if ($unit->status !== 'confirmed' && ! $late) {
                    throw ValidationException::withMessages(['payment' => $unit->status === 'cancelled' && $unit->cancel_code === 'payment_timeout'
                        ? 'Masa toleransi pembayaran telah berakhir; bukti tidak dapat dikirim lagi.'
                        : 'Unit tidak dapat menerima bukti pembayaran saat ini.']);
                }
                if (! $late && $policy->isDue($unit) && ! $unit->payment_review_hold) throw ValidationException::withMessages(['payment' => 'Tenggat pelunasan telah lewat. Tunggu pembaruan status atau hubungi admin.']);
                $total = $unit->payableAmount();
                if ($total === null) throw ValidationException::withMessages(['payment' => 'Setujui penawaran ongkos terlebih dahulu.']);
                $allocation = app(XenditReservationProtection::class)->allocation($unit, 'payment');
                app(DemoPaymentPendingGuard::class)->requireNoPendingDemo($unit);
                $allocated = $allocation['protected'];
                if ($allocated + $data['amount'] > $total) throw ValidationException::withMessages(['amount' => 'Nominal melebihi sisa tagihan, termasuk bukti dan sesi yang memerlukan pemeriksaan.']);

                // DP minimum hanya berlaku untuk pembayaran pertama. Pelunasan
                // sekaligus selalu boleh; cicilan kedua dan seterusnya bebas.
                if ($allocation['manual'] === 0 && ! \App\Support\DepositPolicy::acceptsFirstPayment((int) $data['amount'], (int) $total)) {
                    throw ValidationException::withMessages(['amount' => 'Pembayaran pertama minimal '
                        .\App\Support\DepositPolicy::labelFor((int) $total).' ('
                        .\App\Support\DepositPolicy::PERCENT.'% dari total). Boleh langsung lunas.']);
                }
                $unit->payments()->create(['amount' => $data['amount'], 'proof_path' => $path, 'submitted_at' => $submittedAt]);
                app(RentalNotifications::class)->adminsForUnit($unit, 'Bukti pembayaran baru', 'Bukti pembayaran unit '.$unit->product_name.' menunggu pemeriksaan.');
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($path);
            throw $e;
        }
        return back()->with('success', 'Bukti pembayaran dikirim dan menunggu verifikasi.');
    }

    public function proof(Request $request, RentalPayment $payment)
    {
        $payment->loadMissing('unit.order');
        $user = $request->user();
        abort_unless($user->role === 'admin' || ($user->role === 'customer' && $payment->unit->order->customer_id === $user->id), 403);
        abort_if($payment->isXenditSystemPayment() || $payment->isDemoPhoneNoProof(), 404);
        abort_unless(Storage::disk('local')->exists($payment->proof_path), 404);
        return Storage::disk('local')->response($payment->proof_path, null, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function verify(Request $request, RentalPayment $payment)
    {
        $this->verifyOne($request, $payment);

        return back()->with('success', 'Pembayaran diverifikasi dan dicatat dalam buku kas.');
    }

    /**
     * Verifikasi berkelompok: satu kiriman untuk beberapa bukti bayar.
     *
     * Aturan yang tidak boleh dilanggar: **tidak semua-atau-tidak-sama-sekali**.
     * Setiap bukti diverifikasi di transaksinya sendiri lewat `verifyOne()`,
     * jadi satu baris yang keburu diverifikasi admin lain (atau nominalnya
     * melebihi sisa tagihan) tidak membatalkan baris lain. Yang dilewati
     * disebutkan namanya beserta alasannya — admin tidak perlu menebak mengapa
     * jumlah "berhasil" lebih kecil daripada jumlah yang dicentang.
     */
    public function verifyMany(Request $request)
    {
        $data = $request->validate([
            'payments' => ['required', 'array', 'min:1', 'max:50'],
            'payments.*' => ['integer', 'min:1'],
        ], [
            'payments.required' => 'Centang sedikitnya satu bukti pembayaran yang sudah benar-benar diterima.',
            'payments.min' => 'Centang sedikitnya satu bukti pembayaran yang sudah benar-benar diterima.',
            'payments.max' => 'Terlalu banyak sekaligus. Verifikasi paling banyak 50 bukti per kiriman.',
        ], [
            'payments' => 'bukti pembayaran',
            'payments.*' => 'bukti pembayaran',
        ]);

        $diminta = collect($data['payments'])->map(fn ($id) => (int) $id)->unique()->values();

        // `unit.order` dimuat sekaligus: nama baris yang dilewati menyebut nomor
        // pesanan, dan 50 pesan galat tidak boleh berarti 50 kueri tambahan.
        $bukti = RentalPayment::with('unit.order')->whereIn('id', $diminta->all())->get()->keyBy('id');
        $berhasil = 0;
        $dilewati = [];

        foreach ($diminta as $id) {
            $payment = $bukti->get($id);

            if ($payment === null) {
                $dilewati[] = 'Bukti #'.$id.' (tidak ditemukan)';

                continue;
            }

            $nama = trim(($payment->unit?->product_name ?? 'Unit').' · '.($payment->unit?->order?->reference ?? ''));
            $nama = trim($nama, " ·\t");

            try {
                $this->verifyOne($request, $payment);
                $berhasil += 1;
            } catch (ValidationException $galat) {
                $alasan = collect($galat->errors())->flatten()->first() ?: 'tidak dapat diverifikasi';
                $dilewati[] = $nama.' ('.$alasan.')';
            }
        }

        // Rincian hasil juga dikirim terstruktur, bukan hanya sebagai kalimat
        // di toast: toast hilang sendiri, sedangkan admin yang memverifikasi
        // tujuh bukti perlu membaca dua yang dilewati setelahnya.
        $rincian = ['berhasil' => $berhasil, 'dilewati' => $dilewati];

        if ($berhasil === 0) {
            return back()->with('bulk_verifikasi', $rincian)->with('error', $dilewati === []
                ? 'Tidak ada bukti pembayaran yang bisa diverifikasi. Muat ulang halaman dan coba lagi.'
                : 'Tidak ada bukti pembayaran yang diverifikasi. Dilewati: '.implode('; ', $dilewati).'.');
        }

        $pesan = $berhasil.' bukti pembayaran diverifikasi dan dicatat dalam buku kas.';

        if ($dilewati !== []) {
            $pesan .= ' Dilewati: '.implode('; ', $dilewati).'.';
        }

        return back()->with('bulk_verifikasi', $rincian)->with('success', $pesan);
    }

    /**
     * Satu bukti bayar → satu transaksi.
     *
     * Dipakai `verify()` (tombol tunggal) dan `verifyMany()` (verifikasi
     * berkelompok), sehingga aturan kunci baris, batas tagihan, pencatatan kas,
     * pelepasan peninjauan manual, dan notifikasi pelanggan tidak mungkin
     * berbeda antara kedua pintu itu.
     */
    private function verifyOne(Request $request, RentalPayment $payment): void
    {
        DB::transaction(function () use ($request, $payment) {
            $unit = RentalOrderUnit::lockForUpdate()->findOrFail($payment->rental_order_unit_id);
            $payment = RentalPayment::lockForUpdate()->findOrFail($payment->id);
            if ($payment->status !== 'pending' || ! in_array($unit->status, ['confirmed', 'cancelled'], true)) throw ValidationException::withMessages(['payment' => 'Pembayaran tidak lagi dapat diverifikasi.']);
            // Bukti tetap tersimpan jika histori sesi bertentangan; jangan
            // otomatis menganggap konflik itu uang yang telah dialokasikan.
            app(XenditReservationProtection::class)->allocation($unit, 'payment');
            $verified = $unit->verifiedNet();
            if ($unit->payableAmount() === null || $verified + $payment->amount > $unit->payableAmount()) throw ValidationException::withMessages(['payment' => 'Nominal melebihi sisa tagihan.']);
            $time = now('Asia/Jakarta');
            $entry = FinanceEntry::create(['entry_date' => $time->toDateString(), 'period_key' => $time->format('Y-m'), 'entry_type' => 'income', 'category' => 'income', 'amount' => $payment->amount, 'source_type' => 'rental_payment', 'source_id' => $payment->id, 'notes' => 'Pembayaran unit sewa #'.$unit->id, 'created_by' => $request->user()->id]);
            $payment->update(['status' => 'verified', 'verified_at' => now(), 'verified_by' => $request->user()->id, 'finance_entry_id' => $entry->id]);
            // Peninjauan manual selesai dengan sendirinya begitu tagihan tertutup
            // pembayaran terverifikasi, supaya hold tidak menahan antrean admin
            // dan tidak menghalangi serah terima.
            if ($unit->payment_review_hold && $unit->payableAmount() !== null && $unit->verifiedNet() >= $unit->payableAmount()) {
                $unit->update(['payment_review_hold' => false, 'payment_review_resolved' => true]);
            }
            app(RentalNotifications::class)->customerForUnit($unit, 'Pembayaran diverifikasi', 'Pembayaran unit '.$unit->product_name.' telah diverifikasi.');
        }, 3);

        // Antrean admin berubah karena verifikasi ini; memo angka antrean yang
        // mungkin sudah terhitung di permintaan yang sama dibuang.
        \App\Support\AdminQueues::forget();
    }

    public function correct(Request $request, RentalPayment $payment)
    {
        $data = $request->validate(['expected_amount' => ['required', 'integer', 'min:1'], 'amount' => ['required', 'integer', 'min:1', 'max:100000000'], 'reason' => ['required', 'string', 'max:500']]);
        DB::transaction(function () use ($request, $payment, $data) {
            $unit = RentalOrderUnit::lockForUpdate()->findOrFail($payment->rental_order_unit_id);
            $payment = RentalPayment::lockForUpdate()->findOrFail($payment->id);
            if ($payment->isXenditSystemPayment()) {
                throw ValidationException::withMessages(['payment' => 'Pembayaran Xendit tidak dapat dikoreksi sebagai bukti manual; lakukan rekonsiliasi.']);
            }
            if ($payment->status !== 'verified' || ! $payment->finance_entry_id || (int) $payment->amount !== (int) $data['expected_amount']) {
                throw ValidationException::withMessages(['payment' => 'Pembayaran berubah atau tidak dapat dikoreksi. Muat ulang halaman.']);
            }
            $entry = FinanceEntry::lockForUpdate()->findOrFail($payment->finance_entry_id);
            if ($entry->source_type !== 'rental_payment' || (int) $entry->source_id !== $payment->id || $entry->entry_type !== 'income' || (int) $entry->amount !== (int) $payment->amount) {
                throw ValidationException::withMessages(['payment' => 'Catatan kas tidak cocok dengan pembayaran ini. Periksa buku kas sebelum mencoba lagi.']);
            }
            $new = (int) $data['amount'];
            $total = $unit->payableAmount();
            $allocation = app(XenditReservationProtection::class)->allocation($unit, 'payment');
            if ($new < $payment->refunds()->sum('amount')) throw ValidationException::withMessages(['payment' => 'Nominal tidak boleh kurang dari jumlah yang telah dikembalikan.']);
            if ($total === null || $allocation['protected'] - $payment->amount + $new > $total) throw ValidationException::withMessages(['payment' => 'Koreksi melebihi tagihan dengan memperhitungkan bukti dan sesi yang memerlukan pemeriksaan.']);
            if ($new === (int) $payment->amount) throw ValidationException::withMessages(['payment' => 'Nominal koreksi sama dengan nominal sebelumnya.']);
            $payment->corrections()->create(['old_amount' => $payment->amount, 'new_amount' => $new, 'reason' => $data['reason'], 'recorded_by' => $request->user()->id]);
            $payment->update(['amount' => $new]);
            $entry->update(['amount' => $new]);
            app(RentalNotifications::class)->customerForUnit($unit, 'Nominal pembayaran dikoreksi', 'Admin mengoreksi nominal pembayaran unit '.$unit->product_name.'. Periksa detail dan alasan koreksi.');
        }, 3);
        return back()->with('success', 'Nominal pembayaran dan catatan kas terkait diperbaiki.');
    }

    public function refund(Request $request, RentalPayment $payment)
    {
        $data = $request->validate(['amount' => ['required', 'integer', 'min:1', 'max:100000000'], 'reason' => ['required', 'string', 'max:500'], 'request_key' => ['required', 'uuid'], 'confirmed' => ['accepted']]);
        DB::transaction(function () use ($request, $payment, $data) {
            $unit = RentalOrderUnit::lockForUpdate()->findOrFail($payment->rental_order_unit_id);
            $payment = RentalPayment::lockForUpdate()->findOrFail($payment->id);
            $existing = RentalPaymentRefund::where('request_key', $data['request_key'])->first();
            if ($existing) {
                if ($existing->rental_payment_id !== $payment->id || (int) $existing->amount !== (int) $data['amount'] || $existing->reason !== $data['reason']) throw ValidationException::withMessages(['refund' => 'Catatan pengembalian ini sudah dipakai dengan nominal atau alasan berbeda. Muat ulang halaman lalu coba lagi.']);
                return;
            }
            if ($payment->status !== 'verified') throw ValidationException::withMessages(['refund' => 'Hanya pembayaran terverifikasi yang dapat dikembalikan.']);
            $remaining = $payment->amount - $payment->refunds()->sum('amount');
            if ($data['amount'] > $remaining) throw ValidationException::withMessages(['refund' => 'Nominal pengembalian melebihi pembayaran yang belum dikembalikan.']);
            $time = now('Asia/Jakarta');
            $refund = $payment->refunds()->create(['amount' => $data['amount'], 'reason' => $data['reason'], 'request_key' => $data['request_key'], 'refunded_at' => $time, 'recorded_by' => $request->user()->id]);
            $entry = FinanceEntry::create(['entry_date' => $time->toDateString(), 'period_key' => $time->format('Y-m'), 'entry_type' => 'expense', 'category' => 'pengembalian', 'amount' => $refund->amount, 'source_type' => 'rental_refund', 'source_id' => $refund->id, 'notes' => 'Pengembalian pembayaran #'.$payment->id.': '.$refund->reason, 'created_by' => $request->user()->id]);
            $refund->update(['finance_entry_id' => $entry->id]);
            app(RentalNotifications::class)->customerForUnit($unit, 'Pengembalian dana dicatat', 'Admin mencatat pengembalian dana unit '.$unit->product_name.'. Periksa rincian pada pesanan.');
        }, 3);
        return back()->with('success', 'Pengembalian dicatat dalam buku kas.');
    }

    public function resolveReview(Request $request, RentalOrderUnit $unit)
    {
        $request->validate(['confirmed' => ['accepted']]);
        DB::transaction(function () use ($unit) {
            $unit = RentalOrderUnit::lockForUpdate()->findOrFail($unit->id);
            app(XenditReservationProtection::class)->requireNoAttempts($unit, 'payment');
            if ($unit->status !== 'confirmed' || ! $unit->payment_review_hold || $unit->payableAmount() === null) throw ValidationException::withMessages(['payment' => 'Peninjauan belum dapat diselesaikan atau ongkos belum disetujui.']);
            $unit->update(['payment_review_hold' => false, 'payment_review_resolved' => true]);
        }, 3);
        return back()->with('success', 'Peninjauan dilepas. Penjadwal akan memeriksa kembali bukti dan tenggat.');
    }

    public function reject(Request $request, RentalPayment $payment)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        DB::transaction(function () use ($request, $payment, $data) {
            $unit = RentalOrderUnit::lockForUpdate()->findOrFail($payment->rental_order_unit_id);
            $payment = RentalPayment::lockForUpdate()->findOrFail($payment->id);
            if ($payment->status !== 'pending') throw ValidationException::withMessages(['payment' => 'Bukti tidak lagi menunggu verifikasi.']);
            $policy = app(RentalPaymentDeadline::class);
            if ($unit->status === 'confirmed' && $policy->isDue($unit) && $unit->payableAmount() !== null && $policy->timelyCoverage($unit) >= $unit->payableAmount()) {
                $unit->update(['payment_review_hold' => true, 'payment_review_resolved' => false]);
            }
            $payment->update(['status' => 'rejected', 'verified_at' => now(), 'verified_by' => $request->user()->id, 'admin_note' => $data['reason']]);
            app(RentalNotifications::class)->customerForUnit($unit, 'Bukti perlu diperbaiki', 'Periksa alasan penolakan bukti pembayaran unit '.$unit->product_name.'.');
        });
        return back()->with('success', 'Bukti pembayaran ditolak dengan alasan.');
    }
}
