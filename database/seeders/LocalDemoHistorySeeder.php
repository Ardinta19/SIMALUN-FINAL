<?php

namespace Database\Seeders;

use App\Models\FinanceEntry;
use App\Models\RentalOrder;
use App\Models\RentalPayment;
use App\Models\RentalProduct;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Riwayat fiktif untuk demo lokal, hanya dijalankan secara eksplisit. */
class LocalDemoHistorySeeder extends Seeder
{
    public function run(): void
    {
        $connection = DB::connection();
        $driver = $connection->getDriverName();
        $name = $connection->getDatabaseName();
        $safe = app()->environment('local') && $driver === 'mysql' && $name === 'siberkah_xendit_uji_local';
        $safeTest = app()->environment('testing') && $driver === 'sqlite' && $name === ':memory:';
        if (! $safe && ! $safeTest) {
            throw new RuntimeException('Riwayat demo ditolak: hanya local pada database siberkah_xendit_uji_local atau SQLite in-memory testing.');
        }

        DB::transaction(function () {
            $customer = User::where('email', 'customer@test.com')->where('role', 'customer')->where('is_active', true)->first();
            $admin = User::where('email', 'admin@test.com')->where('role', 'admin')->where('is_active', true)->first();
            $products = RentalProduct::where('is_active', true)->where('base_price', '>', 0)->orderBy('id')->limit(3)->get();
            if (! $customer || ! $admin || $products->count() < 3) {
                throw new RuntimeException('Riwayat demo ditolak: perlu customer@test.com, admin@test.com aktif dan 3 produk aktif berharga.');
            }

            // Jangan menyentuh catatan yang sudah ada atau membuat duplikat.
            if (RentalOrder::whereIn('reference', ['DEMO-HISTORY-001', 'DEMO-HISTORY-002', 'DEMO-HISTORY-003'])->exists()
                || FinanceEntry::where('notes', 'like', '[DEMO-RIWAYAT] %')->exists()) {
                throw new RuntimeException('Riwayat demo sudah ada atau tidak lengkap. Tidak ada data baru dibuat; periksa manual.');
            }

            $today = now('Asia/Jakarta')->startOfDay();
            foreach ($products as $index => $product) {
                $date = $today->copy()->subDays(12 - 3 * $index);
                $number = str_pad((string) ($index + 1), 3, '0', STR_PAD_LEFT);
                $amount = (int) $product->base_price;
                $order = RentalOrder::create([
                    'reference' => 'DEMO-HISTORY-'.$number,
                    'customer_id' => $customer->id,
                    'confirmation_deadline' => $date->copy()->subDays(2),
                ]);
                $order->forceFill(['created_at' => $date->copy()->subDays(3), 'updated_at' => $date])->save();
                $unit = $order->units()->create([
                    'rental_product_id' => $product->id, 'product_name' => $product->name,
                    'unit_price' => $amount, 'price_unit' => $product->price_unit, 'rental_amount' => $amount,
                    'starts_on' => $date->toDateString(), 'event_on' => $date->toDateString(), 'ends_on' => $date->toDateString(),
                    'recipient_name' => 'Penerima Demo '.$number, 'greeting' => 'Contoh pesanan fiktif untuk demonstrasi.',
                    'delivery_method' => 'pickup', 'return_method' => 'dropoff', 'status' => 'confirmed',
                    'confirmed_at' => $date->copy()->subDay(), 'progress' => 'returned',
                ]);
                $unit->forceFill(['created_at' => $date->copy()->subDays(3), 'updated_at' => $date])->save();
                $payment = $unit->payments()->create([
                    'amount' => $amount, 'proof_path' => RentalPayment::DEMO_PHONE_NO_PROOF_PREFIX.'history-'.$number,
                    'status' => 'verified', 'submitted_at' => $date->copy()->subDay(),
                    'verified_at' => $date->copy()->subDay(), 'verified_by' => $admin->id,
                    'admin_note' => 'DATA DEMO FIKTIF — bukan pembayaran sungguhan.',
                ]);
                $paidDate = $date->copy()->subDay();
                $entry = FinanceEntry::create([
                    'entry_date' => $paidDate->toDateString(), 'period_key' => $paidDate->format('Y-m'),
                    'entry_type' => 'income', 'category' => 'income', 'amount' => $amount,
                    'source_type' => 'rental_payment', 'source_id' => $payment->id,
                    'notes' => '[DEMO-RIWAYAT] Pembayaran fiktif '.$order->reference, 'created_by' => $admin->id,
                ]);
                $payment->forceFill(['finance_entry_id' => $entry->id, 'created_at' => $paidDate, 'updated_at' => $paidDate])->save();
                foreach (['production', 'ready', 'handed_over', 'returned'] as $hour => $progress) {
                    $when = $date->copy()->addHours(9 + $hour);
                    $event = $unit->progressEvents()->create(['progress' => $progress, 'recorded_by' => $admin->id, 'note' => 'Riwayat fiktif DEMO.']);
                    $event->forceFill(['created_at' => $when, 'updated_at' => $when])->save();
                }
            }

            // Manual terpisah dari pembayaran order, sehingga tak menghitung dua kali.
            foreach ([
                ['income', 'income', 150000, 'Pemasukan jasa dekorasi terpisah'],
                ['expense', 'operational', 90000, 'Pembelian bahan dekorasi'],
                ['expense', 'operational', 45000, 'Biaya transportasi operasional'],
            ] as [$type, $category, $amount, $note]) {
                FinanceEntry::create([
                    'entry_date' => $today->toDateString(), 'period_key' => $today->format('Y-m'),
                    'entry_type' => $type, 'category' => $category, 'amount' => $amount,
                    'source_type' => 'manual', 'source_id' => null,
                    'notes' => '[DEMO-RIWAYAT] '.$note, 'created_by' => $admin->id,
                ]);
            }
        }, 3);
        $this->command?->info('Riwayat DEMO fiktif dibuat: 3 pesanan dan 3 kas manual. Tidak ada pembayaran sungguhan.');
    }
}
