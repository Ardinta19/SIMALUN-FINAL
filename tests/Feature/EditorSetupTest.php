<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Pengaturan editor yang ikut repo.
 *
 * Keluhan yang mendasarinya: tab Problems di VS Code menampilkan 22 galat di
 * `storage/framework/views/*.php`, padahal berkas itu hasil kompilasi Blade
 * (dibuat ulang setiap render, tidak pernah masuk git, dan isinya penuh
 * variabel yang disuntikkan Blade seperti `$__env`).
 *
 * Dua di antaranya sempat nyata (`unexpected token "endif"`), tetapi itu sisa
 * kompilasi sebelum perbaikan di `795fcba`; bersih dengan `php artisan view:clear`.
 *
 * Supaya derau itu tidak kembali, `.vscode/settings.json` — yang kini
 * dikecualikan dari `.gitignore` — mengeluarkan folder hasil kompilasi dari
 * analisis Intelephense.
 */
class EditorSetupTest extends TestCase
{
    private function baca(string $relatif): string
    {
        return (string) file_get_contents(base_path($relatif));
    }

    public function test_pengaturan_vscode_mengabaikan_view_terkompilasi(): void
    {
        $this->assertFileExists(base_path('.vscode/settings.json'), 'Pengaturan editor bersama hilang.');

        $setelan = json_decode($this->baca('.vscode/settings.json'), true);
        $this->assertIsArray($setelan, '.vscode/settings.json harus JSON yang sah.');

        $kecuali = $setelan['intelephense.files.exclude'] ?? [];
        $this->assertContains('**/storage/framework/views/**', $kecuali, 'View terkompilasi harus dikeluarkan dari analisis.');
        $this->assertContains('**/node_modules/**', $kecuali);

        // `vendor/` justru HARUS terindeks: di situlah base_path(), assertSame(),
        // dan facade Illuminate didefinisikan. Mengecualikannya membuat 116
        // "Problems" palsu di berkas tes (AUDIT §46), jadi ia hanya dikeluarkan
        // dari pemantauan berkas dan pencarian — bukan dari indeks simbol.
        $this->assertFalse(in_array('**/vendor/**', $kecuali, true), 'Vendor tidak boleh dikecualikan dari indeks Intelephense.');
        $this->assertTrue(in_array('vendor', $setelan['intelephense.environment.includePaths'] ?? [], true), 'Vendor harus masuk daftar indeks.');
        $this->assertArrayHasKey('**/vendor/**', $setelan['files.watcherExclude'] ?? [], 'Watcher tetap boleh melewati vendor.');

        // Folder hasil kompilasi juga tidak perlu dipantau maupun ditelusuri.
        $this->assertArrayHasKey('**/storage/framework/views/**', $setelan['files.watcherExclude'] ?? []);
        $this->assertArrayHasKey('**/storage/framework/views', $setelan['search.exclude'] ?? []);

        // Blade dikenali sebagai Blade, bukan PHP biasa.
        $this->assertSame('blade', $setelan['files.associations']['*.blade.php'] ?? null);
    }

    public function test_ekstensi_yang_disarankan_masuk_repo(): void
    {
        $this->assertFileExists(base_path('.vscode/extensions.json'));

        $ekstensi = json_decode($this->baca('.vscode/extensions.json'), true);
        $this->assertContains('bmewburn.vscode-intelephense-client', $ekstensi['recommendations'] ?? []);
        $this->assertContains('onecentlin.laravel-blade', $ekstensi['recommendations'] ?? []);
    }

    public function test_gitignore_mengizinkan_pengaturan_bersama_tetapi_tidak_isi_lain(): void
    {
        $gitignore = $this->baca('.gitignore');

        $this->assertStringContainsString("/.vscode/*\n!/.vscode/settings.json\n!/.vscode/extensions.json", $gitignore);
        // Folder .vscode sendiri tidak boleh diabaikan seluruhnya, kalau tidak
        // pengecualian di atas tidak akan pernah berlaku (git melewati folder
        // yang diabaikan beserta seluruh isinya).
        $this->assertStringNotContainsString("/.vscode\n", $gitignore);
    }

    public function test_dokumen_editor_menjelaskan_dua_jenis_galat(): void
    {
        $dokumen = $this->baca('docs/EDITOR-SETUP.md');

        foreach ([
            'storage/framework/views',
            'php artisan view:clear',
            '$__env',
            'unexpected token',
            'php tools/lint-blade.php',
        ] as $penanda) {
            $this->assertStringContainsString($penanda, $dokumen, 'Dokumen editor belum menjelaskan: '.$penanda);
        }
    }
}
