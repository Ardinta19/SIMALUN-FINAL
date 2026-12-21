<?php

namespace App\Console\Commands;

use App\Notifications\RentalUpdate;
use App\Support\XenditTableMissing;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Kosongkan riwayat pesanan sewa untuk memulai UAT dari nol.
 *
 * Kenapa perintah, bukan tombol di panel:
 *
 *  - Satu tombol "hapus semua" di panel admin terlalu mudah tersentuh. Di sini
 *    ada `--dry-run` untuk melihat dampaknya lebih dulu, konfirmasi interaktif,
 *    dan `--force` yang wajib di produksi.
 *  - Yang dihapus hanya **data pesanan**. Katalog (kategori, papan, warna,
 *    paket, item tambahan), voucher, universitas, pengaturan pembayaran, dan
 *    akun pengguna tidak disentuh — supaya setelah dikosongkan, aplikasi
 *    langsung bisa dipakai lagi tanpa menyiapkan ulang katalog.
 *  - `migrate:fresh` tidak dipakai: perintah itu menghapus seluruh basis data
 *    termasuk katalog dan akun, dan tidak boleh dijalankan pada basis data
 *    berisi data (lihat docs/PENJADWAL-SEWA.md).
 *
 * Urutan hapus mengikuti foreign key: anak dulu, induk belakangan. Beberapa
 * tabel memakai `restrictOnDelete` (pembayaran, desain, riwayat), jadi urutan
 * ini bukan pilihan gaya — salah urutan berarti galat SQL.
 */
class PurgeRentalOrders extends Command
{
    protected $signature = 'rental:purge-orders
        {--dry-run : Hitung dampaknya saja, tidak menghapus apa pun}
        {--force : Jalan tanpa pertanyaan konfirmasi (wajib di produksi)}
        {--keep-finance : Pertahankan catatan buku kas yang lahir dari pembayaran sewa}
        {--with-notifications : Ikut hapus notifikasi yang menunjuk ke pesanan sewa}';

    protected $description = 'Hapus seluruh pesanan sewa beserta unit, pembayaran, desain, dan riwayatnya — katalog tetap utuh';

    /**
     * Urutan hapus. Setiap baris: [tabel, keterangan singkat].
     * Keterangan dipakai pada laporan supaya admin tahu apa yang hilang.
     */
    private const LANGKAH = [
        // Anak dari unit dan pembayaran; hapus sebelum keduanya. Instalasi
        // lama boleh belum memiliki tabel demo ini.
        ['rental_demo_payment_links', 'tautan izin pembayaran demo'],
        ['rental_payment_corrections', 'koreksi nominal pembayaran'],
        ['rental_payment_refunds', 'pengembalian dana'],
        ['rental_payments', 'bukti pembayaran'],
        ['rental_design_previews', 'versi pratinjau desain'],
        ['rental_unit_progress_events', 'riwayat tahap pengerjaan'],
        ['rental_unit_cancellation_events', 'riwayat pembatalan & pelanjutan'],
        ['rental_product_reviews', 'rating per papan'],
        ['rental_order_reviews', 'rating per pesanan'],
        ['rental_order_unit_addons', 'item tambahan pada pesanan'],
        ['rental_order_references', 'foto referensi pesanan'],
        ['rental_order_units', 'unit pesanan'],
        ['rental_voucher_usages', 'catatan pemakaian voucher'],
        ['rental_orders', 'pesanan'],
    ];

    /**
     * Aturan penjagaan produksi — fungsi murni supaya bisa diuji tanpa mengubah
     * `APP_ENV` saat tes berjalan (mengubah env di tengah tes pernah membuat
     * perintah lain ikut berperilaku produksi).
     */
    public static function wajibForce(bool $produksi, bool $force): bool
    {
        return $produksi && ! $force;
    }

