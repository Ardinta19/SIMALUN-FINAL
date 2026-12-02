<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Antrean kerja di puncak daftar pesanan admin.
 *
 * Keluhan pemilik: "pil-pil itu membingungkan karena tidak ada judul atau
 * informasi awal untuk apa pil tersebut" dan "bagaimana agar pil otomatis ke
 * urutan paling atas sesuai langkah berikutnya, supaya tidak capek menggulir".
 *
 * Jawabannya bukan tabel baru: judul + kalimat penjelas + pil "Semua pesanan",
 * lalu pil yang masih berisi pekerjaan diletakkan lebih dulu dalam urutan alur
 * sehingga pil pertama selalu langkah berikutnya. Tes ini menjaga ketiga hal
 * itu tetap ada, dan menjaga bilah antrean tetap padat (bukan kaca) saat
 * menempel di bawah topbar.
 */
class AdminQueueHeaderTest extends TestCase
{
    private function daftar(): string
    {
        return (string) file_get_contents(resource_path('views/rental/admin.blade.php'));
    }

    private function css(): string
    {
        return (string) file_get_contents(public_path('css/berkah-admin.css'));
    }

    public function test_antrean_punya_judul_dan_kalimat_penjelas(): void
    {
        $daftar = $this->daftar();

        $this->assertStringContainsString('class="adm-queue__title"', $daftar);
        $this->assertStringContainsString('>Antrean kerja</h2>', $daftar);
        $this->assertStringContainsString('adm-queue__hint', $daftar);

        // Kalimatnya harus menerangkan arti angka, bukan sekadar mengulang judul.
        $this->assertStringContainsString('Angka di kanan tiap pil adalah jumlah unit yang menunggu', $daftar);

        // Label "sesuai alur" tetap ada: urutan pil masih mengikuti alur kerja.
        $this->assertStringContainsString('sesuai alur', $daftar);
    }

    public function test_ada_pil_semua_pesanan_sebagai_jalan_kembali(): void
    {
        $daftar = $this->daftar();

        $this->assertStringContainsString('>Semua pesanan</a>', $daftar);
        // Pil itu harus menuju daftar tanpa penyaring status.
        $this->assertStringContainsString("href=\"{{ route('admin.rental.orders') }}\"", $daftar);
        // Dan ditandai aktif hanya saat tidak ada penyaring status.
        $this->assertStringContainsString("\$activeStatus === '' ? 'is-active' : ''", $daftar);
    }

    public function test_pil_kosong_dipindah_ke_belakang_dan_langkah_berikutnya_ditandai(): void
    {
        $daftar = $this->daftar();

        $this->assertStringContainsString("\$antreanIsi = array_values(array_filter(\$antrean", $daftar);
        $this->assertStringContainsString("\$antreanKosong = array_values(array_filter(\$antrean", $daftar);
        $this->assertStringContainsString("count'] > 0", $daftar);

        // Pil pertama yang berisi pekerjaan diberi penanda "mulai di sini".
        $this->assertStringContainsString('adm-chip__next', $daftar);
        $this->assertStringContainsString('mulai di sini', $daftar);
        $this->assertStringContainsString("\$urutan === 0 ? 'is-next' : ''", $daftar);

        // Pil kosong tetap bisa diklik (bisa saja isinya nol saat ini saja).
        $this->assertStringContainsString('is-quiet', $daftar);
    }

    public function test_gaya_judul_dan_bilah_menempel_tanpa_kaca(): void
    {
        $css = $this->css();

        $this->assertStringContainsString('.adm-queue__title', $css);
        $this->assertStringContainsString('.adm-queue__hint', $css);
        $this->assertStringContainsString('.adm-queue__flow', $css);

        // Bilah antrean menempel di bawah topbar supaya tidak perlu menggulir
        // kembali ke atas untuk berpindah tahap.
        $this->assertStringContainsString('position: sticky', $css);
        $this->assertStringContainsString('top: calc(var(--adm-topbar) + 8px)', $css);

        // Tetapi tidak boleh memakai kaca: permukaan yang selalu terlihat dengan
        // `backdrop-filter` adalah penyebab panel admin terasa tersendat.
        $this->assertSame(1, preg_match('/\.adm-queue \.adm-chipbar--queue \{([^}]*)\}/', $css, $cocok));
        $this->assertStringNotContainsString('backdrop-filter', $cocok[1]);
        $this->assertStringContainsString('background:', $cocok[1]);

        // Tidak ada teks di bawah 12 px pada bagian ini.
        preg_match_all('/\.adm-queue[^{]*\{([^}]*)\}/', $css, $cocok);
        foreach ($cocok[1] as $isi) {
            if (preg_match('/font-size:\s*([\d.]+)px/', $isi, $ukuran)) {
                $this->assertGreaterThanOrEqual(12, (float) $ukuran[1], 'Teks antrean di bawah 12 px: '.$isi);
            }
        }
    }
}
