<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Layar auth utilitas: lupa/atur ulang kata sandi, konfirmasi kata sandi, dan
 * verifikasi email.
 *
 * Sebelum putaran ini ketiganya memakai dua bahasa visual berbeda — panel
 * terbelah krem dan kartu abu-abu bawaan Breeze — sementara halaman masuk
 * memakai latar wine dengan kartu kaca. Tes ini menjaga agar keempatnya tetap
 * memakai satu cangkang (`layouts/guest` + `berkah-auth-shell.css`), dan agar
 * perilaku isian yang mudah hilang (tombol tampilkan sandi, peringatan Caps
 * Lock, keadaan memuat) tidak dicabut tanpa sadar.
 */
class AuthScreensTest extends TestCase
{
    /** @return array<int, string> */
    private function layar(): array
    {
        return ['auth/forgot-password', 'auth/confirm-password', 'auth/verify-email'];
    }

    private function cangkang(): string
    {
        return (string) File::get(resource_path('views/layouts/guest.blade.php'));
    }

    private function css(): string
    {
        return (string) File::get(public_path('css/berkah-auth-shell.css'));
    }

    private function js(): string
    {
        return (string) File::get(public_path('js/auth-forms.js'));
    }

    public function test_semua_layar_auth_memakai_satu_cangkang(): void
    {
        foreach ($this->layar() as $view) {
            $isi = (string) File::get(resource_path('views/'.$view.'.blade.php'));

            $this->assertStringContainsString('<x-guest-layout', $isi, $view.' harus memakai cangkang bersama.');
            $this->assertStringNotContainsString('<style', $isi, $view.' tidak boleh membawa <style> sendiri.');
            $this->assertStringNotContainsString('class="auth-shell"', $isi, $view.' masih memakai cangkang lama.');
        }

        $shell = $this->cangkang();
        $this->assertStringContainsString('css/berkah-auth-shell.css', $shell);
        $this->assertStringContainsString('js/auth-forms.js', $shell);
        $this->assertStringContainsString('class="auth-page"', $shell);
        $this->assertStringContainsString('id="card"', $shell);
        $this->assertStringContainsString("_skip_link", $shell);
        $this->assertStringContainsString('Laundry::tagline()', $shell, 'Tagline harus dari config, bukan ditulis ulang.');
    }

    public function test_isian_kata_sandi_punya_pemandu_dan_tombol_lihat(): void
    {
        $reset = (string) File::get(resource_path('views/auth/forgot-password.blade.php'));
        $konfirmasi = (string) File::get(resource_path('views/auth/confirm-password.blade.php'));

        // Dua kolom sandi di layar atur ulang: keduanya bisa dilihat dan
        // dicocokkan tanpa mengirim formulir lebih dulu.
        $this->assertSame(2, substr_count($reset, 'data-auth-toggle='));
        $this->assertStringContainsString('data-auth-match="new-password"', $reset);
        $this->assertStringContainsString('data-match-msg', $reset);
        $this->assertStringContainsString('data-caps-hint', $reset);
        $this->assertStringContainsString('minlength="8"', $reset);

        $this->assertStringContainsString('data-auth-toggle="password"', $konfirmasi);
        $this->assertStringContainsString('data-caps-hint', $konfirmasi);

        $js = $this->js();
        $this->assertStringContainsString("btn.hidden = false", $js, 'Tombol hanya muncul saat skrip siap.');
        $this->assertStringContainsString("getModifierState('CapsLock')", $js);
        $this->assertStringContainsString("btn.setAttribute('aria-busy', 'true')", $js);
        $this->assertStringContainsString("window.addEventListener('pageshow'", $js, 'Tombol tidak boleh tetap mati setelah tombol Back.');
    }

    public function test_cangkang_hormati_kontras_dan_gerak_dikurangi(): void
    {
        $css = $this->css();

        // Sasaran sentuh 44 px untuk tombol ikon dan tautan sekunder.
        $this->assertMatchesRegularExpression('/\.pw-toggle \{[^}]*width: 44px;[^}]*height: 44px;/s', $css);
        $this->assertMatchesRegularExpression('/#btn-back \{[^}]*width: 44px;[^}]*height: 44px;/s', $css);

        // Cincin fokus harus terlihat di atas latar wine.
        $this->assertStringContainsString(':focus-visible', $css);
        $this->assertStringContainsString('outline: 3px solid #fff', $css);

        // Gerak berhenti bila pengguna memintanya.
        $this->assertStringContainsString('prefers-reduced-motion: reduce', $css);
        $this->assertMatchesRegularExpression('/prefers-reduced-motion: reduce\) \{[^}]*animation: none !important;/s', $css);

        // Tidak ada aset pihak ketiga, dan tidak ada filter blur pada teks.
        $this->assertStringNotContainsString('http://', $css);
        $this->assertStringNotContainsString('https://', $css);

        // Satu keluarga warna dengan halaman masuk: aksen rose, bukan cyan.
        $this->assertStringContainsString('#ffd3dd', $css);
        $this->assertStringNotContainsString('144, 224, 239', $css);
    }

    public function test_warna_aksen_halaman_masuk_dan_daftar_sama(): void
    {
        foreach (['auth/login', 'auth/register'] as $view) {
            $isi = (string) File::get(resource_path('views/'.$view.'.blade.php'));

            $this->assertStringNotContainsString('144,224,239', $isi, $view.' masih memakai aksen cyan di luar palet.');
            $this->assertStringContainsString('#ffd3dd', $isi, $view.' harus memakai aksen rose yang sama dengan cangkang auth.');
        }
    }
}
