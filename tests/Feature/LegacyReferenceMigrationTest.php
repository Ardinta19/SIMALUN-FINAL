<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\LegacyOrderReferences;
use App\Support\OrderReference;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Migrasi nomor pesanan lama (UUID) → nomor yang bisa dibaca.
 *
 * Yang dijaga:
 *  1. hanya nomor berbentuk UUID yang diubah — nomor yang sudah rapi tidak
 *     pernah disentuh, jadi perintahnya aman dijalankan berkali-kali;
 *  2. nomor lama tidak hilang, tersimpan di `reference_legacy`;
 *  3. tanggal nomor baru mengikuti tanggal pesanan dibuat, bukan tanggal
 *     migrasi dijalankan;
 *  4. nomor lama tetap bisa dicari (struk dan pesan WhatsApp yang sudah
 *     beredar memakainya).
 */
class LegacyReferenceMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const UUID_CONTOH = '9f1c0b1a-6f4d-4f8e-9a0b-7c2e5d1a3b44';

    private function butuhDatabase(): void
    {
        foreach ([\Carbon\CarbonImmutable::class, \Illuminate\Database\Eloquent\Model::class] as $kelas) {
            if (! class_exists($kelas)) {
                $this->markTestSkipped('Butuh Carbon dan Eloquent: jalankan di mesin pengguna.');
            }
        }
    }

    /** @param array<string, mixed> $atribut */
    private function buatPesanan(string $reference, ?string $dibuat = null): int
    {
        $pelanggan = User::factory()->create(['role' => 'customer']);

        return (int) DB::table('rental_orders')->insertGetId(array_merge([
            'reference' => $reference,
            'customer_id' => $pelanggan->id,
            'confirmation_deadline' => now()->addDay(),
            'created_at' => $dibuat ?? '2026-11-27 09:00:00',
            'updated_at' => $dibuat ?? '2026-11-27 09:00:00',
        ]));
    }

    private function baca(int $id): object
    {
        return DB::table('rental_orders')->where('id', $id)->first();
    }

    public function test_nomor_uuid_diganti_dan_nomor_lama_disimpan(): void
    {
        $this->butuhDatabase();

        $id = $this->buatPesanan(self::UUID_CONTOH, '2026-11-27 09:00:00');

        $hasil = LegacyOrderReferences::migrate();
        $baris = $this->baca($id);

        $this->assertSame(1, $hasil['diubah']);
        $this->assertSame(0, $hasil['gagal']);

        // Nomor baru terbaca: BK-YYMMDD-NNN, dan tanggalnya tanggal pesanan.
        $this->assertTrue(OrderReference::isReadable($baris->reference), 'Nomor baru tidak terbaca: '.$baris->reference);
        $this->assertStringStartsWith('BK-261127-', $baris->reference);

        // Nomor lama tetap ada.
        $this->assertSame(self::UUID_CONTOH, $baris->reference_legacy);
    }

    public function test_nomor_yang_sudah_rapi_tidak_disentuh(): void
    {
        $this->butuhDatabase();

        $id = $this->buatPesanan('BK-261127-001');

        $hasil = LegacyOrderReferences::migrate();
        $baris = $this->baca($id);

        $this->assertSame(0, $hasil['diubah']);
        $this->assertSame('BK-261127-001', $baris->reference);
        $this->assertNull($baris->reference_legacy);
    }

    public function test_aman_dijalankan_berkali_kali(): void
    {
        $this->butuhDatabase();

        $id = $this->buatPesanan(self::UUID_CONTOH);

        LegacyOrderReferences::migrate();
        $setelahPertama = $this->baca($id);

        $kedua = LegacyOrderReferences::migrate();
        $setelahKedua = $this->baca($id);

        $this->assertSame(0, $kedua['diubah'], 'Jalan kedua tidak boleh mengubah apa pun.');
        $this->assertSame($setelahPertama->reference, $setelahKedua->reference);
        $this->assertSame(self::UUID_CONTOH, $setelahKedua->reference_legacy);
    }

    public function test_dua_pesanan_sehari_mendapat_urutan_berbeda(): void
    {
        $this->butuhDatabase();

        $satu = $this->buatPesanan('aaaaaaaa-1111-4111-8111-111111111111', '2026-11-27 08:00:00');
        $dua = $this->buatPesanan('bbbbbbbb-2222-4222-8222-222222222222', '2026-11-27 10:00:00');

        LegacyOrderReferences::migrate();

        $a = $this->baca($satu)->reference;
        $b = $this->baca($dua)->reference;

        $this->assertNotSame($a, $b);
        $this->assertTrue(OrderReference::isReadable($a) && OrderReference::isReadable($b));
    }

    public function test_dry_run_tidak_menulis_apa_pun(): void
    {
        $this->butuhDatabase();

        $id = $this->buatPesanan(self::UUID_CONTOH);

        $hasil = LegacyOrderReferences::migrate(true);

        $this->assertSame(1, $hasil['diubah']);
        $this->assertSame(self::UUID_CONTOH, $this->baca($id)->reference);
        $this->assertNotEmpty($hasil['contoh']);
    }

    public function test_pencarian_mengenali_nomor_lama(): void
    {
        $this->butuhDatabase();

        $id = $this->buatPesanan(self::UUID_CONTOH);
        LegacyOrderReferences::migrate();
        $nomorBaru = $this->baca($id)->reference;

        // Nomor baru ditemukan.
        $this->assertTrue(
            DB::table('rental_orders')->where('reference', 'like', '%'.$nomorBaru.'%')->exists()
        );

        // Nomor lama juga, lewat kolom jejak — inilah yang dipakai kueri
        // pencarian pelanggan dan admin setelah perubahan ini.
        $this->assertTrue(
            DB::table('rental_orders')->where('reference_legacy', 'like', '%'.substr(self::UUID_CONTOH, 0, 8).'%')->exists()
        );
    }
}
