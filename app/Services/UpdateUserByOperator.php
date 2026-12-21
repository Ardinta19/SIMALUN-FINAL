<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class UpdateUserByOperator
{
    /**
     * Terapkan input yang sudah divalidasi; null berarti akun telah berubah
     * atau dihapus selama operator menjawab prompt. Tidak menahan kunci saat
     * menunggu operator. Jangan tampilkan snapshot (termasuk hash sandi).
     */
    public function apply(User $snapshot, array $input, bool $isActive, ?string $newPassword): ?User
    {
        return DB::transaction(function () use ($snapshot, $input, $isActive, $newPassword) {
            // Urutan lock harus sama dengan penghapusan akun di profil.
            $adminGuard = app(LastActiveAdmin::class);
            $activeAdminIds = $adminGuard->lockIds();
            $locked = User::whereKey($snapshot->getKey())->lockForUpdate()->first();
            if (! $locked || $locked->getRawOriginal() !== $snapshot->getRawOriginal()) {
                return null;
            }
            if ($input['role'] !== 'admin' || ! $isActive) {
                $adminGuard->assertCanRemove($locked, $activeAdminIds);
            }

            $emailChanged = strtolower((string) $locked->email) !== strtolower((string) $input['email']);
            $identityChanged = $emailChanged || $newPassword !== null;
            if ($identityChanged && $locked->email !== null) {
                Password::broker()->deleteToken($locked);
            }

            // Pertahankan ejaan email lama jika hanya kapitalisasi berbeda,
            // selaras dengan pengubahan email dari profil.
            $locked->fill([
                'name' => $input['name'],
                'email' => $emailChanged ? $input['email'] : $locked->email,
                'phone' => $input['phone'],
                'gender' => $input['gender'],
            ]);
            $locked->role = $input['role'];
            $locked->is_active = $isActive;

            if ($emailChanged) {
                // Token memakai email sebagai kunci; email baru mungkin pernah
                // mempunyai token yang belum kedaluwarsa.
                if ($locked->email !== null) Password::broker()->deleteToken($locked);
                $locked->email_verified_at = null;
            }
            if ($identityChanged) {
                // Perubahan oleh operator diperlakukan sebagai pemulihan:
                // tautan Google harus dibuktikan ulang dengan sandi lokal.
                $locked->google_id = null;
                $locked->remember_token = Str::random(60);
            }
            if ($newPassword !== null) {
                $locked->password = Hash::make($newPassword);
            }
            $locked->save();

            return $locked;
        }, 3);
    }
}
