<?php

namespace Tests\Feature;

use Database\Seeders\LocalDemoContentSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Isi demo lokal tidak boleh lahir di luar pagarnya: lingkungan production
 * dan database non-uji harus tetap kosong dari voucher demo, instruksi
 * pembayaran dummy, dan alamat palsu.
 */
class LocalDemoContentSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_terdaftar_dan_berpagar_lingkungan(): void
    {
        $berkas = (string) file_get_contents(base_path('database/seeders/LocalDemoContentSeeder.php'));

        $this->assertStringContainsString("app()->environment(['local', 'testing'])", $berkas);
        $this->assertStringContainsString('databaseUji()', $berkas);
        $this->assertStringContainsString("'code' => 'UJI10'", $berkas);
    }

    public function test_seeder_mengisi_voucher_pengaturan_dan_alamat_di_uji_lokal(): void
    {
        Storage::fake('local');

        $this->artisan('db:seed', ['--class' => UserSeeder::class, '--force' => true])->assertExitCode(0);
        $this->artisan('db:seed', ['--class' => LocalDemoContentSeeder::class, '--force' => true])->assertExitCode(0);

        $this->assertDatabaseHas('vouchers', [
            'code' => 'UJI10',
            'type' => 'percent',
            'scope' => 'rental',
            'value' => 10,
            'max_discount' => 20000,
            'usage_limit' => 5,
            'per_customer_limit' => 1,
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('rental_payment_settings', ['id' => 1]);
        $this->assertStringContainsString(
            'Pembayaran uji lokal',
            (string) \App\Models\RentalPaymentSetting::find(1)?->instructions
        );
        // QRIS demo lokal terpasang karena sebelumnya kosong; berkasnya ada
        // dan model menandainya sebagai demo, bukan QRIS sungguhan.
        $this->assertDatabaseHas('rental_payment_settings', [
            'id' => 1,
            'qris_path' => 'rental-qris/qris-demo-siberkah.png',
        ]);
        $this->assertTrue(\App\Models\RentalPaymentSetting::find(1)?->isDemoQris() ?? false);
        Storage::disk('local')->assertExists('rental-qris/qris-demo-siberkah.png');
        $this->assertDatabaseHas('customer_addresses', [
            'label' => 'Alamat Uji Lokal',
            'is_primary' => true,
        ]);

        // Idempoten: menjalankan lagi tidak menggandakan voucher atau alamat.
        $this->artisan('db:seed', ['--class' => LocalDemoContentSeeder::class, '--force' => true])->assertExitCode(0);

        $this->assertSame(1, \App\Models\Voucher::where('code', 'UJI10')->count());
        $this->assertSame(1, \App\Models\CustomerAddress::count());
    }

    public function test_seeder_tidak_mengisi_apa_pun_di_lingkungan_produksi(): void
    {
        $this->app['env'] = 'production';

        $this->artisan('db:seed', ['--class' => LocalDemoContentSeeder::class, '--force' => true])
            ->assertExitCode(0);

        $this->assertDatabaseMissing('vouchers', ['code' => 'UJI10']);
        $this->assertDatabaseMissing('rental_payment_settings', ['id' => 1]);
        $this->assertSame(0, \App\Models\CustomerAddress::count());
    }
}
