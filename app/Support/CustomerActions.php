<?php

namespace App\Support;

use App\Models\RentalOrderUnit;

/**
 * "Menunggu tindakanmu" — satu daftar keadaan yang menunggu pelanggan.
 *
 * Latar belakang: beranda pelanggan sudah menghitung empat keadaan yang
 * menunggu jawaban pelanggan (setujui ongkos, tinjau desain, bukti bayar
 * ditolak, belum lunas), tetapi **daftar pesanan** tidak menunjukkannya sama
 * sekali. Pelanggan harus membuka pesanan satu per satu hanya untuk tahu
 * apakah ada yang perlu ia kerjakan — persis pertanyaan yang berakhir di
 * WhatsApp admin.
 *
 * Kelas ini memegang label dan urutannya. Angkanya datang dari `withCount`
 * pada query daftar pesanan (scope di `RentalOrderUnit`), jadi tidak ada unit
 * yang perlu dimuat hanya untuk menghitung keadaan ini.
 *
 * Kunci di sini sengaja sama dengan nama alias `withCount` supaya tidak ada
 * pemetaan kedua yang bisa melenceng.
 *
 * Catatan pemisahan tugas (T6 di docs/AUDIT-59.md §33): beranda pelanggan
 * masih menghitung keadaannya sendiri dari relasi yang sudah dimuat, lengkap
 * dengan jangkar ke bagian unit. Penyatuannya belum dikerjakan karena halaman
 * itu tidak dapat diuji di lingkungan tanpa basis data.
 */
final class CustomerActions
{
    /**
     * Alias `withCount` → label chip, urut menurut kepentingan:
     * uang yang ditolak lebih dulu, lalu ongkos, lalu desain.
     */
    public const CHIPS = [
        'rejected_payment_count' => 'Bukti pembayaran ditolak',
        'awaiting_transport_count' => 'Ongkos menunggu persetujuanmu',
        'awaiting_design_count' => 'Desain menunggu tinjauanmu',
    ];

    /**
     * Keadaan yang menunggu tindakan pelanggan pada satu pesanan.
     *
     * @return array<int, array{kunci: string, label: string, jumlah: int}>
     */
    public static function fromCounts(object $pesanan): array
    {
        $hasil = [];

        foreach (self::CHIPS as $kunci => $label) {
            $jumlah = (int) ($pesanan->{$kunci} ?? 0);

            if ($jumlah > 0) {
                $hasil[] = ['kunci' => $kunci, 'label' => $label, 'jumlah' => $jumlah];
            }
        }

        return $hasil;
    }

    /**
     * Alias `withCount` yang harus dipasang pada query daftar pesanan.
     *
     * @return array<string, callable>
     */
    public static function counts(): array
    {
        return [
            'units as rejected_payment_count' => fn ($q) => $q->withRejectedPayment(),
            'units as awaiting_transport_count' => fn ($q) => $q->awaitingTransportApproval(),
            'units as awaiting_design_count' => fn ($q) => $q->awaitingDesignReview(),
        ];
    }
}
