<?php

namespace App\Services;

use App\Models\FinanceEntry;
use App\Models\RentalOrderUnit;
use App\Models\RentalPayment;
use App\Models\RentalPaymentRefund;
use App\Models\RentalXenditAttempt;
use App\Models\RentalXenditBooking;
use App\Models\RentalXenditReceipt;
use App\Support\DraftDatabaseInteger;
use App\Support\ManualAllocationDraft;
use App\Support\XenditAttemptTable;
use App\Support\XenditReservationExposure;
use App\Support\XenditTableMissing;
use DomainException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Perlindungan konservatif untuk histori upaya yang sudah ada. Bukan client,
 * bukan pemroses uang, dan BUKAN izin mengaktifkan sesi Xendit.
 *
 * Semua state menahan nominal kecuali upaya yang telah dibukukan dengan
 * hubungan receipt, pembayaran dan kas yang diperiksa; operasi lain masih
 * ditahan oleh requireNoAttempts. Caller wajib mengikuti urutan lock unit. Kueri
 * locking di sini membaca data terkini, tetapi hanya melindungi bila SEMUA
 * penulis mematuhi protokol yang sama. Verifikasi MariaDB tetap diperlukan.
 *
 * Kompatibilitas sementara: bila migrasi upaya belum ada, tidak ada upaya yang
 * dapat disimpan melalui aplikasi saat ini dan perilaku manual lama dipakai.
 * JANGAN aktifkan provider berdasarkan fallback ini: absennya tabel tidak
 * membuktikan tidak ada sesi eksternal yang bisa dibayar.
 */
final class XenditReservationProtection
{
    /**
     * @return array{manual: int, protected: int, has_attempts: bool}
     */
    public function allocation(RentalOrderUnit $unit, string $errorField): array
    {
        try {
            return $this->allocationOrFail($unit);
        } catch (DomainException) {
            throw ValidationException::withMessages([$errorField => 'Pembayaran atau riwayat sesi memerlukan pemeriksaan admin sebelum perubahan dapat dilanjutkan.']);
        }
    }

    /** Tahan perubahan yang belum memiliki prosedur aman saat ada histori sesi. */
    public function requireNoAttempts(RentalOrderUnit $unit, string $errorField): void
    {
        if ($this->hasAttempts($unit)) {
            throw ValidationException::withMessages([$errorField => 'Perubahan ditahan karena ada riwayat sesi pembayaran yang memerlukan pemeriksaan admin.']);
        }
    }

    /** Jangan jadikan label state lokal sebagai bukti pelepasan. */
    public function hasAttempts(RentalOrderUnit $unit): bool
    {
        $fresh = $this->lockUnit($unit);
        $attempts = $this->lockedAttempts($fresh, true);

        return $attempts !== null && $attempts->isNotEmpty();
    }

    private function allocationOrFail(RentalOrderUnit $unit): array
    {
        $fresh = $this->lockUnit($unit);
        $attempts = $this->lockedAttempts($fresh);
        if ($attempts === null || $attempts->isEmpty()) {
            $manual = $fresh->allocatedNet();

            return ['manual' => $manual, 'protected' => $manual, 'has_attempts' => false];
        }

        $payments = $fresh->payments()->reorder()->orderBy('id')->lockForUpdate()
            ->get(['id', 'amount', 'status', 'finance_entry_id'])
            ->map(static fn (RentalPayment $payment): array => [
                'id' => DraftDatabaseInteger::positive($payment->getRawOriginal('id')),
                'amount' => DraftDatabaseInteger::positive($payment->getRawOriginal('amount')),
                'status' => $payment->getRawOriginal('status'),
                'finance_entry_id' => $payment->getRawOriginal('finance_entry_id'),
            ])->all();
        $refunds = $fresh->refunds()->reorder()->orderBy('rental_payment_refunds.id')->lockForUpdate()
            ->get(['rental_payment_refunds.id', 'rental_payment_refunds.rental_payment_id', 'rental_payment_refunds.amount'])
            ->map(static fn (RentalPaymentRefund $refund): array => [
                'id' => DraftDatabaseInteger::positive($refund->getRawOriginal('id')),
                'payment_id' => DraftDatabaseInteger::positive($refund->getRawOriginal('rental_payment_id')),
                'amount' => DraftDatabaseInteger::positive($refund->getRawOriginal('amount')),
            ])->all();
        $manual = ManualAllocationDraft::net($payments, $refunds);
        // Sebuah upaya hanya berhenti dihitung ganda bila hubungan pembukuan,
        // receipt, pembayaran dan kas masih cocok. Jika tabel belum dimigrasi,
        // tidak ada bukti pelepasan: seluruh upaya tetap ditahan.
        $booked = $this->bookedAttemptIds($attempts, $payments);
        $held = $attempts->reject(static fn (RentalXenditAttempt $attempt): bool => isset($booked[(string) $attempt->getKey()]))
            ->map(static fn (RentalXenditAttempt $attempt): array => [
            'id' => DraftDatabaseInteger::positive($attempt->getRawOriginal('id')),
            'amount' => DraftDatabaseInteger::positive($attempt->getRawOriginal('amount')),
            'state' => $attempt->getRawOriginal('state'),
            'environment' => $attempt->getRawOriginal('environment'),
            'currency' => $attempt->getRawOriginal('currency'),
        ])->all();
        $protected = XenditReservationExposure::protectedTotal($fresh->payableAmount(), $manual, $held);

        return ['manual' => $manual, 'protected' => $protected, 'has_attempts' => true];
    }

