<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Kotak masuk admin.
 *
 * Halaman ini mencampur dua hal yang gampang tertukar: antrian yang harus
 * dikerjakan dan kabar yang perlu diketahui. Tes ini menjaga pemisahan itu —
 * urutan antrian (paling lama dulu), penyaring kabar yang dikerjakan server,
 * penanda belum dibaca, dan waktu yang selalu menyebut WIB sekaligus punya
 * padanan ISO untuk mesin.
 */
class NotificationViewTest extends TestCase
{
    private function halaman(): string
    {
        // Satu baris notifikasi dipakai bersama oleh halaman ini, halaman
        // pelanggan, dan penyisipan real-time: markup-nya tinggal di partial
        // `_realtime_item`, jadi pemeriksaan mencakup berkas itu juga.
        return (string) File::get(resource_path('views/roles/admin/notifications.blade.php'))
            ."\n".(string) File::get(resource_path('views/layouts/component/_realtime_item.blade.php'));
    }

    private function pengendali(): string
    {
        return (string) File::get(app_path('Http/Controllers/NotificationController.php'));
    }

    private function skripAdmin(): string
    {
        return (string) File::get(public_path('js/berkah-admin.js'));
    }

    private function gayaAdmin(): string
    {
        return (string) File::get(public_path('css/berkah-admin.css'));
    }

    /** Antrian dikerjakan dari yang paling lama menunggu, bukan yang terbaru. */
    public function test_antrian_diurutkan_dari_yang_paling_lama_menunggu(): void
    {
        $pengendali = $this->pengendali();
        $halaman = $this->halaman();

        $this->assertStringContainsString("RentalOrderUnit::with('order.customer')", $pengendali);
        $this->assertStringContainsString("->where('status', 'pending')", $pengendali);
        $this->assertStringContainsString("->orderBy('created_at')", $pengendali);
        $this->assertStringContainsString('->take(6)', $pengendali);
        $this->assertStringNotContainsString("->latest()->take(10)", $pengendali, 'Antrian tidak boleh kembali ke urutan terbaru.');

        $this->assertStringContainsString('Paling lama menunggu di atas.', $halaman);
        $this->assertStringContainsString('$lama($order->created_at)', $halaman);
        $this->assertStringContainsString('diffInHours(now()) >= 48', $halaman);
        $this->assertStringContainsString('is-lama', $halaman);
        $this->assertStringContainsString("route('admin.rental.orders.show', \$order->order)", $halaman);
    }

    /** Penyaring kabar dikerjakan server (daftar berhalaman) dan divalidasi. */
    public function test_kabar_disaring_di_server_dan_divalidasi(): void
    {
        $pengendali = $this->pengendali();

        $this->assertStringContainsString("'q' => ['nullable', 'string', 'max:120']", $pengendali);
        $this->assertStringContainsString("'status' => ['nullable', Rule::in(['belum', 'dibaca'])]", $pengendali);
        $this->assertStringContainsString('paginate(20)', $pengendali);
        $this->assertStringContainsString('withQueryString()', $pengendali);
        $this->assertStringContainsString("->when(\$status === 'belum', fn (\$query) => \$query->whereNull('read_at'))", $pengendali);
        $this->assertStringContainsString("->when(\$status === 'dibaca', fn (\$query) => \$query->whereNotNull('read_at'))", $pengendali);
        $this->assertStringContainsString("'data->title'", $pengendali);
        $this->assertStringContainsString("'data->message'", $pengendali);
        $this->assertStringContainsString("'adaFilter' => \$adaFilter", $pengendali);

        $halaman = $this->halaman();
        $this->assertStringContainsString('method="GET"', $halaman);
        $this->assertStringContainsString('role="search"', $halaman);
        $this->assertStringContainsString('name="q"', $halaman);
        $this->assertStringContainsString('name="status"', $halaman);
        $this->assertStringContainsString('adm-toolbar__hint', $halaman);
        $this->assertStringContainsString('admin._filter_state', $halaman);
        $this->assertStringContainsString('role="status" aria-live="polite"', $halaman);
    }

    /** Kabar dikelompokkan per hari, dan yang belum dibaca ditandai. */
    public function test_kabar_dikelompokkan_per_hari_dan_menandai_yang_belum_dibaca(): void
    {
        $pengendali = $this->pengendali();
        $halaman = $this->halaman();

        $this->assertStringContainsString("timezone('Asia/Jakarta')->toDateString()", $pengendali);
        $this->assertStringContainsString("'perHari' => \$perHari", $pengendali);

        $this->assertStringContainsString('@forelse($perHari as $tanggal => $kabar)', $halaman);
        $this->assertStringContainsString('adm-notif__dayhead', $halaman);
        $this->assertStringContainsString("->locale('id')->translatedFormat('l, j F Y')", $halaman);
        $this->assertStringContainsString("\$kabar->whereNull('read_at')->count()", $halaman);
        $this->assertStringContainsString('belum dibaca</span>', $halaman);

        // Baris yang belum dibaca berbeda secara visual DAN untuk pembaca layar.
        $this->assertStringContainsString("is_null(\$notif->read_at)", $halaman);
        $this->assertStringContainsString("'is-unread'", $halaman);
        $this->assertStringContainsString('(belum dibaca)', $halaman);
        $this->assertStringContainsString('Belum dibaca</span>', $halaman);
    }

