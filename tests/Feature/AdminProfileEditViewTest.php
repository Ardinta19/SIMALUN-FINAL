<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Halaman ubah profil admin.
 *
 * Tiga hal yang mudah rusak tanpa terlihat: isian nomor yang dibuka dalam
 * bentuk tersimpan ("81234567890") bukan bentuk yang diketik orang, batas
 * unggah foto yang berbeda antara teks bantuan dan validasi server, dan
 * perubahan yang belum disimpan tanpa penanda apa pun. Tes ini menjaga
 * ketiganya, plus pratinjau langsung dan daftar syarat kata sandi.
 */
class AdminProfileEditViewTest extends TestCase
{
    private function halaman(): string
    {
        return (string) File::get(resource_path('views/roles/admin/profile_edit.blade.php'));
    }

    private function pengendali(): string
    {
        return (string) File::get(app_path('Http/Controllers/ProfileController.php'));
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
        $this->assertStringContainsString('Ubah profil', $html);
        $this->assertStringContainsString('Berkah Kreatif', $html);
    }

    public function test_nama_id_isian_tidak_berubah(): void
    {
        $html = $this->halaman();

        foreach ([
            'id="avatar" name="avatar"',
            'id="name" name="name"',
            'id="email" name="email"',
            'id="phone" name="phone"',
            'id="current_password" name="current_password"',
            'id="password" name="password"',
            'id="password_confirmation" name="password_confirmation"',
        ] as $pasangan) {
            $this->assertStringContainsString($pasangan, $html, 'Isian hilang: '.$pasangan);
        }

        foreach (['Nama lengkap', 'Alamat email', 'Nomor WhatsApp',
                  'Kata sandi saat ini', 'Kata sandi baru', 'Ulangi kata sandi baru'] as $label) {
            $this->assertStringContainsString('>'.$label, $html, 'Label hilang: '.$label);
        }
    }

    public function test_nomor_whatsapp_wajib_dan_dibuka_dalam_bentuk_yang_dikenal(): void
    {
        $html = $this->halaman();
        $controller = $this->pengendali();

        // Server mewajibkan `phone`, jadi labelnya pun harus menyebut wajib.
        $this->assertStringContainsString('Nomor WhatsApp <span class="adm-req">(wajib)</span>', $html);
        $this->assertStringContainsString('required', $html);
        $this->assertStringContainsString("'phone' =>", $controller);
        $this->assertStringContainsString("'required',", $controller);

        // Isian dibuka lewat helper, bukan angka mentah kolom.
        $this->assertStringContainsString("\\App\\Support\\WhatsApp::display(\$user->phone)", $html);
        $this->assertStringContainsString("value=\"{{ \$oldText('phone', \$waIsi) }}\"", $html);
        $this->assertStringContainsString('Boleh diawali 0 atau +62', $html);
    }

    public function test_batas_unggah_foto_sama_dengan_validasi_server(): void
    {
        $html = $this->halaman();
        $controller = $this->pengendali();

        $this->assertStringContainsString('maksimal 2 MB', $html);
        $this->assertStringNotContainsString('maksimal 5 MB', $html);
        $this->assertStringContainsString("'max:2048'", $controller);
    }

    public function test_kata_sandi_yang_diperbarui_mendapat_kabar_di_halaman_ini(): void
    {
        $html = $this->halaman();

        $this->assertStringContainsString("session('status') === 'password-updated'", $html);
        $this->assertStringContainsString('Kata sandi diperbarui', $html);
        $this->assertStringContainsString("session('status') === 'profile-updated'", $html);
        $this->assertStringContainsString('role="status"', $html);
    }

    public function test_pratinjau_mengikuti_isian_dan_menyebut_belum_disimpan(): void
    {
        $html = $this->halaman();

        $this->assertStringContainsString('data-adm-preview-source="name"', $html);
        $this->assertStringContainsString('data-adm-preview-source="email"', $html);
        $this->assertStringContainsString('data-adm-preview-source="phone"', $html);
        $this->assertStringContainsString('data-adm-preview="name"', $html);
        $this->assertStringContainsString('data-adm-preview="email"', $html);
        $this->assertStringContainsString('data-adm-preview="phone"', $html);
        $this->assertStringContainsString('Belum disimpan', $html);
        $this->assertStringContainsString('Pratinjau mengikuti isian', $html);
    }

