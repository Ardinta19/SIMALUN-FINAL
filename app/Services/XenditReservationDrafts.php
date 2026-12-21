<?php

namespace App\Services;

use App\Models\RentalOrderUnit;
use App\Models\RentalPayment;
use App\Models\RentalPaymentRefund;
use App\Models\RentalXenditAttempt;
use App\Models\User;
use App\Support\DepositPolicy;
use App\Support\DraftDatabaseInteger;
use App\Support\ManualAllocationDraft;
use App\Support\XenditReservationCapacity;
use App\Support\XenditReservationExposure;
use App\Support\XenditSessionPayload;
use Closure;
use DomainException;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;
use PDO;

/**
 * Rancangan reservasi dan bukti manual SIMULASI, hanya PHPUnit CLI dengan
 * SQLite in-memory terisolasi. Tidak ada route, worker, HTTP, file bukti,
 * notifikasi, kas, atau dana sungguhan. Bukan jalur pembayaran aplikasi.
 *
 * Controller manual dan jalur ongkos/voucher, pembatalan, koreksi, refund,
 * dan tenggat BELUM menggunakan protokol ini. Jangan melepas guard sebelum
 * seluruh jalur memiliki protokol bersama yang dibuktikan lintas koneksi.
 * Guard mencegah salah pakai tak sengaja, bukan batas keamanan terhadap proses
 * PHP arbitrer yang dapat memalsukan lingkungan pengujian.
 */
final class XenditReservationDrafts
{
    /**
     * @throws DomainException Bila unit, nominal, atau riwayat tidak layak.
     * @throws LogicException Bila dipanggil di luar sandbox yang diizinkan.
     */
    public function reserve(int $unitId, int $customerId, int $amount, string $businessId): RentalXenditAttempt
    {
        return $this->withUnit($unitId, $customerId, function (RentalOrderUnit $unit) use ($amount, $businessId): RentalXenditAttempt {
            if (! preg_match('/\A[\x21-\x7e]{1,255}\z/D', $businessId)) {
                throw new DomainException('Data permintaan reservasi tidak valid.');
            }
            $attempts = RentalXenditAttempt::query()->where('rental_order_unit_id', $unit->id)->count();
            XenditReservationCapacity::remainingAfterReservation(
                $amount,
                $unit->payableAmount(),
                $this->manualAllocatedFor($unit),
                $attempts
            );

            $attempt = new RentalXenditAttempt;
            $attempt->forceFill([
                'rental_order_unit_id' => $unit->id,
                'reference_id' => 'test-'.(string) Str::uuid(),
                'business_id' => $businessId,
                'environment' => 'test',
                'amount' => $amount,
                'currency' => 'IDR',
                'state' => 'reserved',
            ]);
            $attempt->save();

            return $attempt;
        });
    }

    /**
     * Simulasikan hanya pencatatan pending, TANPA file bukti atau uang aktual.
     * Bukan pengganti RentalPaymentController::store dan tidak boleh dipanggil
     * aplikasi. Metode ini membuktikan logika dasar dua urutan secara serial;
     * SQLite tidak membuktikan lock atau interleaving MariaDB.
     */
    public function submitManual(int $unitId, int $customerId, int $amount): RentalPayment
    {
        return $this->withUnit($unitId, $customerId, function (RentalOrderUnit $unit) use ($amount): RentalPayment {
            if ($amount < 1 || $amount > XenditSessionPayload::MAX_AMOUNT) {
                throw new DomainException('Nominal pembayaran tidak valid.');
            }

            $payable = $unit->payableAmount();
            $manual = $this->manualAllocatedFor($unit);
            $protected = XenditReservationExposure::protectedTotal($payable, $manual, $this->attemptsFor($unit));
            if ($amount > $payable - $protected) {
                throw new DomainException('Nominal melebihi kapasitas setelah memperhitungkan upaya.');
            }
            // Reservasi bukan pembayaran. Jika belum ada alokasi manual, bukti
            // pertama tetap harus memenuhi DP meskipun sudah ada sesi terbuka.
            if ($manual === 0 && ! DepositPolicy::acceptsFirstPayment($amount, $payable)) {
                throw new DomainException('Pembayaran manual pertama belum memenuhi ketentuan DP.');
            }

            return $unit->payments()->create([
                'amount' => $amount,
                'status' => 'pending',
                'proof_path' => 'simulasi-tanpa-file',
                'submitted_at' => now(),
            ]);
        });
    }

    /**
     * Permintaan lock unit adalah kueri pertama dalam transaksi baru untuk
     * kedua simulasi. SQLite tidak menerapkan row lock `lockForUpdate`.
     * Semua penulis nyata harus mengikuti protokol yang telah diaudit sebelum
     * urutan ini boleh dipakai di luar SQLite pengujian.
     *
     * @template T
     * @param Closure(RentalOrderUnit): T $operation
     * @return T
     */
    private function withUnit(int $unitId, int $customerId, Closure $operation): mixed
    {
        $connection = $this->isolatedTestConnection();
        if ($connection->transactionLevel() !== 0 || $connection->getPdo()->inTransaction()) {
            throw new LogicException('Simulasi harus memulai transaksi baru.');
        }
        if ($unitId < 1 || $customerId < 1) {
            throw new DomainException('Data permintaan tidak valid.');
        }

        return $connection->transaction(function () use ($unitId, $customerId, $operation): mixed {
            $unit = RentalOrderUnit::query()->lockForUpdate()->find($unitId);
            if (! $unit) {
                throw new DomainException('Unit pembayaran tidak tersedia.');
            }
            $ownerId = $unit->order()->value('customer_id');
            $customer = User::query()->whereKey($customerId)
                ->where('role', 'customer')->where('is_active', true)->first();
            if (! $customer || (int) $ownerId !== $customerId) {
                throw new DomainException('Unit pembayaran tidak tersedia.');
            }
            if ($unit->status !== RentalOrderUnit::STATUS_CONFIRMED
                || in_array($unit->progress, ['handed_over', 'returned'], true)
                || $unit->payment_review_hold
                || app(RentalPaymentDeadline::class)->isDue($unit)) {
                throw new DomainException('Unit belum dapat menerima simulasi pembayaran.');
            }

            return $operation($unit);
        }, 1);
    }

