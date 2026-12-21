<?php

namespace App\Http\Controllers;

use App\Models\CustomerAddress;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class CustomerAddressController extends Controller
{
    public function index()
    {
        // Kolom `last_used_at` warisan modul lama dan tidak pernah diisi lagi,
        // jadi urutannya memakai waktu ubah terakhir: alamat yang baru
        // diperbarui tetap muncul lebih dulu.
        $alamat = Auth::user()->customerAddresses()
            ->orderByDesc('is_primary')
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->get();

        return view('roles.customer.addresses.index', compact('alamat'));
    }

    public function create()
    {
        return view('roles.customer.addresses.create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'label' => ['required', 'string', 'max:80'],
            'recipient_name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'full_address' => ['required', 'string', 'min:10', 'max:1000'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'distance_km' => ['nullable', 'numeric', 'min:0', 'max:50'],
            'zone' => ['nullable', 'in:A,B,C'],
            'notes' => ['nullable', 'string', 'max:300'],
        ]);

        // Semua penulis alamat mengunci user terlebih dulu, termasuk saat
        // belum ada baris alamat yang bisa dikunci.
        DB::transaction(function () use ($validated, $request) {
            $user = User::query()->lockForUpdate()->findOrFail(Auth::id());
            $hasAddress = $user->customerAddresses()->lockForUpdate()->first() !== null;
            $wantPrimary = $request->boolean('is_primary', false);
            if ($wantPrimary) {
                $user->customerAddresses()->update(['is_primary' => false]);
            }
            $validated['customer_id'] = $user->id;
            $validated['is_primary'] = ! $hasAddress || $wantPrimary;
            $validated['zone'] = 'A';
            CustomerAddress::create($validated);
        }, 3);

        return redirect()->route('customer.addresses.index')
            ->with('success', 'Alamat berhasil ditambahkan.');
    }

    public function edit(CustomerAddress $address)
    {
        abort_if($address->customer_id !== Auth::id(), 403);

        return view('roles.customer.addresses.edit', compact('address'));
    }

    public function update(Request $request, CustomerAddress $address)
    {
        abort_if($address->customer_id !== Auth::id(), 403);

        $validated = $request->validate([
            'label' => ['required', 'string', 'max:80'],
            'recipient_name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'full_address' => ['required', 'string', 'min:10', 'max:1000'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'distance_km' => ['nullable', 'numeric', 'min:0', 'max:50'],
            'zone' => ['nullable', 'in:A,B,C'],
            'notes' => ['nullable', 'string', 'max:300'],
        ]);

        // Zona tidak lagi dipakai untuk harga (biaya penanganan flat). Default 'A'.
        $validated['zone'] = 'A';

        DB::transaction(function () use ($address, $request, $validated) {
            $user = User::query()->lockForUpdate()->findOrFail(Auth::id());
            $current = $user->customerAddresses()->lockForUpdate()->findOrFail($address->id);
            if ($request->boolean('is_primary')) {
                $user->customerAddresses()->update(['is_primary' => false]);
                // Bulk update tidak mengubah snapshot model yang sudah dimuat.
                $current->refresh();
                $validated['is_primary'] = true;
            }
            $current->update($validated);
        }, 3);

        return redirect()->route('customer.addresses.index')
            ->with('success', 'Alamat berhasil diperbarui.');
    }

    public function destroy(CustomerAddress $address)
    {
        abort_if($address->customer_id !== Auth::id(), 403);

        DB::transaction(function () use ($address) {
            $user = User::query()->lockForUpdate()->findOrFail(Auth::id());
            $current = $user->customerAddresses()->lockForUpdate()->findOrFail($address->id);
            $wasPrimary = $current->is_primary;
            $current->delete();
            if ($wasPrimary) {
                $next = $user->customerAddresses()->orderByDesc('updated_at')
                    ->orderByDesc('id')->lockForUpdate()->first();
                if ($next) $next->update(['is_primary' => true]);
            }
        }, 3);

        return redirect()->route('customer.addresses.index')
            ->with('success', 'Alamat berhasil dihapus.');
    }

    public function setPrimary(CustomerAddress $address)
    {
        abort_if($address->customer_id !== Auth::id(), 403);

        DB::transaction(function () use ($address) {
            $user = User::query()->lockForUpdate()->findOrFail(Auth::id());
            $current = $user->customerAddresses()->lockForUpdate()->findOrFail($address->id);
            $user->customerAddresses()->update(['is_primary' => false]);
            $current->refresh()->update(['is_primary' => true]);
        }, 3);

        return back()->with('success', 'Alamat utama berhasil diperbarui.');
    }
}
