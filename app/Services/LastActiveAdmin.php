<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use LogicException;

/** Protokol pengurangan admin: semua pemanggil harus mengunci dalam urutan sama. */
final class LastActiveAdmin
{
    public const MESSAGE = 'Ini satu-satunya akun admin yang aktif. Buat akun admin lain lebih dulu.';

    /** @return list<int> */
    public function lockIds(): array
    {
        if (DB::transactionLevel() < 1) throw new LogicException('Kunci admin memerlukan transaksi.');

        // Locking read, bukan count/snapshot: pemanggil yang menunggu harus
        // melihat admin terkini setelah transaksi sebelumnya selesai.
        return User::query()->where('role', 'admin')->where('is_active', true)
            ->orderBy('id')->lockForUpdate()->get(['id'])
            ->map(fn (User $admin): int => (int) $admin->id)->all();
    }

    /** @param list<int> $lockedIds */
    public function assertCanRemove(User $target, array $lockedIds): void
    {
        if ($target->role !== 'admin' || ! $target->is_active) return;
        // Jika daftar tidak konsisten, gagal tertutup, bukan menebak.
        if (! in_array((int) $target->id, $lockedIds, true) || count($lockedIds) <= 1) {
            throw new LastActiveAdminException(self::MESSAGE);
        }
    }
}
