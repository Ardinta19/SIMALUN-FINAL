<?php

namespace App\Http\Controllers;

use App\Models\RentalOrder;
use App\Models\RentalProduct;
use App\Support\SearchText;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Saran pencarian saat pengguna mengetik.
 *
 * Dua cakupan, dan tiap cakupan hanya memuat data yang memang boleh dilihat
 * pengetiknya: katalog (papan aktif, publik) dan pesanan (hanya pesanan milik
 * pelanggan yang sedang masuk). Admin memakai cakupan ketiga di putaran admin.
 */
class SearchSuggestionController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:160'],
            'scope' => ['nullable', Rule::in(['katalog', 'pesanan'])],
        ]);

        $kunci = trim((string) ($data['q'] ?? ''));
        $cakupan = $data['scope'] ?? 'katalog';

        if (mb_strlen($kunci) < 2) {
            return response()->json(['saran' => [], 'total' => 0]);
        }

        return response()->json(
            $cakupan === 'pesanan'
                ? $this->pesanan($request, $kunci)
                : $this->katalog($kunci)
        )->header('Cache-Control', 'private, no-store');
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
