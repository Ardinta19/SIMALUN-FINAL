<?php

namespace App\Http\Controllers;

use App\Models\RentalOrder;
use App\Models\RentalOrderUnit;
use App\Models\RentalProduct;
use App\Support\OrderAppreciation;
use App\Support\OrderRating;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RentalFeedbackController extends Controller
{
    public function productLike(Request $request, RentalProduct $product)
    {
        abort_unless($product->is_active && $product->category?->is_active, 404);
        $data = $request->validate(['liked' => ['required', 'in:0,1']]);
        DB::transaction(function () use ($request, $product) {
            $product = RentalProduct::lockForUpdate()->findOrFail($product->id);
            abort_unless($product->is_active && $product->category?->is_active, 404);
            $likes = DB::table('rental_product_likes')->where('rental_product_id', $product->id)->where('user_id', $request->user()->id);
            if ($request->boolean('liked')) {
                if (! $likes->exists()) DB::table('rental_product_likes')->insert(['rental_product_id' => $product->id, 'user_id' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]);
            } else $likes->delete();
        }, 3);
        $liked = $request->boolean('liked');
        $count = DB::table('rental_product_likes')->where('rental_product_id', $product->id)->count();
        // Tombol suka di katalog memakai fetch: halaman tidak boleh di-reset.
        if ($request->expectsJson()) {
            return response()->json(['liked' => $liked, 'count' => $count]);
        }
        return back();
    }

    public function productRating(Request $request, RentalOrder $order, RentalOrderUnit $unit)
    {
        abort_unless($order->customer_id === $request->user()->id, 403);
        abort_unless($unit->rental_order_id === $order->id, 404);
        $data = $request->validate(['rating' => ['required', 'integer', 'min:1', 'max:5']]);
        DB::transaction(function () use ($unit, $request, $data) {
            $unit = RentalOrderUnit::lockForUpdate()->findOrFail($unit->id);
            if ($unit->status !== 'confirmed' || $unit->progress !== 'returned') throw ValidationException::withMessages(['rating' => 'Rating produk tersedia setelah unit selesai dan dikembalikan.']);
            if (DB::table('rental_product_reviews')->where('rental_order_unit_id', $unit->id)->exists()) throw ValidationException::withMessages(['rating' => 'Unit ini sudah diberi rating.']);
            DB::table('rental_product_reviews')->insert(['rental_order_unit_id' => $unit->id, 'rental_product_id' => $unit->rental_product_id, 'user_id' => $request->user()->id, 'rating' => $data['rating'], 'created_at' => now(), 'updated_at' => now()]);
        }, 3);
        return back()->with('success', 'Terima kasih, rating produk telah disimpan.');
    }

    public function orderRating(Request $request, RentalOrder $order)
    {
        abort_unless($order->customer_id === $request->user()->id, 403);
        $data = $request->validate(['rating' => ['required', 'integer', 'min:1', 'max:5']]);
        DB::transaction(function () use ($order, $request, $data) {
            $order = RentalOrder::lockForUpdate()->findOrFail($order->id);
            $units = $order->units()->lockForUpdate()->get();
            // Aturannya satu sumber: App\Support\OrderRating dipakai juga oleh
            // formulir di rental/show.blade.php. Sebelumnya salinan aturan di
            // tampilan bisa menyimpang dari penjaga di sini.
            if (! OrderRating::eligible($units)) throw ValidationException::withMessages(['rating' => OrderRating::rejectionMessage()]);
            if (DB::table('rental_order_reviews')->where('rental_order_id', $order->id)->exists()) throw ValidationException::withMessages(['rating' => 'Pesanan ini sudah diberi rating.']);
            DB::table('rental_order_reviews')->insert(['rental_order_id' => $order->id, 'user_id' => $request->user()->id, 'rating' => $data['rating'], 'created_at' => now(), 'updated_at' => now()]);
        }, 3);
        return back()->with('success', 'Terima kasih, rating pesanan telah disimpan.');
    }

    public function share(Request $request, RentalOrder $order)
    {
        abort_unless($order->customer_id === $request->user()->id, 403);
        $data = $request->validate(['enabled' => ['required', 'in:0,1']]);
        DB::transaction(function () use ($request, $order) {
            RentalOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $shares = DB::table('rental_order_like_shares')->where('rental_order_id', $order->id);
            if ($request->boolean('enabled')) {
                if (! $shares->exists()) DB::table('rental_order_like_shares')->insert(['rental_order_id' => $order->id, 'token' => Str::random(64), 'created_at' => now(), 'updated_at' => now()]);
            } else $shares->delete();
        }, 3);
        return back()->with('success', $request->boolean('enabled') ? 'Tautan suka publik siap dibagikan.' : 'Tautan suka publik dinonaktifkan.');
    }

    public function publicShare(Request $request, string $token)
    {
        $share = DB::table('rental_order_like_shares')->where('token', $token)->first();
        abort_unless($share, 404);

        $visitorKey = $this->visitorKey($request);
        $likes = OrderAppreciation::count((int) $share->rental_order_id);
        $liked = OrderAppreciation::liked((int) $share->rental_order_id, auth()->id(), $visitorKey);

        return response()
            ->view('rental.public-like', compact('token', 'likes', 'liked'))
            ->header('Cache-Control', 'private, no-store')
            ->header('Referrer-Policy', 'no-referrer')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    /**
     * Tamu boleh menyukai langsung dari halaman apresiasi.
     *
     * Identitasnya bukan akun, melainkan cookie `bk_visitor` yang dibuat di sini
     * bila belum ada. Pelanggan yang sudah masuk tetap memakai akunnya supaya
     * suka yang pernah diberikan tetap bisa dicabut dari perangkat mana pun.
     */
    public function orderLike(Request $request, string $token)
    {
        $request->validate(['liked' => ['required', 'in:0,1']]);

        $share = DB::table('rental_order_like_shares')->where('token', $token)->first();
        abort_unless($share, 404);

        $userId = $request->user()?->id;
        $visitorKey = $userId === null ? $this->visitorKey($request) : null;
        $orderId = (int) $share->rental_order_id;

        DB::transaction(function () use ($orderId, $token, $request, $userId, $visitorKey) {
            // Sama seperti share(): kunci pesanan lebih dulu. Hasil pencarian
            // awal belum cukup: pemilik bisa mencabut atau mengganti tautan
            // sebelum transaksi ini mendapat giliran.
            RentalOrder::whereKey($orderId)->lockForUpdate()->firstOrFail();
            $current = DB::table('rental_order_like_shares')
                ->where('rental_order_id', $orderId)->where('token', $token)
                ->lockForUpdate()->first();
            abort_unless($current, 404);

            OrderAppreciation::toggle($orderId, $request->boolean('liked'), $userId, $visitorKey);
        }, 3);

        return back();
    }

    /**
     * Kunci pengunjung dari cookie, dibuat sekali lalu dipakai ulang.
     *
     * Hanya 32 karakter heksa (16 byte acak) yang diterima; nilai lain dianggap
     * tidak ada supaya cookie yang diubah tangan tidak bisa menimpa suka orang
     * lain. Cookie disimpan satu tahun, `httpOnly`, dan `SameSite=Lax` agar
     * tidak ikut terkirim dari situs lain.
     */
    private function visitorKey(Request $request): string
    {
        $key = $request->cookie('bk_visitor');

        // Cookie berbentuk larik dari permintaan rusak tidak boleh dipaksa
        // menjadi string: abaikan dan terbitkan identitas tamu baru.
        if (is_string($key) && preg_match('/^[a-f0-9]{32}$/', $key) === 1) {
            return $key;
        }

        $key = bin2hex(random_bytes(16));

        Cookie::queue('bk_visitor', $key, 60 * 24 * 365, '/', null, null, true, false, 'lax');

        return $key;
    }
}
