<?php

namespace Tests\Feature;

use App\Support\InputSanitizer;
use Tests\TestCase;

/**
 * Penjaga formulir: nilai lama yang tidak bisa dicetak.
 *
 * Latar belakang nyata — `RentalCatalogTest` mengirim `name` dan `base_price`
 * sebagai larik. Validasi benar menolaknya, tetapi halaman yang seharusnya
 * menampilkan pesan galat justru 500:
 *
 *   TypeError: htmlspecialchars(): Argument #1 ($string) must be of type
 *   string, array given  … e(Array)
 *
 * Sebabnya `{{ old('name') }}`: `old()` mengembalikan larik apa adanya, dan
 * `e()` tidak menerima larik. Satu isian larik cukup untuk mematikan seluruh
 * formulir, sehingga pengguna kehilangan semua yang sudah diketik.
 *
 * Aturannya sekarang: nilai lama yang dicetak sebagai isi kolom wajib lewat
 * `InputSanitizer::text()`, yang mengembalikan teks kosong untuk larik.
 */
class FormValueGuardTest extends TestCase
{
    /** @return array<int, string> daftar berkas view */
    private function daftar_view(): array
    {
        $akar = base_path('resources/views');
        $berkas = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($akar));
        foreach ($iterator as $item) {
            if ($item->isFile() && substr($item->getFilename(), -10) === '.blade.php') {
                $berkas[] = $item->getPathname();
            }
        }
        sort($berkas);

        return $berkas;
    }

    public function test_nilai_lama_formulir_dicetak_lewat_penjaga(): void
    {
        $pelanggaran = [];
        foreach ($this->daftar_view() as $jalur) {
            $isi = (string) file_get_contents($jalur);
            if (preg_match_all('/\{\{\s*old\(/', $isi, $cocok, PREG_OFFSET_CAPTURE) === 0) {
                continue;
            }

            foreach ($cocok[0] as $temu) {
                $baris = substr_count(substr($isi, 0, $temu[1]), "\n") + 1;
                $pelanggaran[] = str_replace(base_path().'/', '', $jalur).':'.$baris;
            }
        }

        $this->assertSame(
            [],
            $pelanggaran,
            "Nilai `old()` dicetak langsung: larik dari isian `name[]=…` akan membuat\n"
            ."`e(Array)` melempar TypeError dan halaman 500. Bungkus dengan\n"
            ."App\\Support\\InputSanitizer::text(old('kolom')).\n"
            .implode("\n", $pelanggaran)
        );
    }

    public function test_teks_nilai_lama_aman_untuk_semua_jenis(): void
    {
        $this->assertSame('Papan Wisuda', InputSanitizer::text('Papan Wisuda'));
        $this->assertSame('100', InputSanitizer::text(100));
        $this->assertSame('2.5', InputSanitizer::text(2.5));
        $this->assertSame('1', InputSanitizer::text(true));
        $this->assertSame('', InputSanitizer::text(false));
        // Kasus yang dulu mematikan halaman.
        $this->assertSame('', InputSanitizer::text(['Papan']));
        $this->assertSame('', InputSanitizer::text(['a' => 'b']));
        $this->assertSame('', InputSanitizer::text(null));
        $this->assertSame('', InputSanitizer::text((object) ['x' => 1]));
    }

    public function test_panel_admin_katalog_memakai_penjaga(): void
    {
        $admin = (string) file_get_contents(resource_path('views/catalog/admin.blade.php'));

        $this->assertStringContainsString(
            "value=\"{{ \\App\\Support\\InputSanitizer::text(old('name')) }}\"",
            $admin
        );
        $this->assertSame(2, substr_count($admin, "InputSanitizer::text(old('new_variant_color'"));
    }
}
