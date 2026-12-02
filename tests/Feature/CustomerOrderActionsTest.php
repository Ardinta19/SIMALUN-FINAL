<?php

namespace Tests\Feature;

use App\Support\CustomerActions;
use Tests\TestCase;

/**
 * "Menunggu tindakanmu" dan keseragaman kartu di halaman pelanggan.
 *
 * Dua hal yang dijaga:
 *
 *  1. Daftar pesanan (`/sewa`) menyebut keadaan yang menunggu jawaban
 *     pelanggan — ongkos, desain, bukti bayar ditolak. Sebelumnya penanda itu
 *     hanya ada di beranda, jadi pelanggan harus membuka tiap pesanan untuk
 *     tahu ada pekerjaan atau tidak.
 *  2. Angkanya datang dari `withCount` di query (bukan memuat seluruh unit),
 *     sehingga halaman yang sama tidak menjadi lambat karenanya.
 *
 * Sejak T4 (docs/AUDIT-59.md §33) halaman unit juga memakai kerangka kartu
 * yang sama dengan halaman detail pesanan.
 */
class CustomerOrderActionsTest extends TestCase
{
    private function baca(string $relatif): string
    {
        return (string) file_get_contents(base_path($relatif));
    }

    public function test_ketiga_keadaan_punya_scope_di_model(): void
    {
        /*
         * Dibaca dari sumber, bukan `method_exists()`: kelas model menarik
         * Eloquent, sedangkan pemeriksa ini harus bisa jalan tanpa `vendor/`.
         */
        $model = $this->baca('app/Models/RentalOrderUnit.php');

        $harapan = [
            'scopeAwaitingTransportApproval' => ['transport_quote', 'transport_approved_at'],
            'scopeAwaitingDesignReview' => ["previews", "where('status', 'pending')"],
            'scopeWithRejectedPayment' => ['payments', "where('status', 'rejected')"],
        ];

        foreach ($harapan as $scope => $syarat) {
            $this->assertStringContainsString('function '.$scope.'(', $model, 'Scope '.$scope.' hilang.');

            $awal = strpos($model, 'function '.$scope.'(');
            $badan = substr($model, $awal, 700);

            foreach ($syarat as $potongan) {
                $this->assertStringContainsString($potongan, $badan, $scope.' tidak memakai '.$potongan.'.');
            }
        }
    }

    public function test_daftar_pesanan_menghitung_keadaan_di_query(): void
    {
        $controller = $this->baca('app/Http/Controllers/RentalOrderController.php');

        $this->assertStringContainsString('CustomerActions::counts()', $controller);
        // Hitungan digabung ke withCount yang sudah ada, bukan query kedua.
        $this->assertSame(1, substr_count($controller, 'withCount('), 'Keadaan menunggu tindakan harus ikut withCount daftar.');
    }

    public function test_chip_dicetak_di_kartu_daftar_pesanan(): void
    {
        $view = $this->baca('resources/views/rental/index.blade.php');

        // Sejak putaran 56 kartu memakai `chip()`: satu chip per pesanan yang
        // menyebut SIAPA yang ditunggu, bukan daftar keadaan tanpa arah.
        $this->assertStringContainsString('CustomerActions::chip($order)', $view);
        $this->assertStringContainsString('class="bk-order-actions"', $view);
        $this->assertStringContainsString('$chipPesanan[\'vocabulary\']', $view);
        $this->assertStringContainsString("route('rental.orders.show', \$order)", $view);
        // Frasa lama tidak bertahan sebagai judul: kosakatanya kini milik
        // `UnitJourney` supaya daftar dan halaman unit tidak berbeda kata.
        $this->assertStringNotContainsString('Menunggu tindakanmu', $view);
    }

    public function test_label_dan_alias_tidak_bisa_berbeda(): void
    {
        $alias = array_keys(CustomerActions::counts());
        $label = array_keys(CustomerActions::CHIPS);

        // Setiap alias withCount harus punya label, dan sebaliknya.
        $this->assertSame(count($alias), count($label), 'Jumlah alias dan label chip berbeda.');

        foreach ($alias as $baris) {
            // "units as rejected_payment_count" → "rejected_payment_count"
            $nama = substr($baris, strpos($baris, ' as ') + 4);
            $this->assertArrayHasKey($nama, CustomerActions::CHIPS, 'Chip tanpa label: '.$nama);
        }
    }

