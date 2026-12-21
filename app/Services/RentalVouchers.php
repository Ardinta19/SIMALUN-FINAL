<?php

namespace App\Services;

use App\Models\RentalOrder;
use App\Models\RentalOrderUnit;
use App\Models\RentalVoucherUsage;
use App\Models\User;
use App\Models\Voucher;
use App\Support\ProtectedVoucherAllocation;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Aturan voucher untuk alur sewa papan bunga.
 *
 * Tabel `vouchers` dipakai bersama modul laundry: jenis potongan (persen
 * dengan batas maksimum, atau nominal tetap), minimum belanja, kuota total,
 * dan masa berlaku sudah tersedia di sana. Yang ditambahkan di sini adalah
 * dua aturan yang diatur admin saat membuat voucher:
 *
 *  - `scope`             : potongan hanya harga sewa, atau ikut ongkos;
 *  - `per_customer_limit`: berapa kali satu pelanggan boleh memakai kode.
 *
 * Potongan disimpan per unit (`discount_amount`, `transport_discount_amount`)
 * supaya tagihan, pembayaran, pengembalian, dan pengingat yang sudah dihitung
 * per unit tidak perlu diubah.
 */
class RentalVouchers
{
    /**
     * Cari voucher berdasarkan kode yang diketik pelanggan.
     * Kode disimpan UPPERCASE supaya pencarian tidak peka huruf.
     */
    public function find(string $code): ?Voucher
    {
        $code = mb_strtoupper(trim($code));
        if ($code === '') {
            return null;
        }

        return Voucher::where('code', $code)->first();
    }

    /**
     * Periksa apakah voucher boleh dipakai pelanggan ini untuk basis belanja
     * tertentu. Mengembalikan pesan galat, atau null bila layak.
     */
    public function problem(Voucher $voucher, User $customer, int $base, bool $lockUsage = false): ?string
    {
        if ($lockUsage && DB::transactionLevel() < 1) {
            throw new \LogicException('Pemeriksaan pemakaian terkunci memerlukan transaksi dan kunci voucher.');
        }
        if (! $voucher->is_active) {
            return 'Voucher sedang tidak aktif.';
        }

        $today = now('Asia/Jakarta')->toDateString();
        if ($voucher->valid_from && $voucher->valid_from->toDateString() > $today) {
            return 'Voucher berlaku mulai '.$voucher->valid_from->format('d/m/Y').'.';
        }
        if ($voucher->valid_until && $voucher->valid_until->toDateString() < $today) {
            return 'Voucher sudah berakhir pada '.$voucher->valid_until->format('d/m/Y').'.';
        }

        if ($voucher->remainingUses() !== null && $voucher->remainingUses() < 1) {
            return 'Kuota voucher sudah habis.';
        }

        // Di checkout voucher sudah terkunci, tetapi transaksi mungkin sudah
        // memiliki snapshot lama. Gunakan current/locking read untuk riwayat
        // pelanggan; pemeriksaan estimasi di luar transaksi tetap read-only.
        if ($lockUsage && $voucher->per_customer_limit !== null) {
            $limit = (int) $voucher->per_customer_limit;
            $used = $voucher->rentalUsages()->where('customer_id', $customer->id)
                ->limit($limit)->lockForUpdate()->get(['id'])->count();
            $perCustomer = max(0, $limit - $used);
        } else {
            $perCustomer = $voucher->remainingUsesFor($customer->id);
        }
        if ($perCustomer !== null && $perCustomer < 1) {
            return $voucher->per_customer_limit === 1
                ? 'Kamu sudah memakai voucher ini. Setiap pelanggan hanya dapat memakainya sekali.'
                : 'Kamu sudah memakai voucher ini '.$voucher->per_customer_limit.' kali.';
        }

        if ($base < (int) $voucher->min_order) {
            return 'Minimal belanja Rp '.number_format((int) $voucher->min_order, 0, ',', '.').' untuk memakai voucher ini.';
        }

        if ($this->discountFor($voucher, $base) < 1) {
            return 'Voucher ini tidak memberi potongan untuk pesananmu.';
        }

        return null;
    }

