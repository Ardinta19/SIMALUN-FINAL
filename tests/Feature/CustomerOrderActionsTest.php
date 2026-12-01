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

        $this->assertStringContainsString('CustomerActions::fromCounts($order)', $view);
        $this->assertStringContainsString('Menunggu tindakanmu', $view);
        $this->assertStringContainsString('class="bk-order-actions"', $view);
        $this->assertStringContainsString("route('rental.orders.show', \$order)", $view);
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
        $this->assertSame('Desain menunggu tinjauanmu', $chip[0]['label']);
        $this->assertSame(2, $chip[0]['jumlah']);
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
