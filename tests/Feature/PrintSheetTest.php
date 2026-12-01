<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Dua lembar cetak (serah terima & pengembalian).
 *
 * Halaman ini sengaja tidak memuat tema/UI kit — dokumen kertas harus tetap
 * terang dan mandiri. Yang diuji di sint adalah janji-janji yang mudah hilang
 * saat berkasnya disunting: identitas dokumen (dicetak kapan oleh siapa),
 * kesetiaan cetak (margin kertas, latar peringatan), sasaran sentuh 44 px, dan
 * perilaku tabel di layar sempit.
 */
class PrintSheetTest extends TestCase
{
    private function lembar(string $nama): string
    {
        return (string) File::get(resource_path('views/rental/'.$nama));
    }

    public function test_kedua_lembar_selalu_terang_dan_dikenali_sebagai_dokumen(): void
    {
        foreach (['daily-sheet.blade.php', 'return-sheet.blade.php'] as $berkas) {
            $html = $this->lembar($berkas);

            // Dokumen kertas: jangan ikut tema gelap perangkat.
            $this->assertStringContainsString('<meta name="color-scheme" content="light">', $html, $berkas);
            $this->assertStringContainsString('color-scheme: light', $html, $berkas);

            // Margin kertas ditentukan @page, bukan padding body.
            $this->assertStringContainsString('@page { margin: 14mm; }', $html, $berkas);
            $this->assertStringContainsString('print-color-adjust: exact', $html, $berkas);
            $cetak = strpos($html, '@media print {');
            $this->assertNotFalse($cetak, $berkas.' tidak punya blok cetak.');
            $this->assertStringContainsString('.actions { display: none; }', substr($html, $cetak, 900), $berkas);

            // Tombol ditekan di ponsel sebelum kertas keluar printer.
            $this->assertMatchesRegularExpression('/min-height: 44px/', $html, $berkas);

            // Halaman mandiri memakai pengaman tata letak & tautan lompat isi.
            $this->assertStringContainsString("@include('layouts.component._page_shell')", $html, $berkas);
            $this->assertStringContainsString("@include('layouts.component._skip_link')", $html, $berkas);
        }
    }

    public function test_lembar_mencatat_kapan_dan_oleh_siapa_dicetak(): void
    {
        foreach (['daily-sheet.blade.php', 'return-sheet.blade.php'] as $berkas) {
            $html = $this->lembar($berkas);

            // Format tanggal-jam mengikuti aturan aplikasi (d/m/Y H:i).
            $this->assertStringContainsString("now('Asia/Jakarta')->format('d/m/Y H:i')", $html, $berkas);
            $this->assertStringContainsString('WIB', $html, $berkas);
            $this->assertStringContainsString('auth()->user()', $html, $berkas);
            $this->assertStringContainsString('Dicetak', $html, $berkas);
        }
    }

    public function test_lembar_serah_terima_bernomor_dan_tanpa_bagian_kosong(): void
    {
        $html = $this->lembar('daily-sheet.blade.php');

        // Judul dokumen sama dengan judul halaman (dulu "Lembar harian").
        $this->assertStringContainsString('<title>Lembar serah terima · Berkah Kreatif</title>', $html);

        // Daftar bernomor: nomor dipakai saat menelepon unit.
        $this->assertStringContainsString('<ol class="units" role="list">', $html);
        $this->assertStringContainsString('class="unit__no" aria-hidden="true"', $html);

        // Bagian tanpa unit tidak dicetak; kalau dua-duanya kosong, ada penjelasan.
        $this->assertStringContainsString('@continue($items->isEmpty())', $html);
        $this->assertStringContainsString('Tidak ada unit terkonfirmasi untuk serah terima atau pengembalian pada tanggal ini.', $html);

        // Alamat tetap hanya muncul pada bagian yang tepat.
        $this->assertStringContainsString('Alamat: {{ $unit->delivery_address }}', $html);
        $this->assertStringContainsString('Alamat: {{ $unit->return_address }}', $html);
        $this->assertStringContainsString("@if(\$heading === 'Penerimaan')", $html);

        // Kertas serah terima butuh tanda tangan kedua pihak.
        $this->assertStringContainsString('Yang menyerahkan', $html);
        $this->assertStringContainsString('Yang menerima', $html);
    }

    public function test_lembar_pengembalian_terbaca_di_ponsel_dan_tetap_tabel_saat_dicetak(): void
    {
        $html = $this->lembar('return-sheet.blade.php');

        // Delapan kolom menjadi kartu berlabel di layar sempit.
        $this->assertSame(8, substr_count($html, 'data-label="'), 'Setiap sel butuh data-label untuk mode bertumpuk.');
        $ponsel = strpos($html, '@media (max-width: 640px)');
        $this->assertNotFalse($ponsel, 'Blok layar sempit hilang.');
        $blokPonsel = substr($html, $ponsel, 900);
        $this->assertStringContainsString('thead { display: none; }', $blokPonsel);
        $this->assertStringContainsString('tbody tr { display: grid;', $blokPonsel);
        $this->assertMatchesRegularExpression('/tbody td::before \{ content: attr\(data-label\)/s', $html);

        // Saat dicetak, kepala tabel kembali muncul di setiap halaman.
        $this->assertStringContainsString('thead { display: table-header-group; }', $html);
        $this->assertStringContainsString('tr { break-inside: avoid; }', $html);

        // Keterangan sekunder memakai kelas sendiri, bukan `.num` (kolom sempit).
        $this->assertStringContainsString('<span class="muted">unit #{{ $unit->id }}</span>', $html);
        $this->assertStringNotContainsString('class="num">unit #', $html);
        $this->assertStringContainsString('<span class="late">lewat</span>', $html);

        // Kolom isian tangan tetap ada, berikut hitungan lewat tanggal.
        $this->assertStringContainsString('>Kondisi<', $html);
        $this->assertStringContainsString('>Paraf<', $html);
        $this->assertStringContainsString('lewat tanggal kembali', $html);
        $this->assertStringContainsString('papan belum ditandai kembali', $html);
    }

    public function test_pratinjau_lembar_memakai_gaya_asli_dari_blade(): void
    {
        $serah = (string) File::get(base_path('docs/preview/lembar-serah-isi.html'));
        $kembali = (string) File::get(base_path('docs/preview/lembar-kembali-isi.html'));

        foreach ([$serah, $kembali] as $isi) {
            foreach (['{{', '@if', '@include', 'cdn.', 'jsdelivr'] as $terlarang) {
                $this->assertStringNotContainsString($terlarang, $isi, 'Pratinjau memuat sisa Blade/CDN: '.$terlarang);
            }
            // Gaya diambil langsung dari berkas Blade, bukan salinan.
            $this->assertStringContainsString('@page { margin: 14mm; }', $isi);
            $this->assertStringContainsString('print-color-adjust: exact', $isi);
            $this->assertStringContainsString('../../public/css/berkah-page-shell.css', $isi);
        }

        $this->assertStringContainsString('Lembar serah terima', $serah);
        $this->assertStringContainsString('unit__no', $serah);
        $this->assertStringContainsString('Lembar pengembalian', $kembali);
        $this->assertStringContainsString('data-label="Paraf"', $kembali);

        $wrapper = (string) File::get(base_path('docs/preview/lembar-cetak.html'));
        $this->assertSame(4, substr_count($wrapper, '<iframe'));
        $this->assertStringContainsString('lembar-serah-isi.html', $wrapper);
        $this->assertStringContainsString('lembar-kembali-isi.html', $wrapper);
    }
}
