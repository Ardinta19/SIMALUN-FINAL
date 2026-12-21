<?php

namespace App\Http\Controllers;

use App\Models\CustomerAddress;
use App\Models\RentalOrderUnit;
use App\Models\User;
use App\Services\LastActiveAdmin;
use App\Services\LastActiveAdminException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class ProfileController extends Controller
{
    /**
     * Alamat pendek `/profile` (sering diketik atau dibuka dari penanda lama).
     * Tanpa rute GET, `/profile` jatuh ke PATCH/DELETE dan berakhir 405.
     */
    public function show()
    {
        return match (Auth::user()->role) {
            'admin' => redirect()->route('admin.profile'),
            'customer' => redirect()->route('customer.profile'),
            default => redirect()->route('profile.edit'),
        };
    }

    public function edit()
    {
        $user = Auth::user();

        $primaryAddress = null;
        if ($user->role === 'customer') {
            $primaryAddress = $user->customerAddresses()
                ->where('is_primary', true)
                ->first();
        }

        $view = match ($user->role) {
            'admin' => 'roles.admin.profile_edit',
            default => 'roles.customer.profile.edit',
        };

        if (! view()->exists($view)) {
            $view = 'roles.customer.profile.edit';
        }

        return view($view, [
            'user' => $user,
            'primaryAddress' => $primaryAddress,
        ]);
    }

    public function update(Request $request)
    {
        $user = Auth::user();

        // Sejalan dengan pendaftaran dan login: email yang berubah disimpan
        // dalam huruf kecil dan diperiksa unik setelah dinormalisasi.
        $email = $request->input('email');
        if (is_string($email)) {
            $request->merge(['email' => strtolower(trim($email))]);
        }

        // Validasi keunikan harus menggunakan format yang benar-benar disimpan.
        $phone = $request->input('phone');
        if (is_string($phone)) {
            $phone = preg_replace('/[\s\-\.]/', '', $phone);
            $request->merge(['phone' => preg_replace('/^(\+?62|0)/', '', $phone)]);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            'phone' => [
                'required',
                'string',
                'regex:/^8[0-9]{8,12}$/',
                Rule::unique('users')->ignore($user->id),
            ],
            'avatar' => ['nullable', 'image', 'mimetypes:image/jpeg,image/png,image/webp', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], [
            'phone.required' => 'Nomor HP wajib diisi.',
            'phone.regex' => 'Format nomor HP tidak valid (contoh: 0812 3456 7890).',
            'phone.unique' => 'Nomor HP sudah dipakai akun lain.',
        ]);

        $limiterKey = 'profile-email-change:'.$user->getAuthIdentifier();
        $candidate = $request->input('profile_email_password');
        // Catat di luar transaksi profil. Jika cache memakai database yang
        // sama, kegagalan validasi di dalam transaksi tidak boleh membatalkan
        // penghitung percobaan. Hitung sebelum perbandingan hash.
        $attemptBlocked = is_string($candidate) && $candidate !== '' && array_key_exists('email', $validated)
            && RateLimiter::increment($limiterKey, 60) > 5;

        $newAvatar = null;
        if ($request->hasFile('avatar')) {
            $newAvatar = $request->file('avatar')->store('avatars', 'public');
            if (! $newAvatar) throw ValidationException::withMessages(['avatar' => 'Foto tidak dapat disimpan. Silakan coba lagi.']);
            $validated['avatar'] = $newAvatar;
        }

        try {
            // Baca ulang di bawah kunci baris: email dan hash sandi tidak boleh
            // dibandingkan dengan salinan akun yang telah berubah bersamaan.
            [$oldAvatar, $emailChanged, $googleUnlinked] = DB::transaction(function () use ($request, $user, $validated, $attemptBlocked) {
                $locked = User::whereKey($user->getAuthIdentifier())->lockForUpdate()->firstOrFail();
                $emailChanged = array_key_exists('email', $validated)
                    && strtolower((string) $validated['email']) !== strtolower((string) $locked->email);

                if ($emailChanged) {
                    $credential = $request->validate([
                        'profile_email_password' => ['bail', 'required', 'string'],
                    ], [
                        'profile_email_password.required' => 'Masukkan kata sandi saat ini untuk mengubah email.',
                        'profile_email_password.string' => 'Kata sandi harus berupa teks.',
                    ]);
                    if ($attemptBlocked) {
                        throw ValidationException::withMessages(['profile_email_password' => 'Terlalu banyak percobaan. Tunggu sebentar lalu coba lagi.']);
                    }
                    if (! Hash::check($credential['profile_email_password'], $locked->getAuthPassword())) {
                        throw ValidationException::withMessages(['profile_email_password' => 'Kata sandi saat ini tidak sesuai.']);
                    }

                    // Token reset memakai email sebagai kunci, bukan ID akun.
                    // Jangan biarkan token lama berlaku jika alamat dipakai lagi.
                    if ($locked->email !== null) Password::broker()->deleteToken($locked);
                } elseif (array_key_exists('email', $validated)) {
                    // Perubahan huruf besar/kecil saja bukan identitas baru.
                    $validated['email'] = $locked->email;
                }

                $oldAvatar = $locked->avatar;
                $googleUnlinked = $emailChanged && $locked->google_id !== null;
                $locked->fill($validated);
                if ($emailChanged) {
                    if ($locked->email !== null) Password::broker()->deleteToken($locked);
                    $locked->email_verified_at = null;
                    $locked->google_id = null;
                }
                $locked->save();

                return [$oldAvatar, $emailChanged, $googleUnlinked];
            });
        } catch (\Throwable $e) {
            if ($newAvatar) Storage::disk('public')->delete($newAvatar);
            throw $e;
        }
        if ($emailChanged) RateLimiter::clear($limiterKey);
        if ($newAvatar && $oldAvatar !== $newAvatar) {
            $this->deleteUnreferencedAvatar($oldAvatar);
        }

        return back()->with('status', 'profile-updated')->with('profile_google_unlinked', $googleUnlinked);
    }

    public function deleteAvatar()
    {
        $user = Auth::user();

        // Gunakan avatar terbaru, bukan salinan sesi yang mungkin sudah lama.
        // Pembaruan profil memakai kunci pengguna yang sama.
        $oldAvatar = DB::transaction(function () use ($user) {
            $locked = User::whereKey($user->getAuthIdentifier())->lockForUpdate()->firstOrFail();
            $oldAvatar = $locked->avatar;
            $locked->update(['avatar' => null]);

            return $oldAvatar;
        });
        $this->deleteUnreferencedAvatar($oldAvatar);

        return back()->with('status', 'avatar-deleted');
    }

    /** Hapus hanya foto profil yang masih sesuai pola dan tidak dipakai akun lain. */
    private function deleteUnreferencedAvatar(?string $path): void
    {
        if ($path && preg_match('~^avatars/[A-Za-z0-9_-]+\.(?:jpg|jpeg|png|webp)$~i', $path)
            && ! User::withTrashed()->where('avatar', $path)->exists()) {
            Storage::disk('public')->delete($path);
        }
    }

    public function destroy(Request $request)
    {
        $credentials = $request->validate([
            'password' => ['bail', 'required', 'string'],
        ]);

        $user = Auth::user();
        DB::transaction(function () use ($user, $credentials) {
            // Gunakan urutan yang sama dengan perubahan peran oleh operator:
            // seluruh admin aktif, lalu baris akun yang akan dihapus.
            $adminGuard = app(LastActiveAdmin::class);
            $activeAdminIds = $adminGuard->lockIds();
            // Reset dan perubahan sandi mengunci baris yang sama. Salinan sesi
            // dapat memiliki hash lama setelah sandi diubah di perangkat lain.
            $locked = User::whereKey($user->getAuthIdentifier())->lockForUpdate()->firstOrFail();
            if (! Hash::check($credentials['password'], $locked->getAuthPassword())) {
                throw ValidationException::withMessages(['password' => __('validation.current_password')]);
            }

            try {
                $adminGuard->assertCanRemove($locked, $activeAdminIds);
            } catch (LastActiveAdminException $error) {
                throw ValidationException::withMessages(['password' => $error->getMessage()]);
            }

            if ($locked->role === 'customer') {
                $pesananBerjalan = RentalOrderUnit::query()
                    ->whereHas('order', fn ($query) => $query->where('customer_id', $locked->id))
                    ->whereIn('status', ['pending', 'confirmed'])
                    ->where('progress', '!=', 'returned')
                    ->count();

                if ($pesananBerjalan > 0) {
                    throw ValidationException::withMessages([
                        'password' => 'Akun belum dapat dinonaktifkan karena masih ada pesanan yang berjalan. Selesaikan atau batalkan pesanannya lebih dulu, atau hubungi admin.',
                    ]);
                }
            }

            $locked->delete();
        }, 3);

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }

    public function customerShow()
    {
        $user = Auth::user();

        $primaryAddress = $user->customerAddresses()
            ->where('is_primary', true)
            ->first();

        $totalAddresses = $user->customerAddresses()->count();

        return view('roles.customer.profile.show', compact('user', 'primaryAddress', 'totalAddresses'));
    }

    public function adminShow()
    {
        return view('roles.admin.profile', [
            'user' => Auth::user(),
            'rentalPending' => \App\Models\RentalOrderUnit::where('status', 'pending')->count(),
            'rentalActive' => \App\Models\RentalOrderUnit::where('status', 'confirmed')->where('progress', '!=', 'returned')->count(),
        ]);
    }

    public function savePrimaryAddress(Request $request)
    {
        $user = Auth::user();

        abort_unless($user->role === 'customer', 403);

        $validated = $request->validate([
            'label' => ['required', 'string', 'max:80'],
            'recipient_name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'full_address' => ['required', 'string', 'min:10', 'max:1000'],
            'distance_km' => ['nullable', 'numeric', 'min:0', 'max:50'],
            'notes' => ['nullable', 'string', 'max:300'],
        ]);

        $validated['zone'] = 'A';
        $validated['is_primary'] = true;

        DB::transaction(function () use ($user, $validated) {
            // Kunci yang sama dengan seluruh operasi CustomerAddressController.
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);
            $primary = $lockedUser->customerAddresses()->where('is_primary', true)
                ->lockForUpdate()->first();
            if ($primary) {
                $primary->update($validated);
            } else {
                $validated['customer_id'] = $lockedUser->id;
                CustomerAddress::create($validated);
            }
        }, 3);

        return back()->with('status', 'address-saved');
    }
}
