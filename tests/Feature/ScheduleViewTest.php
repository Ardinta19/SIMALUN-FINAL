<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Jadwal sewa: kalender indeks, panel pengembalian berkelompok, dan keadaan
 * kosong. Semua pemeriksaan statis — perilaku JS-nya diuji terpisah dengan
 * jsdom (9 pemeriksaan centang + 18 pemeriksaan pratinjau).
 */
class ScheduleViewTest extends TestCase
{
    private function berkasJadwal(): string
    {
        return (string) File::get(resource_path('views/rental/schedule.blade.php'));
    }

    private function css(): string
    {
        return (string) File::get(public_path('css/berkah-admin.css'));
    }

    private function js(): string
    {
        return (string) File::get(public_path('js/berkah-admin.js'));
    }

    public function test_kalender_indeks_menyusun_minggu_dari_senin(): void
    {
        $view = $this->berkasJadwal();

        $this->assertStringContainsString('<table class="adm-monthgrid"', $view);
        $this->assertStringContainsString('class="bk-sr-only">', $view);

        // Senin lebih dulu: offset = hari ISO - 1, dan ekor baris diisi null.
        $this->assertStringContainsString('array_fill(0, (int) $month->dayOfWeekIso - 1, null)', $view);
        $this->assertStringContainsString('array_pad($selKal, 7, null)', $view);

        foreach (['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'] as $hari) {
            $this->assertStringContainsString('>'.$hari.'</th>', $view, 'Kepala kolom hilang: '.$hari);
        }

        // Sel kosong di awal/akhir bulan tidak dibacakan pembaca layar.
        $this->assertStringContainsString('<td aria-hidden="true"></td>', $view);
    }

    public function test_hanya_tanggal_terisi_yang_menjadi_tautan(): void
    {
        $view = $this->berkasJadwal();

        // Tiga tingkat intensitas, bukan gradasi: isi sel menentukan kelasnya.
        $this->assertStringContainsString("'is-filled'.(\$jumlahSel >= 3 ? ' is-dense' : '')", $view);
        $this->assertStringContainsString("'is-empty'.(\$hariSel['date']->dayOfWeekIso >= 6 ? ' is-weekend' : '')", $view);

        // Hari ini: cincin di kalender, garis tepi di kartunya, dan tautan yang
        // benar-benar menunjuk ke id kartu hari ini (bukan #hari-<tanggal> yang
        // tidak pernah ada).
        $this->assertStringContainsString("\$tanggalSel === \$hariIni ? '#hari-ini' : '#hari-'.\$tanggalSel", $view);
        $this->assertStringContainsString('aria-current="date"', $view);
        $this->assertStringContainsString(
            "\$kelasKartu = 'adm-card adm-card--hover'.(\$tanggal === \$hariIni ? ' adm-card--today' : '');",
            $view
        );
        $this->assertStringContainsString('<section class="{{ $kelasKartu }}"', $view);

        $css = $this->css();
        $this->assertMatchesRegularExpression('/\.adm-monthgrid__cell\.is-dense \{ background: var\(--adm-solid\); border-color: var\(--adm-solid\); color: #fff; \}/', $css);
        $this->assertMatchesRegularExpression('/\.adm-monthgrid__cell\.is-today \{ outline: 2px solid var\(--adm-rose\); outline-offset: 1px; \}/', $css);
        $this->assertMatchesRegularExpression('/\.adm-card--today \{ border-left: 3px solid var\(--adm-rose\); \}/', $css);

        // Sasaran lompat dari kalender tidak boleh tertutup topbar lengket.
        $this->assertMatchesRegularExpression(
            '/\.adm-app \[id\^="hari-"\] \{ scroll-margin-top: calc\(env\(safe-area-inset-top, 0px\) \+ 72px\); \}/',
            $css
        );
    }

