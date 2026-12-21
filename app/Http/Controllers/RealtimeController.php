<?php

namespace App\Http\Controllers;

use App\Models\RentalOrderUnit;
use App\Support\UnitPaymentState;
use App\Support\RentalWhatsApp;
use App\Support\UnitJourney;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Pembaruan tanpa muat ulang halaman.
 *
 *  Admin dan pelanggan sama-sama perlu tahu bahwa sesuatu berubah — bukti
 *  pembayaran masuk, desain diunggah, jadwal diajukan, status maju — tanpa
 *  menekan F5 atau berpindah halaman. Karena hosting produksi hanya PHP biasa
 *  (tanpa worker tetap, tanpa Redis), pilihannya jatuh pada **penjajakan
 *  berkala** dengan dua titik akhir JSON ringan:
 *
 *   - `notifications()`: angka belum dibaca + beberapa kabar terbaru. Satu
 *     kueri kecil, dipakai lonceng di semua halaman.
 *   - `unit()` / `adminUnit()`: sidik jari keadaan satu unit beserta potongan
 *     HTML yang boleh diganti. Peramban hanya mengganti bagian itu bila sidik
 *     jarinya berubah, jadi tidak ada halaman yang berkedip dan tidak ada
 *     formulir yang sedang diisi yang hilang.
 *
 *  Titik akhir ini **tidak** menandai apa pun sebagai dibaca: membaca daftar
 *  bukan tindakan, dan lonceng yang menghapus angkanya sendiri akan
 *  menyembunyikan kabar yang belum sempat dibuka.
 */
class RealtimeController extends Controller
{
    /** Jumlah kabar terbaru yang dibawa ke lonceng. */
    private const KABAR_TERBARU = 6;

    public function notifications(Request $request): JsonResponse
    {
        $pengguna = $request->user();

        $items = $pengguna->notifications()
            ->limit(self::KABAR_TERBARU)
            ->get()
            ->map(fn ($notif) => [
                'id' => $notif->id,
                'title' => is_scalar($notif->data['title'] ?? null) ? (string) $notif->data['title'] : 'Notifikasi',
                'message' => is_scalar($notif->data['message'] ?? null) ? (string) $notif->data['message'] : '',
                'at' => $notif->created_at->timezone('Asia/Jakarta')->diffForHumans(),
                'iso' => $notif->created_at->toIso8601String(),
                'unread' => $notif->read_at === null,
                'url' => route(
                    $pengguna->role === 'admin' ? 'admin.notifications.open' : 'customer.notifications.open',
                    $notif->id
                ),
                // Baris siap sisip: mark-up-nya satu sumber dengan halaman
                // daftar, jadi kabar baru tidak terlihat berbeda dari yang lama.
                'html' => view('layouts.component._realtime_item', [
                    'notif' => $notif,
                    'role' => $pengguna->role === 'admin' ? 'admin' : 'customer',
                ])->render(),
            ])
            ->values();

        return response()->json([
            'unread' => $pengguna->unreadNotifications()->count(),
            'items' => $items,
        ]);
    }

    /** Keadaan satu unit untuk pelanggan pemiliknya. */
    public function unit(Request $request, RentalOrderUnit $unit): JsonResponse
    {
        abort_unless($unit->order?->customer_id === $request->user()->id, 403);

        return response()->json($this->ringkas($unit));
    }

    /** Keadaan satu unit untuk admin. */
    public function adminUnit(Request $request, RentalOrderUnit $unit): JsonResponse
    {
        return response()->json($this->ringkas($unit, true));
    }

