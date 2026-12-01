<?php

namespace App\Http\Controllers;

use App\Models\RentalOrder;
use App\Support\LegacyOrderReferences;
use App\Models\RentalProduct;
use App\Support\SearchText;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Saran pencarian saat pengguna mengetik.
 *
 * Tiga cakupan, dan tiap cakupan hanya memuat data yang memang boleh dilihat
 * pengetiknya: katalog (papan aktif, publik), pesanan (hanya pesanan milik
 * pelanggan yang sedang masuk), dan admin (seluruh pesanan — hanya untuk admin).
 */
class SearchSuggestionController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:160'],
            'scope' => ['nullable', Rule::in(['katalog', 'pesanan', 'admin'])],
        ]);

        $kunci = trim((string) ($data['q'] ?? ''));
        $cakupan = $data['scope'] ?? 'katalog';

        if (mb_strlen($kunci) < 2) {
            return response()->json(['saran' => [], 'total' => 0]);
        }

        return response()->json(match ($cakupan) {
            'pesanan' => $this->pesanan($request, $kunci),
            'admin' => $this->admin($request, $kunci),
            default => $this->katalog($kunci),
        })->header('Cache-Control', 'private, no-store');
    }

    /** @return array{saran: array<int, array<string, string>>, total: int} */
    private function katalog(string $kunci): array
    {
        $papan = RentalProduct::query()
            ->with('category:id,name')
            ->where('is_active', true)
            ->where(fn ($query) => $query->where('name', 'like', '%'.$kunci.'%')
                ->orWhereHas('category', fn ($kategori) => $kategori->where('name', 'like', '%'.$kunci.'%')))
            ->orderBy('name')
            ->limit(6)
            ->get(['id', 'name', 'rental_category_id']);

        $saran = $papan->map(fn (RentalProduct $produk) => [
            'label' => $produk->name,
            'keterangan' => $produk->category?->name ?? 'Papan',
            'url' => route('catalog.show', $produk),
        ])->all();

        $koreksi = null;
        if (count($saran) === 0) {
            $koreksi = SearchText::koreksi($kunci, $this->namaPapan());
        }

        return ['saran' => $saran, 'total' => count($saran), 'koreksi' => $koreksi];
    }

    /** @return array{saran: array<int, array<string, string>>, total: int} */
    private function pesanan(Request $request, string $kunci): array
    {
        $pengguna = $request->user();
        if ($pengguna === null) {
            return ['saran' => [], 'total' => 0];
        }

        $pesanan = RentalOrder::query()
            ->where('customer_id', $pengguna->id)
            ->where(fn ($query) => $query->where('reference', 'like', '%'.$kunci.'%')
                ->when(LegacyOrderReferences::hasLegacyColumn(), fn ($sub) => $sub->orWhere('reference_legacy', 'like', '%'.$kunci.'%'))
                ->orWhereHas('units', fn ($unit) => $unit->where('product_name', 'like', '%'.$kunci.'%')
                    ->orWhere('recipient_name', 'like', '%'.$kunci.'%')))
            ->latest()
            ->limit(6)
            ->get(['id', 'reference']);

        $saran = $pesanan->map(fn (RentalOrder $order) => [
            'label' => $order->reference,
            'keterangan' => 'Pesanan kamu',
            'url' => route('rental.orders.show', $order),
        ])->all();

        return ['saran' => $saran, 'total' => count($saran)];
    }

    /**
     * Saran untuk laman admin: seluruh pesanan, sebab admin memang berhak
     * melihatnya. Pengguna yang bukan admin menerima daftar kosong — bukan
     * pesan galat yang membocorkan bahwa datanya ada.
     *
     * @return array{saran: array<int, array<string, string>>, total: int}
     */
    private function admin(Request $request, string $kunci): array
    {
        $pengguna = $request->user();
        if ($pengguna === null || $pengguna->role !== 'admin') {
            return ['saran' => [], 'total' => 0];
        }

        $pesanan = RentalOrder::query()
            ->with('customer:id,name')
            ->where(fn ($query) => $query->where('reference', 'like', '%'.$kunci.'%')
                ->when(LegacyOrderReferences::hasLegacyColumn(), fn ($sub) => $sub->orWhere('reference_legacy', 'like', '%'.$kunci.'%'))
                ->orWhereHas('customer', fn ($pelanggan) => $pelanggan->where('name', 'like', '%'.$kunci.'%')
                    ->orWhere('phone', 'like', '%'.$kunci.'%'))
                ->orWhereHas('units', fn ($unit) => $unit->where('recipient_name', 'like', '%'.$kunci.'%')
                    ->orWhere('product_name', 'like', '%'.$kunci.'%')))
            ->latest()
            ->limit(6)
            ->get(['id', 'reference', 'customer_id']);

        $saran = $pesanan->map(fn (RentalOrder $order) => [
            'label' => $order->reference,
            'keterangan' => $order->customer?->name ?? 'Pelanggan',
            'url' => route('admin.rental.orders.show', $order),
        ])->all();

        return ['saran' => $saran, 'total' => count($saran)];
    }

    /** @return array<int, string> */
    private function namaPapan(): array
    {
        return RentalProduct::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->limit(300)
            ->pluck('name')
            ->all();
    }
}
