<?php

namespace Database\Seeders;

use App\Models\CustomerAddress;
use App\Models\RentalPaymentSetting;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * Isi demo HANDOVER LOKAL saja: satu voucher uji, instruksi pembayaran dummy
 * yang jelas ditandai sebagai data lokal, dan satu alamat utama untuk akun
 * customer demo.
 *
 * Seeder ini sengaja tidak dipasang sebagai pengganti isi produksi. Ia hanya
 * boleh berjalan di lingkungan local/testing pada database uji yang namanya
 * mengandung "uji"/"test" (atau SQLite khusus pengujian), supaya
 * `migrate --seed` pada server sungguhan tidak pernah melahirkan voucher
 * demo, alamat palsu, atau instruksi pembayaran dummy. Semua pembuatan
 * bersifat first-or-create: nilai yang sudah diisi admin tidak ditimpa.
 */
class LocalDemoContentSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->command?->warn('LocalDemoContentSeeder dilewati: hanya untuk lingkungan local/testing pada database uji.');

            return;
        }

        if (! $this->databaseUji()) {
            $this->command?->warn('LocalDemoContentSeeder dilewati: nama database tidak menunjukkan target uji ("uji"/"test") dan bukan SQLite pengujian.');

            return;
        }

        $this->voucherUji();
        $this->pengaturanPembayaranLokal();
        $this->alamatCustomerDemo();
    }

    private function databaseUji(): bool
    {
        $connection = config('database.connections.'.config('database.default'));

        if (($connection['driver'] ?? null) === 'sqlite') {
            return true;
        }

        $nama = strtolower((string) ($connection['database'] ?? ''));

        return str_contains($nama, 'uji') || str_contains($nama, 'test');
    }

    private function voucherUji(): void
    {
        $voucher = Voucher::firstOrCreate(
            ['code' => 'UJI10'],
            [
                'description' => 'Voucher uji lokal SIBERKAH: potongan 10% harga sewa, maksimal Rp20.000.',
                'type' => 'percent',
                'scope' => Voucher::SCOPE_RENTAL,
                'value' => 10,
                'min_order' => 0,
                'max_discount' => 20000,
                'usage_limit' => 5,
                'per_customer_limit' => 1,
                'valid_from' => now()->toDateString(),
                'valid_until' => now()->addDays(90)->toDateString(),
                'is_active' => true,
            ]
        );

        if (! $voucher->is_active) {
            $voucher->update(['is_active' => true]);
        }

        $this->command?->line('Voucher uji lokal UJI10 siap (10%, maks Rp20.000, kuota 5, sekali per pelanggan).');
    }

    private function pengaturanPembayaranLokal(): void
    {
        $setting = RentalPaymentSetting::firstOrCreate(['id' => 1]);

        $perubahan = [];

        if (blank($setting->instructions)) {
            $perubahan['instructions'] = 'Pembayaran uji lokal SIBERKAH. Jangan transfer untuk transaksi sungguhan dari instruksi demo ini; ikuti metode pembayaran yang dipilih pada halaman unit.';
        }

        if (blank($setting->whatsapp_number)) {
            $nomor = (string) config('laundry.whatsapp', '');

            if (preg_match('/^62[0-9]{8,13}$/', $nomor) === 1) {
                $perubahan['whatsapp_number'] = $nomor;
            }
        }

        // QRIS demo lokal hanya dipasang bila QRIS masih kosong, supaya QRIS
        // sungguhan yang sudah diunggah admin tidak pernah tertimpa. Berkasnya
        // berisi teks petunjuk demo yang jelas ditandai bukan pembayaran
        // sungguhan; halaman unit menampilkannya sebagai lembar bayar demo dan
        // pembayaran tetap hanya lunas sesudah bukti diverifikasi admin.
        if (blank($setting->qris_path)) {
            $sumber = public_path('images/'.RentalPaymentSetting::DEMO_QRIS_BASENAME);
            $isi = is_file($sumber) ? file_get_contents($sumber) : false;

            if ($isi !== false && Storage::disk('local')->put('rental-qris/'.RentalPaymentSetting::DEMO_QRIS_BASENAME, $isi)) {
                $perubahan['qris_path'] = 'rental-qris/'.RentalPaymentSetting::DEMO_QRIS_BASENAME;
            }
        }

        if ($perubahan !== []) {
            $setting->update($perubahan);
        }

        $this->command?->line('Pengaturan pembayaran lokal siap (instruksi dan QRIS demo lokal terisi bila sebelumnya kosong; QRIS sungguhan admin tidak ditimpa).');
    }

    private function alamatCustomerDemo(): void
    {
        $pelanggan = User::query()
            ->where('email', 'customer@test.com')
            ->where('role', 'customer')
            ->first();

        if ($pelanggan === null) {
            $this->command?->warn('Alamat demo dilewati: akun customer@test.com belum ada. Jalankan UserSeeder lebih dulu.');

            return;
        }

        $alamat = $pelanggan->customerAddresses()->first();

        if ($alamat === null) {
            CustomerAddress::create([
                'customer_id' => $pelanggan->id,
                'label' => 'Alamat Uji Lokal',
                'recipient_name' => $pelanggan->name,
                'phone' => $pelanggan->phone,
                'full_address' => 'Jl. Uji Lokal No. 10, Palembang (data demo database uji)',
                'is_primary' => true,
                'notes' => 'Alamat demo hanya untuk database uji lokal.',
            ]);
            $this->command?->line('Alamat utama customer demo dibuat.');

            return;
        }

        if (! $pelanggan->customerAddresses()->where('is_primary', true)->exists()) {
            $alamat->update(['is_primary' => true]);
            $this->command?->line('Alamat customer demo yang sudah ada dijadikan alamat utama.');
        }
    }
}
