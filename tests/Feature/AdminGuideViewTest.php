<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Panduan admin.
 *
 * Halaman ini panjang dan isinya sudah benar — yang hilang hanya jalan
 * pintasnya. Tes ini menjaga agar isi itu tidak berkurang saat tampilannya
 * dirapikan, dan agar pencarian/daftar isi benar-benar bekerja di peramban:
 * semua butir ditandai, hasil saring diumumkan, dan jawaban yang cocok
 * langsung terbuka.
 */
class AdminGuideViewTest extends TestCase
{
    private function halaman(): string
    {
        return (string) File::get(resource_path('views/roles/admin/help.blade.php'));
    }

    private function gayaAdmin(): string
    {
        return (string) File::get(public_path('css/berkah-admin.css'));
    }

    public function test_memakai_shell_admin_dan_satu_judul(): void
    {
        $html = $this->halaman();

        $this->assertStringContainsString("@extends('layouts.admin')", $html);
        $this->assertStringNotContainsString('<!doctype', strtolower($html));
        $this->assertSame(1, substr_count($html, '<h1>'));
        $this->assertStringContainsString('Panduan admin', $html);
        $this->assertStringContainsString('Mode pengujian', $html);
    }

    public function test_isi_panduan_tetap_lengkap(): void
    {
        $html = $this->halaman();

        foreach ([
            'Rapikan katalog', 'Konfirmasi unit', 'Ongkos dan desain',
            'Verifikasi pembayaran', 'Catat serah terima',
            'Bagaimana mengatur QRIS dan WhatsApp?',
            'Kapan pemasukan dicatat?',
            'Bagaimana mencatat pengembalian?',
            'Apa yang dilakukan jika ada peninjauan manual?',
            'sampai H+1 pukul 12.00 WIB',
            'Lanjutkan dengan catatan',
            'Hasil cetak dan jadwal hanya mencerminkan keadaan saat halaman dibuka.',
        ] as $kalimat) {
            $this->assertStringContainsString($kalimat, $html, 'Isi panduan hilang: '.$kalimat);
        }

        // Lima langkah + empat tanya jawab + empat pengingat = 13 butir.
        $this->assertSame(3, substr_count($html, 'data-adm-guide-item>'), 'Tiga kelompok butir harus ditandai skrip.');
        $this->assertSame(2, substr_count($html, "'[data-adm-guide-item]'"), 'Dua tempat skrip membaca penanda butir.');
        $this->assertSame(9, substr_count($html, "'judul' =>"), 'Langkah + tanya jawab harus sembilan entri.');
        $this->assertMatchesRegularExpression('/\$ingat = \[(.*?)\];/s', $html);
        preg_match('/\$ingat = \[(.*?)\];/s', $html, $ingat);
        $this->assertSame(4, preg_match_all("/^\s*'/m", $ingat[1]), 'Pengingat harus empat butir.');
    }

    public function test_tautan_ke_halaman_kerja_tidak_hilang(): void
    {
        $html = $this->halaman();

        foreach ([
            'admin.catalog.index',
            'admin.rental.orders',
            'admin.rental.schedule',
            'admin.rental.payment-settings.edit',
            'admin.rental.cashbook.index',
        ] as $rute) {
            $this->assertStringContainsString("route('".$rute."'", $html, 'Tautan hilang: '.$rute);
        }

        // Halaman pesanan dibuka dengan saringan "menunggu konfirmasi".
        $this->assertStringContainsString("['status' => 'pending']", $html);
    }

    public function test_pencarian_menyaring_di_peramban_dan_mengumumkan_hasil(): void
    {
        $html = $this->halaman();

        $this->assertStringContainsString('data-adm-guide-search', $html);
        $this->assertStringContainsString('data-adm-guide-count aria-live="polite"', $html);
        $this->assertStringContainsString('data-adm-guide-empty', $html);
        $this->assertStringContainsString('butir cocok', $html);
        $this->assertStringContainsString("toLowerCase()", $html);
        $this->assertStringContainsString("event.key === 'Escape'", $html);
        $this->assertStringContainsString('langsung dibuka', $html);
        $this->assertStringContainsString('kosong.hidden = !(tampil === 0 && kata !== \'\')', $html);
    }