    public function handle(): int
    {
        if (self::wajibForce($this->getLaravel()->isProduction(), (bool) $this->option('force'))) {
            $this->error('Basis data produksi: jalankan dengan --force setelah yakin, dan cadangkan basis data lebih dulu.');

            return self::FAILURE;
        }

        $jumlah = $this->hitung();
        $total = array_sum($jumlah);
        if ($this->option('keep-finance')) $total -= $jumlah['finance_entries'];
        if (! $this->option('with-notifications')) $total -= $jumlah['notifications'];

        if ($total === 0) {
            $this->info('Tidak ada pesanan sewa. Tidak ada yang perlu dihapus.');

            return self::SUCCESS;
        }

        $this->table(['Tabel', 'Isi', 'Baris'], collect(self::LANGKAH)
            ->map(fn (array $baris) => [$baris[0], $baris[1], number_format($jumlah[$baris[0]] ?? 0, 0, ',', '.')])
            ->push(['rental_xendit_attempts', 'riwayat sesi (tidak boleh dihapus)', number_format($jumlah['rental_xendit_attempts'] ?? 0, 0, ',', '.')])
            ->push(['rental_xendit_webhook_events', 'event pembayaran (tidak boleh dihapus)', number_format($jumlah['rental_xendit_webhook_events'] ?? 0, 0, ',', '.')])
            ->push(['rental_xendit_receipts', 'bukti provider (tidak boleh dihapus)', number_format($jumlah['rental_xendit_receipts'] ?? 0, 0, ',', '.')])
            ->push(['rental_xendit_receipt_captures', 'capture provider (tidak boleh dihapus)', number_format($jumlah['rental_xendit_receipt_captures'] ?? 0, 0, ',', '.')])
            ->push(['rental_xendit_bookings', 'pembukuan provider (tidak boleh dihapus)', number_format($jumlah['rental_xendit_bookings'] ?? 0, 0, ',', '.')])
            ->push(['finance_entries', $this->option('keep-finance') ? 'catatan kas sewa (dipertahankan)' : 'catatan buku kas dari sewa', number_format($jumlah['finance_entries'] ?? 0, 0, ',', '.')])
            ->push(['notifications', $this->option('with-notifications') ? 'notifikasi pesanan sewa' : 'notifikasi pesanan (dipertahankan)', number_format($jumlah['notifications'] ?? 0, 0, ',', '.')])
            ->all());

        if ($this->option('dry-run')) {
            $this->newLine();
            $this->warn('Mode uji: tidak ada yang dihapus. Jalankan tanpa --dry-run untuk menghapus.');

            return self::SUCCESS;
        }

        if ($jumlah['rental_xendit_attempts'] > 0 || $jumlah['rental_xendit_webhook_events'] > 0
            || $jumlah['rental_xendit_receipts'] > 0 || $jumlah['rental_xendit_receipt_captures'] > 0
            || $jumlah['rental_xendit_bookings'] > 0) {
            $this->error('Purge ditolak: riwayat pembayaran Xendit harus dipertahankan dan diperiksa.');

            return self::FAILURE;
        }

        if (! $this->option('force')
            && ! $this->confirm('Hapus SEMUA pesanan sewa di atas? Tindakan ini tidak bisa dibatalkan.')) {
            $this->warn('Dibatalkan. Tidak ada yang dihapus.');

            return self::SUCCESS;
        }

        $terhapus = DB::transaction(function () use ($jumlah) {
            // Periksa lagi di transaksi sebelum mengubah voucher atau menghapus
            // data. Ini bukan pengganti prosedur menghentikan seluruh penulis.
            if ($this->hasLockedXenditHistory('rental_xendit_attempts')
                || $this->hasLockedXenditHistory('rental_xendit_webhook_events')
                || $this->hasLockedXenditHistory('rental_xendit_receipts')
                || $this->hasLockedXenditHistory('rental_xendit_receipt_captures')
                || $this->hasLockedXenditHistory('rental_xendit_bookings')) {
                throw new \RuntimeException('Purge ditolak karena terdapat riwayat pembayaran Xendit.');
            }
            $riwayat = [];
            // Kembalikan hanya kuota dari pemakaian sewa yang akan dihapus.
            // Pemakaian voucher modul lain tetap diperhitungkan.
            $pemakaian = DB::table('rental_voucher_usages')
                ->selectRaw('voucher_id, COUNT(*) as total')->groupBy('voucher_id')->get();
            foreach ($pemakaian as $usage) {
                $voucher = DB::table('vouchers')->where('id', $usage->voucher_id)->lockForUpdate()->first();
                if (! $voucher || (int) $voucher->used_count < (int) $usage->total) {
                    throw new \RuntimeException('Jumlah pemakaian voucher tidak konsisten. Tidak ada data yang dihapus; periksa data sebelum mencoba lagi.');
                }
                DB::table('vouchers')->where('id', $usage->voucher_id)
                    ->update(['used_count' => (int) $voucher->used_count - (int) $usage->total]);
            }
            foreach (self::LANGKAH as [$tabel, $keterangan]) {
                // Hanya tabel demo yang opsional pada instalasi pramigrasi.
                $riwayat[$tabel] = $tabel === 'rental_demo_payment_links' && ! Schema::hasTable($tabel)
                    ? 0 : DB::table($tabel)->delete();
            }

            if (! $this->option('keep-finance')) {
                $riwayat['finance_entries'] = DB::table('finance_entries')
                    ->whereIn('source_type', ['rental_payment', 'rental_refund'])
                    ->delete();
            }

            if ($this->option('with-notifications')) {
                $riwayat['notifications'] = DB::table('notifications')
                    ->where('type', RentalUpdate::class)->delete();
            }

            return $riwayat;
        });

        $this->newLine();
        foreach ($terhapus as $tabel => $baris) {
            $this->line(sprintf('  %-34s %s baris', $tabel, number_format($baris, 0, ',', '.')));
        }

        $this->newLine();
        $this->info('Pesanan sewa dikosongkan. Katalog, voucher, universitas, dan akun tidak berubah.');
        $this->line('Berkas bukti, pratinjau dan referensi di storage tidak dihapus oleh perintah ini.');
        $this->line('Langkah berikutnya: buka /admin/sewa untuk memastikan daftar kosong, lalu mulai pesanan uji dari katalog.');

        return self::SUCCESS;
    }

