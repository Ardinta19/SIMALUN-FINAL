<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\UpdateUserByOperator;
use App\Services\LastActiveAdminException;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Edit data pengguna yang sudah ada (nomor HP, nama, email, role, gender,
 * status aktif, kata sandi) secara interaktif dari terminal.
 *
 * Pelengkap `user:create` — berguna untuk memperbaiki akun admin
 * (mis. salah ketik saat dibuat) tanpa harus utak-atik database langsung.
 *
 * Pemakaian:
 *   php artisan user:edit
 */
class EditUser extends Command
{
    protected $signature = 'user:edit';

    protected $description = 'Edit data pengguna yang sudah ada (nomor HP, email, role, dll) secara interaktif';

    public function handle(): int
    {
        $this->info('=== Edit Akun Pengguna — ' . \App\Support\Laundry::name() . ' ===');

        $key = trim((string) $this->ask('Cari akun berdasarkan email / nomor HP / ID'));
        if ($key === '') {
            $this->error('Input pencarian tidak boleh kosong.');

            return self::FAILURE;
        }

        // Normalisasi kemungkinan input HP supaya cocok dengan format DB.
        $phoneKey = preg_replace('/[\s\-\.]/', '', $key);
        $phoneKey = preg_replace('/^(\+?62|0)/', '', $phoneKey);

        // Syarat pencarian dikelompokkan supaya scope soft delete tetap
        // berlaku untuk semua cabang. Tanpa grup, SQL-nya menjadi
        // "(deleted_at is null AND email = ?) OR phone = ?" sehingga akun
        // yang sudah dihapus ikut cocok lewat nomor HP.
        $user = User::where(function ($query) use ($key, $phoneKey) {
            $query->where('email', strtolower($key))
                ->orWhere('phone', $phoneKey)
                ->orWhere('id', is_numeric($key) ? (int) $key : 0);
        })->first();

        if (! $user) {
            $this->error('Akun tidak ditemukan untuk: '.$key);

            return self::FAILURE;
        }

        $this->newLine();
        $this->info('Akun ditemukan:');
        $this->table(
            ['ID', 'Nama', 'Email', 'Nomor HP', 'Peran', 'Jenis kelamin', 'Aktif'],
            [[$user->id, $user->name, $user->email ?? '-', $user->phone, $user->role, $user->gender ?? '-', $user->is_active ? 'ya' : 'tidak']]
        );
        $this->line('Tekan ENTER untuk mempertahankan nilai saat ini.');
        $this->warn('Mengubah email atau kata sandi memutus tautan Google, membatalkan token reset dan memutar token ingat saya.');
        $this->warn('Perubahan email juga menghapus status verifikasi; sesi yang sudah aktif tidak otomatis berakhir.');
        $this->newLine();

        // Setiap prompt memakai nilai sekarang sebagai default — ENTER = tetap.
        $name = (string) $this->ask('Nama', $user->name);

        $emailInput = trim((string) $this->ask('Email', $user->email ?? ''));
        $email = $emailInput !== '' ? strtolower($emailInput) : null;

        $phoneInput = (string) $this->ask('Nomor HP', $user->phone);
        $phone = preg_replace('/[\s\-\.]/', '', $phoneInput);
        $phone = preg_replace('/^(\+?62|0)/', '', $phone);

        $role = $this->choice('Peran akun', ['customer', 'admin'], $user->role);

        $genderDefault = $user->gender ?? '(lewati)';
        $gender = $this->choice('Jenis kelamin', ['L', 'P', '(lewati)'], $genderDefault);
        $gender = $gender === '(lewati)' ? null : $gender;

        $isActive = $this->choice('Status akun', ['aktif', 'nonaktif'], $user->is_active ? 'aktif' : 'nonaktif') === 'aktif';

        // Password opsional — hanya diubah kalau diminta.
        $newPassword = null;
        if ($this->confirm('Ganti kata sandi?', false)) {
            $newPassword = (string) $this->secret('Password baru (min. 8 karakter)');
            $confirm = (string) $this->secret('Ulangi kata sandi baru');
            if ($newPassword !== $confirm) {
                $this->error('Konfirmasi kata sandi tidak cocok.');

                return self::FAILURE;
            }
        }

        // Validasi — unique mengabaikan akun ini sendiri.
        $rules = [
            'name' => ['required', 'string', 'min:3', 'max:255'],
            'email' => [
                'nullable',
                'email:rfc',
                'max:150',
                // Indeks unik tabel users tidak membedakan akun terhapus, jadi
                // aturan ini juga tidak boleh mengabaikannya (lihat CreateUser).
                Rule::unique('users', 'email')->ignore($user->id),
            ],
            'phone' => [
                'required',
                'string',
                'regex:/^8[0-9]{8,12}$/',
                Rule::unique('users', 'phone')->ignore($user->id),
            ],
            'role' => ['required', 'in:customer,admin'],
            'gender' => ['nullable', 'in:L,P'],
        ];
        $payload = compact('name', 'email', 'phone', 'role', 'gender');

        if ($newPassword !== null) {
            $rules['password'] = ['required', Password::min(8)];
            $payload['password'] = $newPassword;
        }

        $validator = Validator::make($payload, $rules, [
            'phone.regex' => 'Format nomor HP tidak valid (setelah normalisasi harus seperti 81234567890).',
            'phone.unique' => 'Nomor HP sudah dipakai, termasuk oleh akun yang sudah dihapus. Pulihkan akunnya lewat php artisan user:restore, lalu coba lagi.',
            'email.unique' => 'Email sudah dipakai, termasuk oleh akun yang sudah dihapus. Pulihkan akunnya lewat php artisan user:restore, lalu coba lagi.',
        ]);

        if ($validator->fails()) {
            $this->error('Gagal menyimpan perubahan:');
            foreach ($validator->errors()->all() as $err) {
                $this->line('  - '.$err);
            }

            return self::FAILURE;
        }

        try {
            $user = app(UpdateUserByOperator::class)->apply($user, $payload, $isActive, $newPassword);
        } catch (LastActiveAdminException $error) {
            $this->error($error->getMessage());

            return self::FAILURE;
        } catch (UniqueConstraintViolationException $error) {
            // Validasi keunikan dilakukan sebelum transaksi; akun lain dapat
            // memakai email/nomor yang sama setelah validasi berlangsung.
            $this->error('Email atau nomor HP baru saja digunakan akun lain. Periksa kembali dan ulangi.');

            return self::FAILURE;
        }
        if (! $user) {
            $this->error('Akun berubah atau dihapus selama pengisian. Periksa kembali dan ulangi perintah.');

            return self::FAILURE;
        }

        $this->newLine();
        $this->info('Perubahan tersimpan:');
        $this->table(
            ['ID', 'Nama', 'Email', 'Nomor HP', 'Peran', 'Jenis kelamin', 'Aktif'],
            [[$user->id, $user->name, $user->email ?? '-', $user->phone, $user->role, $user->gender ?? '-', $user->is_active ? 'ya' : 'tidak']]
        );

        return self::SUCCESS;
    }
}
