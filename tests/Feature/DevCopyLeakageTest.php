<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Kalimat untuk pengembang yang bocor ke layar pelanggan.
 *
 * Dua halaman mencetak "jangan kirim pembayaran nyata" untuk **semua**
 * pengunjung, termasuk pelanggan sungguhan di server produksi: detail unit dan
 * ringkasan checkout (checkout juga menyisipkan "masih dalam pengujian" ke
 * kalimat persetujuan ketentuan). Sekarang keduanya mengikuti
 * `config('app.pilot_mode')`, yang bisa dimatikan lewat `PILOT_MODE=false`.
 */
class DevCopyLeakageTest extends TestCase
{
    /** Kalimat yang jelas-jelas ditujukan untuk pengujian, bukan pelanggan. */
    private const TERLARANG = [
        'jangan kirim pembayaran nyata',
        'masih dalam pengujian',
        // Putaran 54: tiga tempat lain masih mencetak pengingat mode uji tanpa
        // penjaga — halaman daftar pesanan admin, lencana profil admin, dan
        // footer halaman masuk/daftar.
        'mode pengujian',
        'belum untuk transaksi nyata',
        'mode uji coba',
    ];

    /** @return array<int, string> */
    private function semuaView(): array
    {
        $daftar = [];

        foreach (File::allFiles(resource_path('views')) as $berkas) {
            if (str_ends_with($berkas->getFilename(), '.blade.php')) {
                $daftar[] = $berkas->getPathname();
            }
        }

        return $daftar;
    }

    public function test_flag_mode_uji_ada_di_config(): void
    {
        $app = (string) File::get(base_path('config/app.php'));

        $this->assertStringContainsString("'pilot_mode'", $app);
        $this->assertStringContainsString("env('PILOT_MODE'", $app);
    }

    public function test_tidak_ada_view_yang_mencetak_kalimat_uji_tanpa_penjaga(): void
    {
        $pelanggaran = [];

        foreach ($this->semuaView() as $jalur) {
            $isi = (string) File::get($jalur);
            $rendah = mb_strtolower($isi);
            $punyaPenjaga = mb_strpos($rendah, "config('app.pilot_mode')") !== false;

            foreach (self::TERLARANG as $kalimat) {
                $posisi = mb_strpos($rendah, $kalimat);

                if ($posisi === false) {
                    continue;
                }

                // Komentar dokumentasi boleh menyebut kalimatnya; yang dilarang
                // adalah teks yang benar-benar tercetak. Baris komentar Blade
                // (`{{-- … --}}`) dibuang sebelum diperiksa.
                $tanpaKomentar = preg_replace('/\{\{--.*?--\}\}/s', '', $isi);
                $rendahBaru = mb_strtolower((string) $tanpaKomentar);

                if (mb_strpos($rendahBaru, $kalimat) === false) {
                    continue;
                }

                if (! $punyaPenjaga) {
                    $pelanggaran[] = str_replace(resource_path('views').DIRECTORY_SEPARATOR, '', $jalur).' → "'.$kalimat.'"';
                    continue;
                }

                // Punya penjaga: kalimat harus muncul **setelah** penjaganya.
                $posJaga = mb_strpos($rendahBaru, "config('app.pilot_mode')");
                $posKalimat = mb_strpos($rendahBaru, $kalimat);

                if ($posJaga === false || $posKalimat < $posJaga) {
                    $pelanggaran[] = str_replace(resource_path('views').DIRECTORY_SEPARATOR, '', $jalur).' → "'.$kalimat.'" (di luar penjaga)';
                }
            }
        }

        $this->assertSame([], $pelanggaran, "Kalimat uji tanpa penjaga pilot_mode:\n".implode("\n", $pelanggaran));
    }

    public function test_halaman_unit_dan_checkout_memakai_penjaga_yang_sama(): void
    {
        foreach (['rental/unit.blade.php', 'rental/checkout.blade.php'] as $berkas) {
            $isi = (string) File::get(resource_path('views/'.$berkas));

            $this->assertStringContainsString(
                "config('app.pilot_mode')",
                $isi,
                $berkas.' harus mengikuti pilot_mode.'
            );
        }
    }

    public function test_kalimat_mode_uji_memakai_kata_sapa_repo(): void
    {
        $unit = (string) File::get(resource_path('views/rental/unit.blade.php'));
        $checkout = (string) File::get(resource_path('views/rental/checkout.blade.php'));

        $this->assertStringNotContainsString('Jangan kirim pembayaran nyata', $unit);
        $this->assertStringNotContainsString('Anda', $unit);
        $this->assertStringNotContainsString('Silahkan', $unit);
        $this->assertStringNotContainsString('Anda', $checkout);
        $this->assertStringNotContainsString('Silahkan', $checkout);
    }
}