    public function test_kaki_formulir_menyebut_jumlah_perubahan_dan_bisa_dibatalkan(): void
    {
        $html = $this->halaman();

        $this->assertStringContainsString('class="adm-formfoot"', $html);
        $this->assertStringContainsString('data-adm-form-state aria-live="polite"', $html);
        $this->assertStringContainsString('Semua perubahan tersimpan.', $html);
        $this->assertStringContainsString('data-adm-undo hidden', $html);
        $this->assertStringContainsString('event.preventDefault()', $html);
        $this->assertStringContainsString("addEventListener('beforeunload'", $html);
        $this->assertStringContainsString('perubahan belum disimpan.', $html);
        $this->assertStringContainsString("classList.toggle('is-dirty'", $html);
    }

    public function test_daftar_syarat_kata_sandi_mencerminkan_aturan_server(): void
    {
        $html = $this->halaman();

        $this->assertStringContainsString('data-adm-pw-rule="length"', $html);
        $this->assertStringContainsString('data-adm-pw-rule="match"', $html);
        $this->assertStringContainsString('Minimal 8 karakter', $html);
        $this->assertStringContainsString('nilai.length >= 8', $html);
        $this->assertStringContainsString('data-adm-pw-state aria-live="polite"', $html);
        $this->assertStringContainsString('aria-describedby="{{ $descSandiBaru }}"', $html);
        $this->assertStringContainsString('data-adm-pw-toggle=', $html);
        $this->assertStringContainsString('aria-pressed="false" hidden', $html);
    }

    public function test_tidak_ada_atribut_ganda_dan_tidak_ada_teks_larik(): void
    {
        $html = $this->halaman();

        // Satu tag tidak boleh punya dua `aria-describedby` (peramban hanya
        // memakai yang pertama, jadi rujukan galat bisa diam-diam hilang).
        preg_match_all('/<input\b[^>]*>/s', $html, $input);
        foreach ($input[0] as $tag) {
            $this->assertTrue(
                substr_count($tag, 'aria-describedby') <= 1,
                'Ada atribut aria-describedby ganda: '.$tag
            );
        }

        $this->assertStringNotContainsString('Array.', $html);
        $this->assertStringNotContainsString('Array.isArray', $html);
        $this->assertStringNotContainsString('[[', $html);
    }

    public function test_kelas_baru_punya_aturan_gaya_dan_hormati_reduced_motion(): void
    {
        $css = $this->gayaAdmin();

        foreach (['adm-edit-split', 'adm-edit-aside', 'adm-avatar-edit', 'adm-formfoot',
                  'adm-formfoot__state', 'adm-pw', 'adm-pw__toggle', 'adm-pw-check',
                  'adm-pw-check__mark', 'adm-preview', 'adm-preview__name'] as $kelas) {
            $this->assertMatchesRegularExpression(
                '/\.'.preg_quote($kelas, '/').'(?![\w-])/',
                $css,
                'Kelas .'.$kelas.' belum punya aturan gaya.'
            );
        }

        $this->assertMatchesRegularExpression(
            '/@media \(prefers-reduced-motion: reduce\)\s*\{\s*\.adm-formfoot__state/s',
            $css,
            'Penanda perubahan harus berhenti beranimasi saat gerak dikurangi.'
        );
        $this->assertMatchesRegularExpression(
            '/@media \(max-width: 560px\)\s*\{\s*\.adm-formfoot\s*\{/s',
            $css,
            'Di ponsel kaki formulir harus ditata ulang.'
        );
        $this->assertMatchesRegularExpression(
            '/\.adm-formfoot \.adm-actions\s*\{[^}]*width: 100%/s',
            $css,
            'Di ponsel tombol kaki formulir harus memenuhi lebar.'
        );
        $this->assertMatchesRegularExpression(
            '/\.adm-app :where\(\.adm-content, \.adm-toolbar, \.adm-field-grid, \.adm-card, \.adm-stack\) > \*/',
            $css,
            'Aturan min-width untuk isian panjang hilang.'
        );
    }

    public function test_seluruh_variabel_gaya_blok_baru_terdefinisi(): void
    {
        $css = $this->gayaAdmin();
        $awal = strpos($css, '28. Ubah profil admin');

        $this->assertNotFalse($awal, 'Blok gaya ubah profil hilang.');
        preg_match_all('/var\((--adm-[a-z0-9-]+)\)/', substr($css, $awal), $pakai);

        foreach (array_unique($pakai[1]) as $nama) {
            $this->assertMatchesRegularExpression(
                '/'.preg_quote($nama, '/').'\s*:/',
                $css,
                'Variabel '.$nama.' dipakai tetapi tidak pernah didefinisikan.'
            );
        }
    }
}