    /** @param Collection<int, RentalXenditAttempt> $attempts @param array<int, array<string, mixed>> $payments @return array<string, true> */
    private function bookedAttemptIds(Collection $attempts, array $payments): array
    {
        try {
            $bookings = RentalXenditBooking::query()->whereIn('rental_xendit_attempt_id', $attempts->modelKeys())
                ->orderBy('id')->lockForUpdate()->get();
        } catch (QueryException $error) {
            if (XenditTableMissing::matches($error, DB::connection()->getDriverName(), 'rental_xendit_bookings')) {
                return [];
            }
            throw $error;
        }
        $byAttempt = $attempts->keyBy('id');
        $byPayment = collect($payments)->keyBy('id');
        $validated = [];
        foreach ($bookings as $booking) {
            $id = (string) $booking->rental_xendit_attempt_id;
            $attempt = $byAttempt->get($id);
            $payment = $byPayment->get($booking->rental_payment_id);
            $receipt = RentalXenditReceipt::query()->whereKey($booking->rental_xendit_receipt_id)->lockForUpdate()->first();
            if (! $attempt || ! is_array($payment) || ! $receipt || isset($validated[$id])
                || $attempt->getRawOriginal('state') !== 'open' || $attempt->getRawOriginal('environment') !== 'test'
                || $attempt->getRawOriginal('currency') !== 'IDR' || $attempt->getRawOriginal('provider_session_id') === null
                || $receipt->environment !== 'test' || $receipt->state !== 'review' || $receipt->currency !== 'IDR'
                || $receipt->business_id !== $attempt->getRawOriginal('business_id')
                || (string) $receipt->rental_xendit_attempt_id !== $id || $payment['status'] !== 'verified'
                || $payment['amount'] !== DraftDatabaseInteger::positive($attempt->getRawOriginal('amount'))
                || $payment['amount'] !== DraftDatabaseInteger::positive($receipt->getRawOriginal('amount'))
                || $payment['finance_entry_id'] === null) {
                throw new DomainException('Hubungan pembukuan Xendit memerlukan pemeriksaan.');
            }
            $entry = FinanceEntry::query()->whereKey($payment['finance_entry_id'])->lockForUpdate()->first();
            if (! $entry || $entry->entry_type !== 'income' || $entry->source_type !== 'rental_payment'
                || (string) $entry->source_id !== (string) $payment['id']
                || DraftDatabaseInteger::positive($entry->getRawOriginal('amount')) !== $payment['amount']) {
                throw new DomainException('Kas pembukuan Xendit memerlukan pemeriksaan.');
            }
            $validated[$id] = true;
        }

        return $validated;
    }

    /** @return Collection<int, RentalXenditAttempt>|null null hanya bila tabel belum ada. */
    private function lockedAttempts(RentalOrderUnit $unit, bool $onlyOne = false): ?Collection
    {
        try {
            $query = RentalXenditAttempt::query()->where('rental_order_unit_id', $unit->id)
                ->orderBy('id')->lockForUpdate();
            if ($onlyOne) {
                $query->limit(1);
            }

            return $query->get(['id', 'amount', 'state', 'environment', 'currency', 'business_id', 'provider_session_id']);
        } catch (QueryException $error) {
            if (XenditAttemptTable::isMissing($error, DB::connection()->getDriverName())) {
                return null;
            }

            throw $error;
        }
    }

    private function lockUnit(RentalOrderUnit $unit): RentalOrderUnit
    {
        if ($unit->getConnectionName() !== null && $unit->getConnectionName() !== DB::connection()->getName()) {
            throw new LogicException('Koneksi unit berbeda dari transaksi reservasi.');
        }
        if (DB::transactionLevel() < 1 || ! DB::connection()->getPdo()->inTransaction()) {
            throw new LogicException('Pemeriksaan reservasi harus berada dalam transaksi.');
        }

        return RentalOrderUnit::query()->whereKey($unit->getKey())->lockForUpdate()->firstOrFail();
    }
}