    public function test_buka_tutup_semua_jawaban_menjaga_keadaan_tombol(): void
    {
        $html = $this->halaman();

        $this->assertStringContainsString('data-adm-guide-toggle-all aria-pressed="false"', $html);
        $this->assertStringContainsString('Buka semua jawaban', $html);
        $this->assertStringContainsString('Tutup semua jawaban', $html);
        $this->assertStringContainsString("semua.setAttribute('aria-pressed'", $html);
    }

    public function test_daftar_isi_menandai_bagian_aktif_dan_aman_tanpa_observer(): void
    {
        $html = $this->halaman();

        $this->assertStringContainsString("'IntersectionObserver' in window", $html);
        $this->assertStringContainsString("classList.toggle('is-active'", $html);
        $this->assertStringContainsString('aria-label="Lompat ke bagian panduan"', $html);
        foreach (['#panduan-urutan', '#panduan-keuangan', '#panduan-pengingat'] as $anchor) {
            $this->assertStringContainsString('href="'.$anchor.'"', $html);
        }
    }

    public function test_perintah_penjadwal_bisa_disalin_dan_mulai_tersembunyi(): void
    {
        $html = $this->halaman();

        $this->assertStringContainsString('<code id="perintah-remind">php artisan rental:remind</code>', $html);
        $this->assertStringContainsString('data-adm-copy="perintah-remind" hidden', $html);

        // Penyalin hanya bekerja di konteks aman; tanpa JS tombolnya tidak
        // pernah muncul, jadi tidak ada tombol mati.
        $js = (string) File::get(public_path('js/berkah-admin.js'));
        $this->assertStringContainsString('window.isSecureContext', $js);
    }

    public function test_kelas_baru_punya_aturan_gaya_termasuk_layar_kecil_dan_cetak(): void
    {
        $css = $this->gayaAdmin();

        foreach (['adm-guide', 'adm-guide__side', 'adm-guide__nav', 'adm-guide__nav-title',
                  'adm-guide__search', 'adm-guide__links', 'adm-guide__num', 'adm-guide__count',
                  'adm-guide__body', 'adm-guide__section', 'adm-guide__item',
                  'adm-guide__cmd', 'adm-guide__empty'] as $kelas) {
            $this->assertMatchesRegularExpression(
                '/\.'.preg_quote($kelas, '/').'(?![\w-])/',
                $css,
                'Kelas .'.$kelas.' belum punya aturan gaya.'
            );
        }

        $this->assertMatchesRegularExpression(
            '/\.adm-guide__side\s*\{[^}]*position: sticky/s',
            $css,
            'Daftar isi harus menempel saat halaman digulir.'
        );
        $this->assertMatchesRegularExpression(
            '/@media \(max-width: 1000px\)\s*\{\s*\.adm-guide\s*\{/s',
            $css,
            'Daftar isi harus menjadi satu kolom di layar sempit.'
        );
        $this->assertMatchesRegularExpression(
            '/@media print\s*\{[^@]*?\.adm-guide__side\s*\{[^}]*display: none/s',
            $css,
            'Daftar isi harus disembunyikan saat dicetak.'
        );
        $this->assertMatchesRegularExpression(
            '/\.adm-app :is\(\.adm-guide__item, \.adm-guide__section\)\[hidden\]/s',
            $css,
            'Butir yang disaring harus benar-benar hilang.'
        );
        $this->assertMatchesRegularExpression(
            '/@media \(prefers-reduced-motion: reduce\)\s*\{\s*\.adm-guide__links a/s',
            $css,
            'Gerak daftar isi harus berhenti saat diminta.'
        );
    }

    public function test_tidak_ada_teks_larik_atau_placeholder_tersisa(): void
    {
        $html = $this->halaman();

        $this->assertStringNotContainsString('Array.', $html);
        $this->assertStringNotContainsString('[[', $html);
        // Placeholder hanya boleh hidup di dalam peta pengganti, lalu dicetak
        // lewat `{!! $hubungkan(...) !!}` — bukan sebagai teks mentah.
        foreach (['%katalog%', '%pending%', '%jadwal%', '%pengaturan%', '%kas%'] as $kunci) {
            $this->assertStringContainsString("'".$kunci."' =>", $html, 'Peta tautan hilang: '.$kunci);
        }
        $this->assertStringContainsString('{!! $hubungkan(', $html);
        $this->assertStringContainsString('strtr(', $html);
    }
}