    /**
     * Baca semua pembayaran dan refund unit yang dikunci; tolak histori yang
     * tidak sesuai, termasuk refund pada bukti yang tidak terverifikasi.
     * Belum membuktikan kelengkapan snapshot atau kesesuaian kas pada MariaDB.
     */
    private function manualAllocatedFor(RentalOrderUnit $unit): int
    {
        $payments = $unit->payments()->reorder()->orderBy('id')->get(['id', 'amount', 'status'])
            ->map(fn (RentalPayment $payment): array => [
                'id' => DraftDatabaseInteger::positive($payment->getRawOriginal('id')),
                'amount' => DraftDatabaseInteger::positive($payment->getRawOriginal('amount')),
                'status' => $payment->getRawOriginal('status'),
            ])->all();
        $refunds = $unit->refunds()->reorder()->orderBy('rental_payment_refunds.id')
            ->get(['rental_payment_refunds.id', 'rental_payment_refunds.rental_payment_id', 'rental_payment_refunds.amount'])
            ->map(fn (RentalPaymentRefund $refund): array => [
                'id' => DraftDatabaseInteger::positive($refund->getRawOriginal('id')),
                'payment_id' => DraftDatabaseInteger::positive($refund->getRawOriginal('rental_payment_id')),
                'amount' => DraftDatabaseInteger::positive($refund->getRawOriginal('amount')),
            ])->all();

        return ManualAllocationDraft::net($payments, $refunds);
    }

    /**
     * Daftar SELURUH upaya untuk unit yang sudah dikunci. Jangan filter state:
     * bahkan closed belum membuktikan provider tidak akan menerima dana.
     * Pembacaan biasa sesudah lock ini belum membuktikan snapshot MariaDB aman.
     *
     * @return array<int, array{id: int, amount: int, state: mixed, environment: mixed, currency: mixed}>
     */
    private function attemptsFor(RentalOrderUnit $unit): array
    {
        return RentalXenditAttempt::query()->where('rental_order_unit_id', $unit->id)
            ->orderBy('id')->get(['id', 'amount', 'state', 'environment', 'currency'])
            ->map(fn (RentalXenditAttempt $attempt): array => [
                // Baca nilai mentah agar cast model tidak mengubah data rusak
                // seperti "123abc" menjadi nominal yang tampak sah.
                'id' => DraftDatabaseInteger::positive($attempt->getRawOriginal('id')),
                'amount' => DraftDatabaseInteger::positive($attempt->getRawOriginal('amount')),
                'state' => $attempt->getRawOriginal('state'),
                'environment' => $attempt->getRawOriginal('environment'),
                'currency' => $attempt->getRawOriginal('currency'),
            ])->all();
    }

    /** Fail closed sebelum membaca atau menulis database non-SQLite. */
    private function isolatedTestConnection(): Connection
    {
        $sqlite = config('database.connections.sqlite');
        if (PHP_SAPI !== 'cli' || ! defined('PHPUNIT_COMPOSER_INSTALL')
            || ! app()->runningUnitTests() || ! app()->environment('testing')
            || config('database.default') !== 'sqlite' || ! is_array($sqlite)
            || ($sqlite['driver'] ?? null) !== 'sqlite'
            || ($sqlite['database'] ?? null) !== ':memory:' || ! empty($sqlite['url'])
            || ! empty($sqlite['prefix']) || isset($sqlite['read']) || isset($sqlite['write'])
            || ($sqlite['foreign_key_constraints'] ?? null) !== true) {
            throw new LogicException('Reservasi rancangan hanya untuk PHPUnit SQLite in-memory terisolasi.');
        }

        $connection = DB::connection('sqlite');
        if ($connection->getDriverName() !== 'sqlite' || $connection->getDatabaseName() !== ':memory:') {
            throw new LogicException('Koneksi reservasi bukan SQLite in-memory.');
        }
        $pdo = $connection->getPdo();
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'sqlite') {
            throw new LogicException('PDO reservasi bukan SQLite.');
        }
        $schemas = $pdo->query('PRAGMA database_list')->fetchAll(PDO::FETCH_OBJ);
        $seen = [];
        foreach ($schemas as $schema) {
            $name = $schema->name ?? null;
            if (! in_array($name, ['main', 'temp'], true)
                || isset($seen[$name]) || ($schema->file ?? null) !== '') {
                throw new LogicException('SQLite memiliki database file atau schema tambahan.');
            }
            $seen[$name] = true;
        }
        $foreignKeys = $pdo->query('PRAGMA foreign_keys')->fetch(PDO::FETCH_OBJ);
        if (! isset($seen['main']) || (int) ($foreignKeys->foreign_keys ?? 0) !== 1) {
            throw new LogicException('SQLite in-memory atau foreign key tidak valid.');
        }

        return $connection;
    }
}
