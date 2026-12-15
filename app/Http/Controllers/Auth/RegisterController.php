<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\CustomerAddress;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class RegisterController extends Controller
{
    public function showForm()
    {
        return view('auth.register');
    }

    /**
     * Opsi B: Nomor HP WAJIB, email OPSIONAL.
     *
     * Alur:
     *  - HP digunakan sebagai identitas utama (boleh dipakai untuk login).
     *  - Email hanya pelengkap, boleh dikosongkan, tetapi kalau diisi harus valid & unik.
     *  - Alamat awal dari step-3 dipakai sebagai Alamat Utama (customer_addresses).
     */
    public function store(Request $request)
    {
        // Hanya nilai skalar dinormalisasi. Array/objek tetap diteruskan ke
        // validasi agar email opsional yang tidak valid tidak diam-diam hilang.
        $phoneInput = $request->input('phone', '');
        $emailInput = $request->input('email', '');

        // Normalisasi nomor HP: hilangkan spasi/strip dan awalan +62 / 62 / 0.
        $phoneRaw = null;
        if (is_scalar($phoneInput)) {
            $phoneRaw = preg_replace('/[\s\-\.]/', '', (string) $phoneInput);
            $phoneRaw = preg_replace('/^(\+?62|0)/', '', $phoneRaw);
            $request->merge(['phone' => $phoneRaw]);
        }

        // Email kosong disimpan sebagai null, sedangkan input non-skalar ditolak.
        $email = null;
        if (is_scalar($emailInput)) {
            $email = strtolower(trim((string) $emailInput));
            $request->merge(['email' => $email !== '' ? $email : null]);
        }

        // Akun yang sudah dihapus memakai soft delete, jadi barisnya masih
        // menempati aturan unik nomor HP dan email. Tanpa pemeriksaan ini
        // pelanggan hanya melihat "Silakan masuk" padahal akun itu tidak bisa
        // dipakai lagi. Akun dapat dipulihkan admin lewat `php artisan
        // user:restore`.
        $phoneTerhapus = $phoneRaw !== null && User::onlyTrashed()->where('phone', $phoneRaw)->exists();
        $emailTerhapus = $email !== null && $email !== '' && User::onlyTrashed()->where('email', $email)->exists();

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:255'],
            'gender' => ['required', 'in:L,P'],
            'phone' => [
                'bail',
                'required',
                'string',
                'regex:/^8[0-9]{8,12}$/',
                Rule::unique('users', 'phone'),
            ],
            'email' => [
                'nullable',
                'bail',
                'string',
                'email:rfc',
                'max:150',
                Rule::unique('users', 'email'),
            ],
            'password' => ['required', 'confirmed', Password::min(8)],
            'address' => ['required', 'string', 'min:10', 'max:300'],
            'address_note' => ['nullable', 'string', 'max:200'],
            'terms' => ['accepted'],
        ], [
            'phone.required' => 'Nomor HP wajib diisi.',
            'phone.regex' => 'Format nomor HP tidak valid (contoh: 0812 3456 7890).',
            'phone.unique' => $phoneTerhapus
                ? 'Nomor HP ini tercatat pada akun yang sudah dihapus. Hubungi admin untuk memulihkan akunmu.'
                : 'Nomor HP tidak tersedia. Silakan masuk atau hubungi admin jika memerlukan bantuan akun.',
            'email.unique' => $emailTerhapus
                ? 'Email ini tercatat pada akun yang sudah dihapus. Hubungi admin untuk memulihkan akunmu.'
                : 'Email tidak tersedia. Silakan gunakan email lain atau hubungi admin.',
            'terms.accepted' => 'Kamu harus menyetujui syarat & ketentuan.',
        ]);

        $user = DB::transaction(function () use ($validated) {
            $user = new User([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'phone' => $validated['phone'],
                'gender' => $validated['gender'],
                'password' => Hash::make($validated['password']),
            ]);
            // Role di-set lewat property assignment, bukan mass-fill —
            // gak ada cara $request->all() bocor ke role.
            $user->role = 'customer';
            $user->save();

            CustomerAddress::create([
                'customer_id' => $user->id,
                'label' => 'Alamat utama',
                'recipient_name' => $user->name,
                'phone' => $user->phone,
                'full_address' => $validated['address'],
                'notes' => $validated['address_note'] ?? null,
                'zone' => 'A',
                'is_primary' => true,
            ]);

            return $user;
        });

        Auth::guard('web')->login($user);
        request()->session()->regenerate();

        return redirect()->intended(route('customer.dashboard'))
            ->with('success', 'Akun berhasil dibuat. Selamat datang!');
    }
}