    /** @return array<string, mixed> */
    private function ringkas(RentalOrderUnit $unit, bool $admin = false): array
    {
        $relasi = [
            'order', 'previews', 'payments.refunds', 'payments.corrections',
            'transportQuoteEvents', 'cancellationEvents', 'progressEvents',
        ];
        if (\App\Models\RentalUnitScheduleRequest::tersedia()) {
            $relasi[] = 'scheduleRequests';
        }
        $unit->loadMissing($relasi);

        $order = $unit->order;
        $paymentSettings = \App\Models\RentalPaymentSetting::find(1);
        $bayar = UnitPaymentState::for($unit);
        $productRating = \Illuminate\Support\Facades\DB::table('rental_product_reviews')
            ->where('rental_order_unit_id', $unit->id)
            ->value('rating');
        $journey = UnitJourney::for($unit, $bayar, (bool) $productRating);

        $payload = [
            'version' => $this->versi($unit),
            // Admin membaca stepper lima tahap, pelanggan membaca blok langkah
            // berikutnya. Keduanya bagian yang sama-sama basi bila tidak
            // diperbarui, jadi keduanya dikirim.
            'journey' => $admin
                ? view('rental._unit_trail', ['unit' => $unit])->render()
                : view('rental._journey', [
                    'journey' => $journey,
                    'unit' => $unit,
                    'unitNumber' => $order?->units()->where('id', '<=', $unit->id)->count() ?? 1,
                    'order' => $order,
                    'waAdmin' => RentalWhatsApp::adminLink($order, $unit),
                ])->render(),
            'dates_html' => view('rental.unit._dates', ['unit' => $unit])->render(),
            'page_url' => $admin && $order
                ? route('admin.rental.orders.show', $order).'#unit-'.$unit->id
                : ($order ? route('rental.orders.unit', [$order, $unit]) : null),
            // Ringkasan untuk pembaca layar dan untuk memutuskan apakah perlu
            // menyapa pengguna: hanya bila kata kunci tahap berubah.
            'journey_key' => $journey['key'],
            'journey_label' => $journey['label'],
            'journey_actor' => $journey['actor'],
            'status' => $unit->status,
            'progress' => $unit->progress,
            'updated_at' => optional($unit->updated_at)->toIso8601String(),
        ];

        if (! $admin) {
            // Kedua potongan ini hanya berisi informasi pelanggan, tanpa form
            // admin; otorisasi pemilik sudah diperiksa di unit().
            $payload['progress_steps'] = view('rental._progress_steps', ['unit' => $unit])->render();
            $payload['progress_history'] = view('rental.progress', ['unit' => $unit, 'admin' => false])->render();
        }

        if ($admin) {
            // Panel tindakan admin dihitung ulang dari nol: tombol konfirmasi,
            // keputusan jadwal, dan tombol pengerjaan bisa muncul/hilang.
            $payload['next_step'] = view('rental.admin-next-step', ['unit' => $unit])->render();
        }

        // Tampilan juga dipengaruhi relasi lain, waktu, stok, dan nilai uang
        // yang tidak seluruhnya tercakup dalam versi unit. Sertakan isi yang
        // benar-benar akan dikirim supaya perubahan panel tidak luput hanya
        // karena baris unit dan hitungan relasi tidak berubah.
        $payload['version'] = hash('sha256', json_encode([
            $payload['version'],
            $payload['journey'],
            $payload['dates_html'],
            $payload['progress_steps'] ?? null,
            $payload['progress_history'] ?? null,
            $payload['next_step'] ?? null,
            $payload['journey_key'],
            $payload['journey_label'],
            $payload['journey_actor'],
        ], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));

        return $payload;
    }

    /**
     * Sidik jari keadaan unit.
     *
     * Sengaja dibuat dari nilai yang **terbaca pengguna** (status, tahap,
     * tanggal, jumlah bukti, pengajuan jadwal), bukan dari `updated_at` saja:
     * kolom itu juga berubah saat admin menyunting catatan yang tidak
     * ditampilkan, dan setiap perubahan seperti itu akan memicu penggantian
     * HTML yang tidak perlu.
     */
    private function versi(RentalOrderUnit $unit): string
    {
        $permintaan = \App\Models\RentalUnitScheduleRequest::tersedia()
            ? $unit->scheduleRequests->sortByDesc('id')->first()
            : null;
        $pratinjau = $unit->previews->sortByDesc('id')->first();
        $pembayaran = $unit->payments->sortByDesc('id')->first();

        return sha1(implode('|', [
            $unit->status,
            (string) $unit->progress,
            (string) $unit->status_before_cancel,
            optional($unit->starts_on)->toDateString(),
            optional($unit->event_on)->toDateString(),
            optional($unit->ends_on)->toDateString(),
            (string) $unit->payment_review_hold,
            (string) $unit->previews->count(),
            (string) $unit->payments->count(),
            (string) $unit->progressEvents->count(),
            (string) $unit->cancellationEvents->count(),
            (string) $unit->transportQuoteEvents->count(),
            // Nominal ongkos dan versinya: penawaran baru mengubah tagihan
            // pelanggan, jadi halaman yang terbuka harus ikut bergerak.
            (string) $unit->transport_quote,
            (string) $unit->transport_quote_version,
            (string) optional($unit->transport_approved_at)->getTimestamp(),
            (string) optional($unit->design_override_at)->getTimestamp(),
            (string) optional($unit->deposit_forfeited_at)->getTimestamp(),
            (string) optional($unit->payment_late_resumed_at)->getTimestamp(),
            (string) ($pratinjau?->status ?? ''),
            (string) ($pembayaran?->status ?? ''),
            (string) ($pembayaran?->amount ?? ''),
            $permintaan ? $permintaan->id.':'.$permintaan->status : '-',
            // `updated_at` ikut dihitung sebagai jaring pengaman: lebih baik
            // memperbarui satu blok tanpa perubahan besar daripada membiarkan
            // halaman menampilkan keadaan lama.
            (string) optional($unit->updated_at)->getTimestamp(),
        ]));
    }
}
