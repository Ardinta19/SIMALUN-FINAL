<?php

namespace Tests\Feature;

use App\Models\RentalCategory;
use App\Models\RentalOrder;
use App\Models\RentalOrderUnit;
use App\Models\RentalProduct;
use App\Models\RentalUnitScheduleRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Alur ubah jadwal (§7.3) dari ujung ke ujung.
 *
 * Yang dijaga: pengajuan **tidak** memindahkan tanggal, persetujuan
 * memindahkan hanya tiga kolom tanggal (nomor pesanan, DP, dan status tetap),
 * penolakan wajib beralasan, dan penarikan hanya oleh pemiliknya. Kelas ini
 * butuh basis data; pemeriksaan sumbernya ada di
 * `ChangeScheduleAndRealtimeTest`.
 */
class ChangeScheduleFlowTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0:User,1:User,2:RentalOrderUnit} */
    private function konteks(): array
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $customer = User::factory()->create(['role' => 'customer']);
        $category = RentalCategory::firstOrCreate(['name' => 'Wisuda']);
        $product = RentalProduct::create([
            'rental_category_id' => $category->id, 'name' => 'Papan',
            'base_price' => 100, 'price_unit' => 'day', 'stock' => 2,
        ]);
        $order = RentalOrder::create([
            'reference' => (string) Str::uuid(), 'customer_id' => $customer->id,
            'confirmation_deadline' => now()->addDay(),
        ]);

        $mulai = now('Asia/Jakarta')->addDays(20)->toDateString();
        $unit = $order->units()->create([
            'rental_product_id' => $product->id, 'product_name' => 'Papan', 'unit_price' => 100,
            'price_unit' => 'day', 'rental_amount' => 200,
            'starts_on' => $mulai,
            'event_on' => now('Asia/Jakarta')->addDays(21)->toDateString(),
            'ends_on' => now('Asia/Jakarta')->addDays(22)->toDateString(),
            'recipient_name' => 'Penerima', 'greeting' => 'Selamat',
            'delivery_method' => 'pickup', 'return_method' => 'dropoff',
            'status' => 'confirmed', 'progress' => 'waiting',
        ]);

        return [$admin, $customer, $unit];
    }

    /** @return array{starts_on:string, event_on:string, ends_on:string} */
    private function jadwalBaru(int $geser = 0): array
    {
        return [
            'starts_on' => now('Asia/Jakarta')->addDays(40 + $geser)->toDateString(),
            'event_on' => now('Asia/Jakarta')->addDays(41 + $geser)->toDateString(),
            'ends_on' => now('Asia/Jakarta')->addDays(42 + $geser)->toDateString(),
        ];
    }

    public function test_pengajuan_tidak_memindahkan_tanggal_unit(): void
    {
        [$admin, $customer, $unit] = $this->konteks();
        $sebelum = [$unit->starts_on->toDateString(), $unit->event_on->toDateString(), $unit->ends_on->toDateString()];

        $this->actingAs($customer)
            ->post(route('rental.schedule.request', $unit), $this->jadwalBaru() + ['reason' => 'Acara dimajukan'])
            ->assertSessionHasNoErrors();

        $unit->refresh();
        $this->assertSame($sebelum, [$unit->starts_on->toDateString(), $unit->event_on->toDateString(), $unit->ends_on->toDateString()]);
        $this->assertSame('confirmed', $unit->status);
        $this->assertSame(200, (int) $unit->rental_amount);
        $this->assertSame(1, $unit->scheduleRequests()->count());
        $this->assertSame(RentalUnitScheduleRequest::PENDING, $unit->scheduleRequests()->first()->status);
    }

    public function test_tanggal_sama_dan_pengajuan_ganda_ditolak(): void
    {
        [, $customer, $unit] = $this->konteks();

        $this->actingAs($customer)->post(route('rental.schedule.request', $unit), [
            'starts_on' => $unit->starts_on->toDateString(),
            'event_on' => $unit->event_on->toDateString(),
            'ends_on' => $unit->ends_on->toDateString(),
            'reason' => 'Tidak berubah',
        ])->assertSessionHasErrors('starts_on');

        $this->actingAs($customer)
            ->post(route('rental.schedule.request', $unit), $this->jadwalBaru() + ['reason' => 'Pertama'])
            ->assertSessionHasNoErrors();

        // Satu unit hanya boleh punya satu pengajuan menunggu: dua tombol
        // setuju untuk tanggal berbeda akan membingungkan admin.
        $this->actingAs($customer)
            ->post(route('rental.schedule.request', $unit), $this->jadwalBaru(5) + ['reason' => 'Kedua'])
            ->assertSessionHasErrors('jadwal');

        $this->assertSame(1, $unit->scheduleRequests()->count());
    }

    public function test_acara_harus_berada_di_dalam_rentang(): void
    {
        [, $customer, $unit] = $this->konteks();
        $baru = $this->jadwalBaru();

        $this->actingAs($customer)->post(route('rental.schedule.request', $unit), [
            'starts_on' => $baru['starts_on'],
            'event_on' => $baru['ends_on'],
            'ends_on' => $baru['event_on'],   // acara melewati tanggal kembali
            'reason' => 'Salah isi',
        ])->assertSessionHasErrors('event_on');
    }

    public function test_admin_menyetujui_memindahkan_tanggal_dan_mencatat_riwayat(): void
    {
        [$admin, $customer, $unit] = $this->konteks();

        $baru = $this->jadwalBaru();
        $this->actingAs($customer)
            ->post(route('rental.schedule.request', $unit), $baru + ['reason' => 'Acara dimajukan'])
            ->assertSessionHasNoErrors();

        $permintaan = $unit->scheduleRequests()->first();

        $this->actingAs($admin)
            ->post(route('admin.rental.schedule.approve', $permintaan), ['note' => 'Tanggal tersedia'])
            ->assertSessionHasNoErrors();

        $unit->refresh();
        $this->assertSame($baru['starts_on'], $unit->starts_on->toDateString());
        $this->assertSame($baru['event_on'], $unit->event_on->toDateString());
        $this->assertSame($baru['ends_on'], $unit->ends_on->toDateString());

        // Yang tidak boleh berubah ikut diperiksa: DP hangus bukan pilihan.
        $this->assertSame('confirmed', $unit->status);
        $this->assertSame(200, (int) $unit->rental_amount);

        $permintaan->refresh();
        $this->assertSame(RentalUnitScheduleRequest::APPROVED, $permintaan->status);
        $this->assertSame($admin->id, (int) $permintaan->decided_by);
        $this->assertNotNull($permintaan->decided_at);

        $catatan = $unit->progressEvents()->latest('id')->value('note');
        $this->assertStringContainsString('Jadwal diubah dari', (string) $catatan);
        $this->assertStringContainsString('Catatan admin: Tanggal tersedia', (string) $catatan);
    }

    public function test_penolakan_wajib_beralasan_dan_tidak_mengubah_tanggal(): void
    {
        [$admin, $customer, $unit] = $this->konteks();
        $sebelum = $unit->starts_on->toDateString();

        $this->actingAs($customer)
            ->post(route('rental.schedule.request', $unit), $this->jadwalBaru() + ['reason' => 'Acara dimajukan'])
            ->assertSessionHasNoErrors();

        $permintaan = $unit->scheduleRequests()->first();

        $this->actingAs($admin)
            ->post(route('admin.rental.schedule.reject', $permintaan), ['note' => ''])
            ->assertSessionHasErrors('note');

        $this->actingAs($admin)
            ->post(route('admin.rental.schedule.reject', $permintaan), ['note' => 'Tanggal itu sudah terpakai'])
            ->assertSessionHasNoErrors();

        $this->assertSame($sebelum, $unit->fresh()->starts_on->toDateString());
        $this->assertSame(RentalUnitScheduleRequest::REJECTED, $permintaan->fresh()->status);
        $this->assertSame('Tanggal itu sudah terpakai', $permintaan->fresh()->decision_note);
        // Pengajuan yang ditolak tidak lagi menahan pengajuan baru.
        $this->assertNull($unit->fresh()->pendingScheduleRequest());
    }

    public function test_pelanggan_bisa_menarik_pengajuannya_sendiri(): void
    {
        [, $customer, $unit] = $this->konteks();
        $lain = User::factory()->create(['role' => 'customer']);

        $this->actingAs($customer)
            ->post(route('rental.schedule.request', $unit), $this->jadwalBaru() + ['reason' => 'Acara dimajukan'])
            ->assertSessionHasNoErrors();

        $permintaan = $unit->scheduleRequests()->first();

        $this->actingAs($lain)
            ->post(route('rental.schedule.withdraw', $permintaan))
            ->assertForbidden();

        $this->actingAs($customer)
            ->post(route('rental.schedule.withdraw', $permintaan))
            ->assertSessionHasNoErrors();

        $this->assertSame(0, $unit->scheduleRequests()->count());
    }
}
