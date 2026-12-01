<?php

namespace App\Http\Controllers;

use App\Models\RentalOrder;
use App\Models\RentalOrderUnit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class NotificationController extends Controller
{
    public function customerIndex()
    {
        $notifications = Auth::user()
            ->notifications()
            ->paginate(20);

        return view('roles.customer.notifications', compact('notifications'));
    }

    public function readAll()
    {
        Auth::user()->unreadNotifications()->update(['read_at' => now()]);

        return back()->with('success', 'Semua notifikasi ditandai telah dibaca.');
    }

    /**
     * Buka satu notifikasi: tandai dibaca lalu arahkan ke pesanan terkait.
     * Ini satu-satunya jalur "buka satu notifikasi"; tidak ada PATCH
     * terpisah karena tanda dibaca selalu menyertai tindakan membuka.
     *
     * Bila notifikasi membawa id unit, tujuannya unit itu langsung — satu
     * pesanan bisa berisi beberapa papan dan pelanggan/admin tetap harus
     * menggulir untuk menemukan papan yang berubah.
     */
    public function markAndRedirect(string $id)
    {
        $notif = Auth::user()->notifications()->findOrFail($id);
        $notif->markAsRead();

        $rentalOrderId = $notif->data['rental_order_id'] ?? null;
        $unitId = $notif->data['rental_order_unit_id'] ?? null;

        if ($rentalOrderId && Auth::user()->role === 'customer') {
            $rentalOrder = RentalOrder::where('customer_id', Auth::id())->findOrFail($rentalOrderId);
            $unit = $unitId ? $rentalOrder->units()->find($unitId) : null;
            if ($unit) return redirect()->route('rental.orders.unit', [$rentalOrder, $unit]);

            return redirect()->route('rental.orders.show', $rentalOrder);
        }
        if ($rentalOrderId && Auth::user()->role === 'admin') {
            $rentalOrder = RentalOrder::find($rentalOrderId);
            // Halaman detail admin memakai jangkar `#unit-<id>` per papan.
            if ($rentalOrder && $unitId && $rentalOrder->units()->whereKey($unitId)->exists()) {
                return redirect()->to(route('admin.rental.orders.show', $rentalOrder).'#unit-'.$unitId);
            }

            return redirect()->route('admin.rental.orders', $rentalOrder ? ['q' => $rentalOrder->reference] : []);
        }

        // Notifikasi lama (modul laundry) hanya membawa order_id; arahkan ke
        // halaman notifikasi peran masing-masing tanpa menebak detail.
        return redirect()->route(Auth::user()->role === 'admin' ? 'admin.notifications' : 'customer.notifications');
    }

    /**
     * Kotak masuk admin.
     *
     * Dua hal berbeda ditampilkan berdampingan, dan keduanya menjawab pertanyaan
     * yang berbeda pula:
     *
     *  - Antrian operasional: pesanan yang menunggu konfirmasi. Diurutkan dari
     *    yang PALING LAMA menunggu (bukan terbaru) — justru yang paling mudah
     *    terlupakan, dan itulah yang paling mendesak.
     *  - Notifikasi sistem: kabar pembayaran, pratinjau desain, dan perubahan
     *    pesanan. Disaring di server (status & kata kunci) karena daftarnya
     *    berhalaman; menyaring di peramban hanya menyaring dua puluh baris yang
     *    sedang tampil.
     */
    public function adminIndex(Request $request)
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(['belum', 'dibaca'])],
        ]);

        $pengguna = Auth::user();
        $kataKunci = trim((string) ($filters['q'] ?? ''));
        $status = $filters['status'] ?? null;

        $notifications = $pengguna->notifications()
            ->when($status === 'belum', fn ($query) => $query->whereNull('read_at'))
            ->when($status === 'dibaca', fn ($query) => $query->whereNotNull('read_at'))
            ->when($kataKunci !== '', function ($query) use ($kataKunci) {
                $pola = '%'.$kataKunci.'%';

                $query->where(function ($sub) use ($pola) {
                    $sub->where('data->title', 'like', $pola)
                        ->orWhere('data->message', 'like', $pola);
                });
            })
            ->paginate(20)
            ->withQueryString();

        // Dikelompokkan per tanggal WIB: kabar dibaca sebagai "hari apa", bukan
        // sebagai nomor urut.
        $perHari = $notifications->getCollection()->groupBy(
            fn ($notif) => $notif->created_at->copy()->timezone('Asia/Jakarta')->toDateString()
        );

        $hariIni = now('Asia/Jakarta');

        $ringkasan = [
            'total' => $pengguna->notifications()->count(),
            'belum' => $pengguna->unreadNotifications()->count(),
            'hariIni' => $pengguna->notifications()->whereDate('created_at', $hariIni->toDateString())->count(),
            'antrian' => RentalOrderUnit::where('status', 'pending')->count(),
            'antrianTertua' => RentalOrderUnit::where('status', 'pending')->min('created_at'),
        ];

        // Paling lama menunggu di atas, dibatasi enam baris: kartu ini pengingat,
        // bukan daftar kerja lengkap (tautannya menuju daftar pesanan).
        $notifikasiOperasional = RentalOrderUnit::with('order.customer')
            ->where('status', 'pending')
            ->orderBy('created_at')
            ->orderBy('id')
            ->take(6)
            ->get();

        $adaFilter = $kataKunci !== '' || $status !== null;

        return view('roles.admin.notifications', [
            'notifications' => $notifications,
            'perHari' => $perHari,
            'notifikasiOperasional' => $notifikasiOperasional,
            'ringkasan' => $ringkasan,
            'kataKunci' => $kataKunci,
            'statusTerpilih' => $status,
            'adaFilter' => $adaFilter,
        ]);
    }
}