    /** Potongan rupiah untuk basis belanja tertentu. */
    public function discountFor(Voucher $voucher, int $base): int
    {
        return max(0, $voucher->calculateDiscount(max(0, $base)));
    }

    /**
     * Periksa kode lalu hitung potongan.
     *
     * @return array{voucher: ?Voucher, discount: int, error: ?string}
     */
    public function resolve(string $code, User $customer, int $base): array
    {
        $voucher = $this->find($code);
        if (! $voucher) {
            return ['voucher' => null, 'discount' => 0, 'error' => 'Kode voucher tidak dikenal.'];
        }

        $problem = $this->problem($voucher, $customer, $base);

        return [
            'voucher' => $problem === null ? $voucher : null,
            'discount' => $problem === null ? $this->discountFor($voucher, $base) : 0,
            'error' => $problem,
        ];
    }

    /**
     * Bagi potongan ke unit: harga sewa lebih dulu, sisanya ke ongkos.
     * Setiap unit tidak pernah mendapat potongan melebihi nilainya sendiri.
     *
     * @param  array<string|int, int>  $rentalWeights
     * @param  array<string|int, int>  $transportWeights
     * @return array{rental: array<string|int, int>, transport: array<string|int, int>}
     */
    public function allocate(int $total, array $rentalWeights, array $transportWeights = []): array
    {
        $total = max(0, $total);
        $rentalWeights = array_map(fn ($weight) => max(0, (int) $weight), $rentalWeights);
        $transportWeights = array_map(fn ($weight) => max(0, (int) $weight), $transportWeights);

        $rentalBudget = min($total, array_sum($rentalWeights));
        $rental = $this->spread($rentalBudget, $rentalWeights);
        $remaining = $total - array_sum($rental);
        $transport = $remaining > 0 ? $this->spread($remaining, $transportWeights) : array_map(fn () => 0, $transportWeights);

        return ['rental' => $rental, 'transport' => $transport];
    }

    /**
     * Bagi satu anggaran ke beberapa bobot secara proporsional, lalu
     * menaruh sisa pembulatan pada bobot terbesar.
     *
     * @param  array<string|int, int>  $weights
     * @return array<string|int, int>
     */
    private function spread(int $budget, array $weights): array
    {
        $out = array_map(fn () => 0, $weights);
        $sum = array_sum($weights);
        if ($budget <= 0 || $sum <= 0) {
            return $out;
        }
        if ($budget >= $sum) {
            return $weights;
        }

        $given = 0;
        foreach ($weights as $key => $weight) {
            if ($weight <= 0) {
                continue;
            }
            $part = (int) floor($budget * ($weight / $sum));
            $out[$key] = $part;
            $given += $part;
        }

        $left = $budget - $given;
        if ($left > 0) {
            arsort($weights);
            foreach (array_keys($weights) as $key) {
                if ($left <= 0) {
                    break;
                }
                $room = $weights[$key] - $out[$key];
                if ($room <= 0) {
                    continue;
                }
                $add = min($room, $left);
                $out[$key] += $add;
                $left -= $add;
            }
        }

        return $out;
    }

    /**
     * Catat pemakaian voucher pada pesanan yang baru dibuat.
     * Wajib dipanggil di dalam transaksi yang sudah mengunci baris voucher.
     */
    public function record(Voucher $voucher, RentalOrder $order, int $discount, int $customerId): void
    {
        if ($discount < 1) {
            return;
        }

        $voucher->increment('used_count');

        RentalVoucherUsage::create([
            'voucher_id' => $voucher->id,
            'rental_order_id' => $order->id,
            'customer_id' => $customerId,
            'discount_amount' => $discount,
        ]);
    }