    /**
     * Hitung isi tiap tabel sebelum menghapus, supaya laporan dan konfirmasi
     * menyebut angka yang sebenarnya — bukan perkiraan.
     *
     * @return array<string, int>
     */
    private function hitung(): array
    {
        $jumlah = [];
        foreach (self::LANGKAH as [$tabel]) {
            $jumlah[$tabel] = $tabel === 'rental_demo_payment_links' && ! Schema::hasTable($tabel)
                ? 0 : (int) DB::table($tabel)->count();
        }
        $jumlah['rental_xendit_attempts'] = $this->countXenditHistory('rental_xendit_attempts');
        $jumlah['rental_xendit_webhook_events'] = $this->countXenditHistory('rental_xendit_webhook_events');
        $jumlah['rental_xendit_receipts'] = $this->countXenditHistory('rental_xendit_receipts');
        $jumlah['rental_xendit_receipt_captures'] = $this->countXenditHistory('rental_xendit_receipt_captures');
        $jumlah['rental_xendit_bookings'] = $this->countXenditHistory('rental_xendit_bookings');
        $jumlah['notifications'] = (int) DB::table('notifications')->where('type', RentalUpdate::class)->count();
        $jumlah['finance_entries'] = (int) DB::table('finance_entries')
            ->whereIn('source_type', ['rental_payment', 'rental_refund'])
            ->count();

        return $jumlah;
    }

    private function countXenditHistory(string $table): int
    {
        try {
            return (int) DB::table($table)->count();
        } catch (QueryException $error) {
            if (XenditTableMissing::matches($error, DB::connection()->getDriverName(), $table)) {
                return 0;
            }

            throw $error;
        }
    }

    private function hasLockedXenditHistory(string $table): bool
    {
        try {
            return DB::table($table)->orderBy('id')->lockForUpdate()->first(['id']) !== null;
        } catch (QueryException $error) {
            if (XenditTableMissing::matches($error, DB::connection()->getDriverName(), $table)) {
                return false;
            }

            throw $error;
        }
    }
}
