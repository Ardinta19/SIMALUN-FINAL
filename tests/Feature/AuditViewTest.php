<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Halaman jejak audit.
 *
 * Halaman ini dipakai saat sesuatu dipertanyakan ("siapa yang mengubah tarif
 * ini?"), jadi yang diuji bukan hanya "halamannya terbuka": kode aksi harus
 * punya kalimat Indonesia, catatan harus dikelompokkan per hari, rincian hanya
 * menampilkan kolom yang benar-benar berubah, dan penyaringnya harus tahan
 * terhadap masukan yang tidak masuk akal (tanggal terbalik, nilai mengarang).
 */
class AuditViewTest extends TestCase
{
    private function halaman(): string
    {
        return (string) File::get(resource_path('views/roles/admin/audit/index.blade.php'));
    }

    private function pengendali(): string
    {
        return (string) File::get(app_path('Http/Controllers/AuditLogController.php'));
    }

    private function label(): string
    {
        return (string) File::get(app_path('Support/AuditLabels.php'));
    }

    private function skripAdmin(): string
    {
        return (string) File::get(public_path('js/berkah-admin.js'));
    }

    private function gayaAdmin(): string
    {
        return (string) File::get(public_path('css/berkah-admin.css'));
    }

    private function muatLabel(): void
    {
        if (! class_exists(\App\Support\AuditLabels::class)) {
            require_once app_path('Support/AuditLabels.php');
        }
    }

    /** Nilai saringan divalidasi; daftar tidak boleh tiba-tiba penuh atau kosong. */
    public function test_penyaring_divalidasi_dan_tetap_di_server(): void
    {
        $pengendali = $this->pengendali();

        $this->assertStringContainsString("'q' => ['nullable', 'string', 'max:120']", $pengendali);
        $this->assertStringContainsString("'actor_id' => ['nullable', 'integer', 'min:1']", $pengendali);
        $this->assertStringContainsString("'action' => ['nullable', 'string', 'max:80']", $pengendali);
        $this->assertStringContainsString("'date_from' => ['nullable', 'date_format:Y-m-d']", $pengendali);
        $this->assertStringContainsString("'date_to' => ['nullable', 'date_format:Y-m-d']", $pengendali);

        $this->assertStringContainsString('paginate(30)', $pengendali);
        $this->assertStringContainsString('withQueryString()', $pengendali);
        $this->assertStringContainsString("->when(\$modul !== '', fn (\$query) => \$query->where('action', 'like', \$modul.'%'))", $pengendali);
        $this->assertStringContainsString("whereDate('created_at', '>=', \$dari)", $pengendali);
        $this->assertStringContainsString("whereDate('created_at', '<=', \$sampai)", $pengendali);

        // Pencarian menyentuh tiga kolom sekaligus: kode aksi, ringkasan, dan IP.
        $this->assertStringContainsString("->orWhere('summary', 'like', \$pola)", $pengendali);
        $this->assertStringContainsString("->orWhere('ip', 'like', \$pola)", $pengendali);

        $halaman = $this->halaman();
        $this->assertStringContainsString('method="GET"', $halaman);
        $this->assertStringContainsString('role="search"', $halaman);
        $this->assertStringContainsString('name="q"', $halaman);
        $this->assertStringContainsString('name="action"', $halaman);
        $this->assertStringContainsString('name="actor_id"', $halaman);
        $this->assertStringContainsString('name="date_from"', $halaman);
        $this->assertStringContainsString('name="date_to"', $halaman);
    }

    /** Tanggal terbalik ditukar dan diberi tahu, bukan menghasilkan daftar kosong. */
    public function test_rentang_tanggal_terbalik_ditukar_dengan_pemberitahuan(): void
    {
        $pengendali = $this->pengendali();
        $halaman = $this->halaman();

        $this->assertStringContainsString('$rentangDibalik = $dari !== null && $sampai !== null && $dari > $sampai;', $pengendali);
        $this->assertStringContainsString('[$dari, $sampai] = [$sampai, $dari];', $pengendali);
        $this->assertStringContainsString("'rentangDibalik' => \$rentangDibalik", $pengendali);

        $this->assertStringContainsString('@if($rentangDibalik)', $halaman);
        $this->assertStringContainsString('keduanya ditukar', $halaman);
        $this->assertStringContainsString('role="status"', $halaman);
    }

    /** Kode aksi diterjemahkan, tetapi tetap bisa dicari. */
    public function test_kode_aksi_punya_kalimat_indonesia_dan_tetap_tersedia(): void
    {
        $this->muatLabel();
        $kelas = \App\Support\AuditLabels::class;

        $this->assertSame('Mengubah status papan katalog', $kelas::label('rental.catalog.product.toggle'));
        $this->assertSame('Membuat voucher sewa', $kelas::label('rental.voucher.create'));
        $this->assertSame('Membuat entri buku kas', $kelas::label('cashbook.manual.create'));
        $this->assertSame('Mengubah universitas', $kelas::label('rental.university.update'));
        $this->assertSame('Menghapus item tambahan', $kelas::label('rental.addon.delete'));

        // Penyaring memakai modul, bukan seluruh prefiks "rental".
        $this->assertSame('rental.catalog', $kelas::modul('rental.catalog.package.update'));
        $this->assertSame('cashbook', $kelas::modul('cashbook.manual.delete'));
        $this->assertSame('Katalog papan', $kelas::labelModul('rental.catalog'));
        $this->assertSame('Buku kas', $kelas::labelModul('cashbook'));
        $this->assertSame('Universitas & tarif', $kelas::labelModul('rental.university'));

        // Aksi baru yang belum terdaftar tetap menjadi kalimat, bukan kode mentah.
        $belumTerdaftar = $kelas::label('rental.unknown.aksi');
        $this->assertStringNotContainsString('.', $belumTerdaftar);

        $halaman = $this->halaman();
        $this->assertStringContainsString('{{ $labelAksi($log->action) }}', $halaman);
        $this->assertStringContainsString('<code class="adm-log__code">{{ $log->action }}</code>', $halaman);
        $this->assertStringContainsString('App\Support\AuditLabels', $halaman);
    }

    /** Rincian hanya menampilkan kolom yang berubah, dengan nilai yang dibaca manusia. */
    public function test_rincian_hanya_menampilkan_kolom_yang_berubah(): void
    {
        $this->muatLabel();
        $kelas = \App\Support\AuditLabels::class;

        $this->assertSame('Rp 250.000', $kelas::nilai('amount', 250000));
        $this->assertSame('Rp 450.000', $kelas::nilai('base_price', '450000'));
        $this->assertSame('Nonaktif', $kelas::nilai('is_active', false));
        $this->assertSame('Aktif', $kelas::nilai('is_active', true));
        $this->assertSame('(kosong)', $kelas::nilai('name', null));
        $this->assertSame('22/11/2026', $kelas::nilai('entry_date', '2026-11-22'));
        $this->assertSame('Jumlah', $kelas::labelKolom('amount'));
        $this->assertSame('Harga dasar', $kelas::labelKolom('base_price'));
        $this->assertSame('Ongkos antar', $kelas::labelKolom('delivery_fee'));
        $this->assertSame('Status', $kelas::labelKolom('is_active'));

        $halaman = $this->halaman();
        $this->assertStringContainsString('$kolomBerubah = static function ($log): array', $halaman);
        $this->assertStringContainsString('if ($sebelum === $sesudah) {', $halaman);
        $this->assertStringContainsString('{{ $labelKolom($baris[\'kolom\']) }}', $halaman);
        $this->assertStringContainsString('{{ $labelNilai($baris[\'kolom\'], $baris[\'sebelum\']) }}', $halaman);
        $this->assertStringContainsString('tidak menyertakan rincian kolom', $halaman);
        $this->assertStringContainsString('<span class="bk-sr-only">menjadi</span>', $halaman);
        $this->assertStringContainsString('aria-hidden="true">→', $halaman);
    }

    /** Catatan dikelompokkan per hari WIB, dan hari ini ditandai. */
    public function test_catatan_dikelompokkan_per_hari_wib(): void
    {
        $pengendali = $this->pengendali();
        $halaman = $this->halaman();

        $this->assertStringContainsString("->groupBy(\n            fn (AuditLog \$log) => \$log->created_at->copy()->timezone('Asia/Jakarta')->toDateString()", $pengendali);
        $this->assertStringContainsString("'perHari' => \$perHari", $pengendali);

        $this->assertStringContainsString('@forelse($perHari as $tanggal => $catatan)', $halaman);
        $this->assertStringContainsString('adm-log__dayhead', $halaman);
        $this->assertStringContainsString("->locale('id')->translatedFormat('l, j F Y')", $halaman);
        $this->assertStringContainsString("\$tanggal === now('Asia/Jakarta')->toDateString()", $halaman);
        $this->assertStringContainsString('Hari ini', $halaman);

        // Waktu yang dibaca manusia tetap WIB dan tetap punya padanan ISO.
        $this->assertStringContainsString("timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB", $halaman);
        $this->assertStringContainsString('datetime="{{ $log->created_at->toIso8601String() }}"', $halaman);
    }

    /** Buka/tutup semua dan salin rincian bekerja tanpa memuat ulang halaman. */
    public function test_buka_semua_dan_salin_rincian_memakai_skrip_yang_sama(): void
    {
        $halaman = $this->halaman();
        $skrip = $this->skripAdmin();

        $this->assertStringContainsString('data-adm-audit-open="all"', $halaman);
        $this->assertStringContainsString('data-adm-audit-open="none"', $halaman);
        $this->assertStringContainsString('aria-pressed', $halaman);
        $this->assertStringContainsString('<details class="adm-log" data-adm-audit>', $halaman);
        $this->assertStringContainsString('data-adm-copy="audit-meta-{{ $log->id }}"', $halaman);

        $this->assertStringContainsString('function auditRows(scope)', $skrip);
        $this->assertStringContainsString('auditRows(area)', $skrip);
        $this->assertStringContainsString("[data-adm-audit-open]", $skrip);
        $this->assertStringContainsString('item.open = buka', $skrip);
        $this->assertStringContainsString("on(item, 'toggle'", $skrip);
        $this->assertStringContainsString("btn.setAttribute('aria-pressed'", $skrip);
    }

    /** Keadaan kosong dibedakan, dan kerangka admin tidak berubah. */
    public function test_keadaan_kosong_dan_kerangka_admin_tetap_utuh(): void
    {
        $halaman = $this->halaman();

        $this->assertStringContainsString('Tidak ada catatan yang cocok', $halaman);
        $this->assertStringContainsString('Belum ada catatan audit', $halaman);
        $this->assertStringContainsString('@if($adaFilter)', $halaman);
        $this->assertStringContainsString('Atur ulang filter', $halaman);

        // Kerangka panel yang dipakai tes lain.
        $this->assertStringContainsString("@extends('layouts.admin')", $halaman);
        $this->assertStringContainsString('class="adm-toolbar', $halaman);
        $this->assertStringContainsString('adm-toolbar__hint', $halaman);
        $this->assertStringContainsString('admin._filter_state', $halaman);
        $this->assertStringContainsString('->links()', $halaman);
        $this->assertStringNotContainsString('<!doctype', strtolower($halaman));
        $this->assertStringNotContainsString('adm-standalone', $halaman);
        $this->assertStringNotContainsString('_navbar_admin', $halaman);
    }

    /** Gaya dan pratinjau memakai penanda yang sama dengan halaman asli. */
    public function test_gaya_dan_pratinjau_memuat_penanda_yang_sama(): void
    {
        $gaya = $this->gayaAdmin();

        foreach (['.adm-log {', '.adm-log__sum {', '.adm-log__dot.is-warn {', '.adm-log__diff {',
            '.adm-log__meta {', '.adm-log__footer {', '.adm-chipbar--inline {'] as $aturan) {
            $this->assertStringContainsString($aturan, $gaya, 'Aturan gaya hilang: '.$aturan);
        }

        $this->assertStringContainsString('@media (prefers-reduced-motion: reduce)', $gaya);

        $pratinjau = (string) File::get(base_path('docs/preview/admin-audit-isi.html'));
        $kosong = (string) File::get(base_path('docs/preview/admin-audit-kosong-isi.html'));

        foreach (['data-adm-audit-open="all"', 'data-adm-audit', 'data-adm-copy',
            'adm-log__diffrow', 'adm-log__dayhead', 'adm-log__meta'] as $penanda) {
            $this->assertStringContainsString($penanda, $pratinjau, 'Pratinjau kehilangan '.$penanda);
        }

        $this->assertStringContainsString('Sabtu, 22 November 2026', $pratinjau);
        $this->assertStringContainsString('Belum ada catatan audit', $kosong);
    }
}