    /**
     * Kunci SELURUH unit pesanan secara konsisten sebelum membaca pembayaran
     * atau mengubah satu unit yang dapat memicu redistribusi voucher.
     *
     * @return Collection<int, RentalOrderUnit>
     */
    public function lockOrderUnits(int $orderId): Collection
    {
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('Penguncian unit harus berada dalam transaksi.');
        }

        return RentalOrderUnit::where('rental_order_id', $orderId)
            ->orderBy('id')->lockForUpdate()->get();
    }

    /**
     * Hitung ulang potongan setelah ongkos disetujui. Pemanggil harus berada
     * dalam transaksi dan mengunci seluruh unit menurut ID sebelum melakukan
     * pembacaan biasa atau mengubah satu unit. Checkout membuat unit sendiri
     * dalam transaksi yang belum terlihat oleh transaksi lain.
     */
    public function redistribute(RentalOrder $order): void
    {
        $units = $this->lockOrderUnits((int) $order->id)
            ->filter(fn (RentalOrderUnit $unit) => $unit->status !== RentalOrderUnit::STATUS_CANCELLED);
        $voucher = $order->voucher;
        if (! $voucher || ! $voucher->coversTransport() || $units->isEmpty()) {
            return;
        }

        $input = [];
        $base = 0;
        foreach ($units as $unit) {
            $rental = (int) $unit->rental_amount;
            $transport = $unit->transportApproved() ? (int) $unit->transport_quote : 0;
            $base += $rental + $transport;
            $input[(int) $unit->id] = [
                'rental' => $rental,
                'transport' => $transport,
                'addon' => (int) $unit->addon_amount,
                'allocated' => app(XenditReservationProtection::class)->allocation($unit, 'transport')['protected'],
                'old_rental' => (int) $unit->discount_amount,
                'old_transport' => (int) $unit->transport_discount_amount,
            ];
        }
        $discount = $this->discountFor($voucher, $base);

        try {
            $allocation = ProtectedVoucherAllocation::make($discount, $input);
        } catch (\DomainException) {
            // Gagalkan seluruh transaksi ongkos: jangan mengurangi diskon
            // diam-diam atau memperlakukan uang yang sudah masuk sebagai hilang.
            throw ValidationException::withMessages(['transport' => 'Ongkos belum dapat disetujui karena diskon dan pembayaran membutuhkan pemeriksaan admin.']);
        }

        foreach ($units as $unit) {
            $unit->forceFill([
                'discount_amount' => $allocation['rental'][(int) $unit->id],
                'transport_discount_amount' => $allocation['transport'][(int) $unit->id],
            ])->save();
        }

        $order->forceFill(['discount_amount' => $discount])->save();
        RentalVoucherUsage::where('rental_order_id', $order->id)->where('voucher_id', $voucher->id)
            ->update(['discount_amount' => $discount]);
    }

    /**
     * Perkiraan harga sewa keranjang untuk pemeriksaan kode di halaman
     * checkout. Pilihan paket baru diketahui saat pesanan dikirim, jadi
     * angka ini hanya perkiraan yang ditampilkan sebelum mengirim.
     *
     * @param  array<string, array{product_id: int, starts_on?: string, ends_on?: string}>  $cart
     * @param  \Illuminate\Support\Collection<int, \App\Models\RentalProduct>  $products
     */
    public function estimateRentalBase(array $cart, $products): int
    {
        $base = 0;

        foreach ($cart as $entry) {
            $product = $products->get($entry['product_id'] ?? null);
            if (! $product) {
                continue;
            }

            $days = 1;
            if (! empty($entry['starts_on']) && ! empty($entry['ends_on'])) {
                $days = max(1, (int) \Carbon\Carbon::parse($entry['starts_on'])->diffInDays(\Carbon\Carbon::parse($entry['ends_on'])) + 1);
            }

            $base += $product->price_unit === 'day' ? (int) $product->base_price * $days : (int) $product->base_price;
        }

        return $base;
    }
}