    public function test_angka_nol_tidak_menghasilkan_chip(): void
    {
        $pesanan = (object) [
            'rejected_payment_count' => 0,
            'awaiting_transport_count' => 0,
            'awaiting_design_count' => 0,
        ];
        $this->assertSame([], CustomerActions::fromCounts($pesanan), 'Tidak ada yang menunggu, tidak ada chip.');

        $pesanan->awaiting_design_count = 2;
        $chip = CustomerActions::fromCounts($pesanan);

        $this->assertSame(1, count($chip));
        // Label berupa kalimat kerja: yang dibaca pelanggan adalah apa yang
        // harus ia lakukan, bukan nama keadaan di basis data.
        $this->assertSame('Tinjau desain', $chip[0]['label']);
        $this->assertSame(2, $chip[0]['jumlah']);
    }

    public function test_chip_menyebut_siapa_yang_ditunggu(): void
    {
        $pesanan = (object) [
            'rejected_payment_count' => 0,
            'awaiting_transport_count' => 0,
            'awaiting_design_count' => 0,
            'pending_units_count' => 1,
            'confirmed_units_count' => 0,
            'done_units_count' => 0,
            'cancelled_units_count' => 0,
            'units_count' => 1,
        ];

        $chip = CustomerActions::chip($pesanan);
        $this->assertSame('admin', $chip['actor']);
        $this->assertSame('Menunggu admin', $chip['vocabulary']);
        $this->assertSame('Konfirmasi unit', $chip['label']);

        // Ada yang bisa dikerjakan pelanggan: itu yang didahulukan.
        $pesanan->awaiting_design_count = 1;
        $chip = CustomerActions::chip($pesanan);
        $this->assertSame('customer', $chip['actor']);
        $this->assertSame('Menunggu kamu', $chip['vocabulary']);
        $this->assertSame('Tinjau desain', $chip['label']);

        // Semua papan sudah kembali: chip penutup, bukan chip tugas.
        $pesanan->awaiting_design_count = 0;
        $pesanan->pending_units_count = 0;
        $pesanan->confirmed_units_count = 1;
        $pesanan->done_units_count = 1;
        $chip = CustomerActions::chip($pesanan);
        $this->assertSame('none', $chip['actor']);
        $this->assertSame('Selesai', $chip['vocabulary']);

        // Belum ada bukti bayar sama sekali: itu tindakan pelanggan.
        $pesanan->awaiting_design_count = 0;
        $pesanan->unpaid_units_count = 1;
        $chip = CustomerActions::chip($pesanan);
        $this->assertSame('customer', $chip['actor']);
        $this->assertSame('Kirim bukti bayar', $chip['label']);

        // Terkonfirmasi tetapi chip tidak bisa membuktikan siapa yang ditunggu
        // (mungkin pelanggan belum mencicil): sebut "Sedang berjalan", jangan
        // menulis "Menunggu admin" yang bisa salah.
        $pesanan->unpaid_units_count = 0;
        $pesanan->pending_units_count = 0;
        $pesanan->confirmed_units_count = 1;
        $pesanan->done_units_count = 0;
        $chip = CustomerActions::chip($pesanan);
        $this->assertSame('none', $chip['actor']);
        $this->assertSame('Sedang berjalan', $chip['vocabulary']);

        // Tidak ada unit: tidak ada chip.
        $this->assertNull(CustomerActions::chip((object) []));
    }

    public function test_css_chip_dan_sasaran_sentuhnya_ada(): void
    {
        $css = $this->baca('public/css/berkah-experience.css');
        $theme = $this->baca('public/css/berkah-theme.css');

        $this->assertStringContainsString('.bk-order-actions {', $css);
        $this->assertStringContainsString('.bk-order-actions__list a {', $css);
        $this->assertStringContainsString('.bk-order-actions__list a:focus-visible {', $css);
        // Di layar sentuh chip ikut naik ke 44 px.
        $this->assertMatchesRegularExpression(
            '/@media \(pointer: coarse\) \{[^}]*\.bk-order-actions__list a[^{]*\{[^}]*min-height: var\(--bk-touch\);/s',
            $css
        );
        $this->assertStringContainsString('html[data-theme="dark"] :is(.bk-order-actions) {', $theme);
    }

    public function test_halaman_unit_memakai_kerangka_kartu_yang_sama(): void
    {
        $view = $this->baca('resources/views/rental/unit.blade.php');
        $css = $this->baca('public/css/berkah-experience.css');

        $this->assertStringContainsString('class="bk-order-detail"', $view);
        // Kerangka itulah yang menormalkan radius/padding kartu `.card`.
        $this->assertStringContainsString('.bk-order-detail .card {', $css);
        $this->assertStringContainsString('.bk-order-detail .card.body {', $css);
    }
}