    /** Waktu selalu WIB, dan tetap punya padanan ISO untuk mesin. */
    public function test_waktu_menyebut_wib_dan_punya_padanan_iso(): void
    {
        $halaman = $this->halaman();

        $this->assertStringContainsString("->format('d/m H:i')", $halaman);
        $this->assertStringContainsString('WIB', $halaman);
        $this->assertStringContainsString('datetime="{{ $notif->created_at->toIso8601String() }}"', $halaman);
        $this->assertStringContainsString('adm-notif__ago', $halaman);
        $this->assertStringContainsString('lalu', $halaman);

        // Judul/pesan non-skalar tidak boleh tercetak sebagai larik.
        $this->assertStringContainsString("is_scalar(\$dataNotif['title'] ?? null)", $halaman);
        $this->assertStringContainsString("is_scalar(\$dataNotif['message'] ?? null)", $halaman);
    }

    /** Tindakan lama tidak hilang: tandai semua dibaca & buka satu kabar. */
    public function test_tindakan_lama_tetap_utuh(): void
    {
        $halaman = $this->halaman();

        $this->assertStringContainsString("route('admin.notifications.read-all')", $halaman);
        $this->assertStringContainsString('Tandai semua dibaca ({{ $belumDibaca }})', $halaman);
        $this->assertStringContainsString("@if(\$belumDibaca > 0)", $halaman);
        $this->assertStringContainsString("route('admin.notifications.open', \$notif->id)", $halaman);
        $this->assertStringContainsString('@csrf', $halaman);
        $this->assertStringContainsString('->links()', $halaman);
        $this->assertStringContainsString("route('admin.rental.orders', ['status' => 'pending'])", $halaman);
    }

    /** Keadaan kosong dibedakan untuk kedua daftar. */
    public function test_keadaan_kosong_dibedakan(): void
    {
        $halaman = $this->halaman();

        $this->assertStringContainsString('Tidak ada pesanan menunggu konfirmasi', $halaman);
        $this->assertStringContainsString('Tidak ada kabar yang cocok', $halaman);
        $this->assertStringContainsString('Belum ada notifikasi sistem', $halaman);
        $this->assertStringContainsString('@if($adaFilter)', $halaman);
        $this->assertStringContainsString('Atur ulang filter', $halaman);

        // Kerangka admin tetap sama dengan halaman lain.
        $this->assertStringContainsString("@extends('layouts.admin')", $halaman);
        $this->assertStringNotContainsString('<!doctype', strtolower($halaman));
        $this->assertStringNotContainsString('adm-standalone', $halaman);
        $this->assertStringNotContainsString('_navbar_admin', $halaman);
    }

    /** Gaya, skrip, dan pratinjau memuat penanda yang sama. */
    public function test_gaya_dan_pratinjau_memuat_penanda_yang_sama(): void
    {
        $gaya = $this->gayaAdmin();

        foreach (['.adm-antri__row {', '.adm-antri__wait {', '.adm-antri__wait.is-lama {',
            '.adm-notif__dayhead {', '.adm-notif__side {', '.adm-notif__ago {'] as $aturan) {
            $this->assertStringContainsString($aturan, $gaya, 'Aturan gaya hilang: '.$aturan);
        }
        $this->assertStringContainsString('-webkit-line-clamp: 3', $gaya);

        // Penyaring berlaku otomatis lewat skrip bersama yang sudah ada.
        $this->assertStringContainsString("form.setAttribute('data-adm-autofilter', 'on')", $this->skripAdmin());

        $pratinjau = (string) File::get(base_path('docs/preview/admin-notif-isi.html'));
        $kosong = (string) File::get(base_path('docs/preview/admin-notif-kosong-isi.html'));

        foreach (['adm-antri__row', 'adm-antri__wait', 'adm-notif__dayhead', 'adm-notif__ago',
            'adm-notif is-unread', 'adm-toolbar__hint', '>Buku kas</span>'] as $penanda) {
            $this->assertStringContainsString($penanda, $pratinjau, 'Pratinjau kehilangan '.$penanda);
        }

        $this->assertStringContainsString('Sabtu, 22 November 2026', $pratinjau);
        $this->assertStringContainsString('13:20 WIB', $pratinjau);
        $this->assertStringContainsString('Belum ada notifikasi sistem', $kosong);
        $this->assertStringContainsString('Tidak ada pesanan menunggu konfirmasi', $kosong);
    }
}