    public function test_navigasi_bulan_mengapit_judul(): void
    {
        $view = $this->berkasJadwal();

        $this->assertStringContainsString('adm-month-nav', $view);
        // Dua tautan bulan dengan label untuk pembaca layar, bukan sekadar "‹ ›".
        $this->assertStringContainsString('aria-label="Bulan sebelumnya"', $view);
        $this->assertStringContainsString('aria-label="Bulan berikutnya"', $view);
        $this->assertStringContainsString("array_merge(\$input, ['month' => \$prevMonth])", $view);
        $this->assertStringContainsString("array_merge(\$input, ['month' => \$nextMonth])", $view);

        $this->assertStringContainsString('.adm-month-nav { align-items: center; gap: 4px; }', $this->css());
        $this->assertStringContainsString('.adm-month-nav h2 { margin: 0; }', $this->css());
    }

    public function test_panel_pengembalian_berkelompok_bisa_dihitung_dan_dipulihkan(): void
    {
        $view = $this->berkasJadwal();
        $js = $this->js();
        $css = $this->css();

        $this->assertStringContainsString('adm-bulk-return', $view);
        $this->assertStringContainsString('data-adm-pick>', $view);
        // Tanpa JavaScript tabelnya harus tetap terbaca di ponsel.
        $this->assertMatchesRegularExpression('/<table class="adm-table adm-table--stack">\s*<caption class="adm-help">Papan yang sudah diserahkan/s', $view);
        $this->assertStringContainsString('data-label="Tanggal kembali"', $view);

        // Penghitung hidup + jalan kembali, keduanya tanpa menghilangkan
        // fungsi saat JS mati (angka awal dicetak server, tombol toggle `hidden`).
        $this->assertStringContainsString('aria-live="polite" data-adm-pick-count', $view);
        $this->assertStringContainsString('data-adm-pick-submit', $view);
        $this->assertStringContainsString('data-adm-pick-toggle hidden', $view);

        $this->assertStringContainsString('function pickLists(scope)', $js);
        $this->assertStringContainsString('pickLists(area);', $js);
        $this->assertStringContainsString("data-adm-pick-toggle", $js);

        $this->assertStringContainsString('.adm-pickbox input[type="checkbox"] { width: 20px; height: 20px; accent-color: var(--adm-wine); }', $css);
    }

    public function test_tanggal_kosong_diringkas_menjadi_rentang(): void
    {
        $view = $this->berkasJadwal();

        $this->assertStringContainsString('$rentangKosong', $view);
        // Berurutan = digabung; selisih lebih dari satu hari = rentang baru.
        $this->assertStringContainsString("=== \$akhirRentang->copy()->addDay()->toDateString()", $view);
        $this->assertStringContainsString('@foreach($rentangKosong as [$dariKosong, $sampaiKosong])', $view);
        // Daftar tanggal per hari sudah tidak dipakai lagi.
        $this->assertStringNotContainsString("@foreach(\$hariKosong as \$day)", $view);
    }

    public function test_pratinjau_jadwal_memakai_aset_asli_dan_empat_keadaan(): void
    {
        $isi = (string) File::get(base_path('docs/preview/admin-jadwal-isi.html'));

        $this->assertStringContainsString('../../public/css/berkah-admin.css', $isi);
        $this->assertStringContainsString('../../public/js/berkah-admin.js', $isi);
        foreach (['{{', '@php', 'cdn.', 'jsdelivr'] as $terlarang) {
            $this->assertStringNotContainsString($terlarang, $isi, 'Pratinjau memuat: '.$terlarang);
        }

        $this->assertStringContainsString('adm-monthgrid', $isi);
        $this->assertStringContainsString('is-dense', $isi);
        $this->assertStringContainsString('id="hari-ini"', $isi);
        $this->assertStringContainsString('data-adm-pick-count', $isi);

        $kosong = (string) File::get(base_path('docs/preview/admin-jadwal-kosong-isi.html'));
        $this->assertStringContainsString('Belum ada unit di', $kosong);
        $this->assertStringNotContainsString('adm-monthgrid', $kosong);

        $wrapper = (string) File::get(base_path('docs/preview/admin-jadwal.html'));
        $this->assertSame(4, substr_count($wrapper, '<iframe'));
        $this->assertStringContainsString('admin-jadwal-isi.html?dark=1', $wrapper);
        $this->assertStringContainsString('admin-jadwal-kosong-isi.html', $wrapper);
    }
}
