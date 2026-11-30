<?php

namespace Tests\Feature;

use App\Models\RentalCategory;
use App\Models\RentalOrder;
use App\Models\RentalProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Pengembalian berkelompok.
 *
 * Papan kembali berkelompok (satu pelanggan tiga papan, atau lima papan dari
 * satu acara), tetapi panel admin dulu hanya punya tombol per unit. Tes ini
 * menjaga dua hal sekaligus: aksi borongan benar-benar mengubah beberapa unit
 * dalam satu kiriman, dan ia TIDAK bisa dipakai untuk melompati urutan —
 * papan yang belum diserahkan harus tetap di tempatnya.
 */
class RentalBulkReturnTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $customer;

    private RentalOrder $order;

    private RentalProduct $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create();
        $this->admin->forceFill(['role' => 'admin'])->save();

        $this->customer = User::factory()->create();
        $this->customer->forceFill(['role' => 'customer'])->save();

        $kategori = RentalCategory::create(['name' => 'Wisuda']);
        $this->product = RentalProduct::create([
            'rental_category_id' => $kategori->id,
            'name' => 'Papan',
            'base_price' => 100,
            'price_unit' => 'day',
            'stock' => 5,
        ]);

        $this->order = RentalOrder::create([
            'reference' => (string) Str::uuid(),
            'customer_id' => $this->customer->id,
            'confirmation_deadline' => now()->addDay(),
        ]);
    }

    private function buatUnit(string $nama, string $progress): \App\Models\RentalOrderUnit
    {
        return $this->order->units()->create([
            'rental_product_id' => $this->product->id,
            'product_name' => $nama,
            'unit_price' => 100,
            'price_unit' => 'day',
            'rental_amount' => 100,
            'starts_on' => now()->subDays(3),
            'event_on' => now()->subDays(2),
            'ends_on' => now()->subDay(),
            'recipient_name' => 'Penerima',
            'greeting' => 'Selamat',
            'delivery_method' => 'pickup',
            'return_method' => 'dropoff',
            'status' => 'confirmed',
            'progress' => $progress,
        ]);
    }

    public function test_beberapa_unit_ditandai_kembali_dalam_satu_kiriman(): void
    {
        $satu = $this->buatUnit('Papan Mawar', 'handed_over');
        $dua = $this->buatUnit('Papan Melati', 'handed_over');
        $siap = $this->buatUnit('Papan Anggrek', 'ready');

        $this->actingAs($this->admin)
            ->post(route('admin.rental.return-many'), ['units' => [$satu->id, $dua->id, $siap->id]])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('returned', $satu->fresh()->progress);
        $this->assertSame('returned', $dua->fresh()->progress);
        // Yang belum diserahkan tidak ikut berubah — tidak ada jalan pintas.
        $this->assertSame('ready', $siap->fresh()->progress);
        $this->assertCount(1, $satu->progressEvents);
        $this->assertSame('returned', $satu->progressEvents->first()->progress);

        $pesan = (string) session('success');
        $this->assertStringContainsString('2 unit ditandai sudah kembali', $pesan);
        $this->assertStringContainsString('Papan Anggrek', $pesan, 'Unit yang dilewati harus disebut namanya.');
    }

    public function test_tidak_ada_yang_berubah_bila_semua_unit_belum_diserahkan(): void
    {
        $siap = $this->buatUnit('Papan Anggrek', 'ready');

        $this->actingAs($this->admin)
            ->post(route('admin.rental.return-many'), ['units' => [$siap->id]])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame('ready', $siap->fresh()->progress);
        $this->assertCount(0, $siap->progressEvents);
    }

    public function test_pilihan_kosong_ditolak_dengan_pesan_indonesia(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.rental.return-many'), ['units' => []])
            ->assertSessionHasErrors('units');

        $this->assertSame(
            'Pilih sedikitnya satu unit yang sudah diterima kembali.',
            session('errors')->first('units')
        );
    }

    public function test_pengembalian_borongan_hanya_untuk_admin(): void
    {
        $unit = $this->buatUnit('Papan Mawar', 'handed_over');

        $this->actingAs($this->customer)
            ->post(route('admin.rental.return-many'), ['units' => [$unit->id]])
            ->assertRedirect(route('customer.dashboard'));

        $this->assertSame('handed_over', $unit->fresh()->progress);
    }

    public function test_jadwal_menawarkan_panel_borongan_dan_lembar_cetaknya(): void
    {
        $unit = $this->buatUnit('Papan Mawar', 'handed_over');

        $this->actingAs($this->admin)
            ->get(route('admin.rental.schedule'))
            ->assertOk()
            ->assertSee('papan belum ditandai kembali')
            ->assertSee('Tandai pilihan kembali')
            ->assertSee(route('admin.rental.return-many'), false)
            ->assertSee(route('admin.rental.schedule.return-sheet'), false)
            ->assertSee($unit->product_name);
    }

    public function test_lembar_pengembalian_hanya_memuat_papan_yang_sudah_diserahkan(): void
    {
        $this->buatUnit('Papan Mawar', 'handed_over');
        $this->buatUnit('Papan Anggrek', 'ready');

        $this->actingAs($this->admin)
            ->get(route('admin.rental.schedule.return-sheet'))
            ->assertOk()
            ->assertSee('Lembar pengembalian')
            ->assertSee('Papan Mawar')
            ->assertDontSee('Papan Anggrek')
            // Kolom tangan untuk dipakai di lapangan.
            ->assertSee('Kondisi')
            ->assertSee('Paraf');
    }
}
