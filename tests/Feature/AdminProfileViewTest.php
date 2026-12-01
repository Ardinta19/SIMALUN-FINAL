<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Profil admin.
 *
 * Halaman ini dulu menampilkan dua kartu bertumpuk ditambah satu kotak
 * peringatan berisi kalimat umum. Sekarang isinya tiga lapis yang bisa
 * diperiksa: identitas + fakta akun, tiga angka yang benar-benar dihitung,
 * dan pintasan harian berupa daftar bergaris. Tes ini menjaga agar
 * (a) angka tidak pernah ditulis tangan, (b) tidak ada kalimat pengisi
 * kembali, dan (c) setiap kelas baru punya aturan gaya.
 */
class AdminProfileViewTest extends TestCase
{
    private function halaman(): string
    {
        return (string) File::get(resource_path('views/roles/admin/profile.blade.php'));
    }

    private function pengendali(): string
    {
        return (string) File::get(app_path('Http/Controllers/ProfileController.php'));
    }

    private function gayaAdmin(): string
    {
        return (string) File::get(public_path('css/berkah-admin.css'));
    }

    public function test_halaman_memakai_shell_admin_dan_satu_judul(): void
    {
        $html = $this->halaman();

        $this->assertStringContainsString("@extends('layouts.admin')", $html);
        $this->assertStringNotContainsString('<!doctype', strtolower($html));
        $this->assertStringContainsString('adm-page-head', $html);
        $this->assertSame(1, substr_count($html, '<h1>'));
        $this->assertStringContainsString('Akun administrator', $html);
        $this->assertStringContainsString('Ubah profil</a>', $html);
    }

    public function test_fakta_akun_memuat_email_whatsapp_dan_tanggal_wib(): void
    {
        $html = $this->halaman();

        $this->assertStringContainsString('class="adm-facts"', $html);
        foreach (['Email', 'WhatsApp', 'Bergabung', 'Terakhir diubah'] as $label) {
            $this->assertStringContainsString('<dt>'.$label.'</dt>', $html);
        }
        $this->assertStringContainsString("->timezone('Asia/Jakarta')", $html);
        $this->assertStringContainsString('>WIB<', $html);
        $this->assertStringContainsString("\\App\\Support\\WhatsApp::display(\$user->phone)", $html);
        $this->assertStringContainsString('$adminPhone'." !== '' ? ".'$adminPhone'." : 'Belum diisi'", $html);
        $this->assertStringContainsString("'d M Y · H:i'", $html);
    }

    public function test_tiga_angka_diambil_dari_data_dan_menaut_ke_halamannya(): void
    {
        $html = $this->halaman();
        $controller = $this->pengendali();

        $this->assertStringContainsString('{{ $rentalPending }}', $html);
        $this->assertStringContainsString('{{ $rentalActive }}', $html);
        $this->assertStringContainsString('{{ $adminUnread }}', $html);
        $this->assertSame(3, substr_count($html, 'class="adm-stat"'));

        foreach (['admin.rental.orders', 'admin.rental.schedule', 'admin.notifications'] as $rute) {
            $this->assertStringContainsString("route('".$rute."')", $html);
        }

        $this->assertStringContainsString("'rentalPending' =>", $controller);
        $this->assertStringContainsString("'rentalActive' =>", $controller);
    }

    public function test_pintasan_berisi_delapan_menu_termasuk_panduan(): void
    {
        $html = $this->halaman();

        $this->assertSame(8, preg_match_all("/'label' =>/", $html), 'Pintasan harus delapan baris.');
        $this->assertStringContainsString('<ul class="adm-links">', $html);
        $this->assertStringContainsString("['route' => 'admin.help'", $html);
        $this->assertStringContainsString("['route' => 'profile.edit'", $html);
        $this->assertStringContainsString('class="adm-links"', $html);
        $this->assertStringContainsString('class="adm-links__row"', $html);
        $this->assertStringNotContainsString('adm-card--hover adm-shortcut', $html);
        $this->assertStringNotContainsString('Pintasan operasional', $html);
    }

    public function test_kalimat_pengisi_dan_kotak_peringatan_umum_dihapus(): void
    {
        $html = $this->halaman();

        $this->assertStringNotContainsString('Optimalkan operasi', $html);
        $this->assertStringNotContainsString('Cek performa usaha', $html);
        $this->assertStringNotContainsString('adm-note--warn', $html);
    }

    public function test_kartu_keamanan_menampilkan_status_email_yang_nyata(): void
    {
        $html = $this->halaman();

        $this->assertStringContainsString('Keamanan akun', $html);
        $this->assertStringContainsString('@if($user->email_verified_at)', $html);
        $this->assertStringContainsString('Terverifikasi', $html);
        $this->assertStringContainsString('Belum diverifikasi', $html);
        $this->assertStringContainsString("route('profile.edit')", $html);
        $this->assertStringContainsString('Ganti kata sandi', $html);
    }

    public function test_keluar_tetap_lewat_modal_konfirmasi(): void
    {
        $html = $this->halaman();

        $this->assertStringContainsString('id="form-logout"', $html);
        $this->assertStringContainsString("route('logout')", $html);
        $this->assertStringContainsString('window.showConfirmModal({', $html);
        $this->assertStringContainsString('Ya, keluar', $html);
        $this->assertStringContainsString('data-adm-logout', $html);
    }

    public function test_setiap_kelas_baru_punya_aturan_gaya_dan_hormati_reduced_motion(): void
    {
        $css = $this->gayaAdmin();

        foreach (['adm-profile-lead', 'adm-profile-lead__person', 'adm-facts',
                  'adm-profile-split', 'adm-links', 'adm-links__row'] as $kelas) {
            $this->assertMatchesRegularExpression(
                '/\.'.preg_quote($kelas, '/').'(?![\w-])/',
                $css,
                'Kelas .'.$kelas.' belum punya aturan gaya.'
            );
        }

        $this->assertMatchesRegularExpression(
            '/\.adm-links__row\s*\{[^}]*min-height:\s*var\(--adm-touch\)/s',
            $css,
            'Baris pintasan harus setinggi sasaran sentuh 44 px.'
        );
        $this->assertMatchesRegularExpression(
            '/\.adm-links__row:hover \.adm-push-icon\s*\{[^}]*translateX\(3px\)/s',
            $css,
            'Panah pintasan belum bergeser saat baris ditunjuk.'
        );
        $this->assertMatchesRegularExpression(
            '/@media \(prefers-reduced-motion: reduce\)\s*\{[^}]*\.adm-links__row/s',
            $css,
            'Gerak pintasan harus berhenti saat pengguna meminta gerak dikurangi.'
        );
        $this->assertMatchesRegularExpression(
            '/html\[data-theme="dark"\] \.adm-app \.adm-links__row:hover\s*\{[^}]*var\(--adm-surface-2\)/s',
            $css,
            'Sorotan baris pintasan di tema gelap harus memakai permukaan gelap.'
        );
    }

    public function test_seluruh_variabel_gaya_yang_dipakai_blok_profil_terdefinisi(): void
    {
        $css = $this->gayaAdmin();

        $awal = strpos($css, '27. Profil admin');
        $this->assertNotFalse($awal, 'Blok gaya profil hilang.');
        $blok = substr($css, $awal);

        preg_match_all('/var\((--adm-[a-z0-9-]+)\)/', $blok, $pakai);
        foreach (array_unique($pakai[1]) as $nama) {
            $this->assertMatchesRegularExpression(
                '/'.preg_quote($nama, '/').'\s*:/',
                $css,
                'Variabel '.$nama.' dipakai tetapi tidak pernah didefinisikan.'
            );
        }
    }
}
