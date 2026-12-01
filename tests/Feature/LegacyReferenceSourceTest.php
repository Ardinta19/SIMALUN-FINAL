<?php

namespace Tests\Feature;

use App\Support\OrderReference;
use Tests\TestCase;

/**
 * Penjaga sumber migrasi nomor pesanan lama.
 *
 * Sengaja tanpa basis data: tes ini harus tetap berjalan di lingkungan yang
 * tidak memasang Eloquent (harness berbasis berkas), karena yang dijaga adalah
 * *keberadaan* dan *bentuk* migrasinya — bukan perilakunya. Perilaku datanya
 * diuji di LegacyReferenceMigrationTest.
 */
class LegacyReferenceSourceTest extends TestCase
{
    private const UUID_CONTOH = '9f1c0b1a-6f4d-4f8e-9a0b-7c2e5d1a3b44';

    public function test_migrasi_dan_perintah_tersedia(): void
    {
        $migrasi = (string) file_get_contents(base_path('database/migrations/2026_11_22_000029_migrate_uuid_order_references.php'));

        $this->assertStringContainsString("string('reference_legacy', 36)->nullable()", $migrasi);
        $this->assertStringContainsString('LegacyOrderReferences::migrate()', $migrasi);
        $this->assertStringContainsString("dropColumn('reference_legacy')", $migrasi);
        $this->assertStringContainsString("whereNotNull('reference_legacy')", $migrasi, 'down() harus mengembalikan nomor lama.');

        $perintah = (string) file_get_contents(app_path('Console/Commands/MigrateOrderReferences.php'));
        $this->assertStringContainsString('simalun:migrate-references', $perintah);
        $this->assertStringContainsString('--dry-run', $perintah);
        $this->assertStringContainsString('--force', $perintah);
    }

    public function test_pengenal_uuid_dan_pencarian_nomor_lama(): void
    {
        $kelas = (string) file_get_contents(app_path('Support/OrderReference.php'));
        $this->assertStringContainsString('public static function isLegacyUuid(', $kelas);

        $this->assertTrue(OrderReference::isLegacyUuid(self::UUID_CONTOH));
        $this->assertFalse(OrderReference::isLegacyUuid('BK-261127-001'));
        $this->assertFalse(OrderReference::isLegacyUuid(null));

        // Pencarian pelanggan, pencarian admin, dan saran pencarian.
        foreach ([
            app_path('Http/Controllers/RentalOrderController.php'),
            app_path('Http/Controllers/SearchSuggestionController.php'),
        ] as $berkas) {
            $isi = (string) file_get_contents($berkas);
            $this->assertStringContainsString("'reference_legacy', 'like'", $isi, basename($berkas).' belum mencari nomor lama.');
            // Sadar-kolom: pencarian tidak boleh 500 bila migrasi belum jalan.
            $this->assertStringContainsString('hasLegacyColumn()', $isi, basename($berkas).' belum menjaga kolom jejak.');
        }

        $detail = (string) file_get_contents(resource_path('views/rental/admin-detail.blade.php'));
        $this->assertStringContainsString('Nomor lama', $detail);
        $this->assertStringContainsString('$order->reference_legacy', $detail);
    }
}
