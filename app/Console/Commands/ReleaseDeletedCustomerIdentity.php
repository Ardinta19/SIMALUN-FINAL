<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Melepaskan identitas satu akun uji yang telah dihapus tanpa menghapus jejak audit. */
class ReleaseDeletedCustomerIdentity extends Command
{
    protected $signature = 'user:release-deleted-test-identity';

    protected $description = 'Lepaskan email, nomor HP, dan Google dari satu akun pelanggan terhapus di lingkungan uji';

    public function handle(): int
    {
        if (! app()->environment('local', 'testing')) {
            $this->error('Perintah ini hanya tersedia pada lingkungan local atau testing, bukan produksi.');
            return self::FAILURE;
        }

        $this->warn('Pastikan database benar-benar khusus uji dan sudah dicadangkan. APP_ENV local saja tidak menjamin database bukan produksi.');
        $email = strtolower(trim((string) $this->ask('Email akun pelanggan terhapus yang akan dilepaskan')));
        if ($email === '') {
            $this->error('Email wajib diisi.');
            return self::FAILURE;
        }

        $user = User::onlyTrashed()->where('email', $email)->first();
        if (! $user || $user->role !== 'customer' || ! $user->is_active) {
            $this->error('Akun pelanggan terhapus yang masih aktif sebelum penghapusan tidak ditemukan atau tidak memenuhi syarat.');
            return self::FAILURE;
        }

        $this->table(['ID', 'Nama', 'Email', 'Nomor HP'], [[$user->id, $user->name, $user->email, $user->phone ?? '-']]);
        $this->warn('Email, nomor HP, dan tautan Google akan dilepaskan dari akun terhapus ini. Token reset email juga dihapus. Akun, riwayat dan audit tidak dihapus.');
        $this->warn('Identitas lama tidak lagi dapat digunakan untuk mencari atau memulihkan akun ini. Proses ini tidak membuat akun baru.');
        if (! $this->confirm('Pastikan ini akun uji yang tepat dan lepaskan identitasnya?', false)) {
            $this->line('Dibatalkan. Tidak ada yang diubah.');
            return self::SUCCESS;
        }

        $released = DB::transaction(function () use ($user, $email) {
            $locked = User::onlyTrashed()->whereKey($user->id)->lockForUpdate()->first();
            if (! $locked || $locked->role !== 'customer' || ! $locked->is_active || strtolower((string) $locked->email) !== $email) {
                return false;
            }
            DB::table('password_reset_tokens')->where('email', $locked->email)->delete();
            $locked->forceFill([
                'email' => null,
                'phone' => null,
                'google_id' => null,
                'email_verified_at' => null,
                'remember_token' => null,
            ])->save();
            return true;
        }, 3);

        if (! $released) {
            $this->error('Akun berubah sebelum disimpan. Tidak ada identitas yang dilepaskan.');
            return self::FAILURE;
        }

        $this->info('Identitas dilepaskan. Daftarkan akun baru melalui formulir, lalu masuk dengan Google jika diperlukan.');
        return self::SUCCESS;
    }
}
