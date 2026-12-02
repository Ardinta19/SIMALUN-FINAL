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
     * Alias `withCount` → label chip, urut menurut kepentingan: uang yang
     * ditolak lebih dulu, lalu pembayaran pertama yang belum dikirim, lalu
     * ongkos, lalu desain. Semuanya tindakan pelanggan — chip ini hanya
     * menyebut hal yang bisa ia kerjakan sendiri.
     */
    public const CHIPS = [
        'rejected_payment_count' => 'Kirim ulang bukti bayar',
        'unpaid_units_count' => 'Kirim bukti bayar',
        'awaiting_transport_count' => 'Setujui ongkos',
        'awaiting_design_count' => 'Tinjau desain',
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
            'units as unpaid_units_count' => fn ($q) => $q->awaitingFirstPayment(),
            'units as awaiting_transport_count' => fn ($q) => $q->awaitingTransportApproval(),
            'units as awaiting_design_count' => fn ($q) => $q->awaitingDesignReview(),
        ];
    }

    /**
     * Satu chip untuk daftar pesanan: siapa yang ditunggu pesanan ini.
     *
     * Daftar pesanan sengaja tidak memuat unit lengkap (hanya id, nama, varian)
     * supaya 20 kartu tetap ringan. Jadi di sini yang dibaca adalah angka
     * `withCount` — bukan `UnitJourney::for()`, yang butuh unit lengkap.
     * Kosakata dan urutannya tetap milik `UnitJourney` supaya daftar dan
     * halaman unit tidak pernah memakai kata berbeda untuk keadaan yang sama.
     *
     * Bila tidak ada satu pun keadaan yang menuntut tindakan, chip tidak
     * ditampilkan: pesanan yang sedang dikerjakan tidak perlu label.
     *
     * @return array{actor: string, vocabulary: string, label: string, jumlah: int, tone: string}|null
     */
    public static function chip(object $pesanan): ?array
    {
        $aksi = self::fromCounts($pesanan);

        if ($aksi !== []) {
            return [
                'actor' => UnitJourney::CUSTOMER,
                'vocabulary' => UnitJourney::VOCABULARY[UnitJourney::CUSTOMER],
                'label' => $aksi[0]['label'],
                'jumlah' => $aksi[0]['jumlah'],
                'tone' => 'kamu',
            ];
        }

        $pending = (int) ($pesanan->pending_units_count ?? 0);
        $confirmed = (int) ($pesanan->confirmed_units_count ?? 0);
        $selesai = (int) ($pesanan->done_units_count ?? 0);
        $batal = (int) ($pesanan->cancelled_units_count ?? 0);
        $total = (int) ($pesanan->units_count ?? 0);

        if ($pending > 0) {
            return self::chipAdmin('Konfirmasi unit', $pending);
        }

        $berjalan = $confirmed - $selesai;

        if ($berjalan > 0) {
            /*
             * Bukan "Menunggu admin" lagi. Chip daftar tidak dapat membuktikan
             * siapa yang ditunggu untuk unit yang sudah dikonfirmasi tetapi
             * belum lunas (membandingkan nominal di `withCount` butuh subkueri
             * agregat). Menulis "Menunggu admin" di situ berarti mengulang bug
             * yang sedang diperbaiki; "Sedang berjalan" selalu benar, dan
             * halaman pesanan menyebut langkah tepatnya.
             */
            $label = (int) ($pesanan->working_units_count ?? 0) > 0 ? 'Pengerjaan papan' : 'Penyerahan papan';

            return [
                'actor' => UnitJourney::NONE,
                'vocabulary' => 'Sedang berjalan',
                'label' => $label,
                'jumlah' => $berjalan,
                'tone' => 'jalan',
            ];
        }

        if ($total > 0 && $selesai === $total) {
            return [
                'actor' => UnitJourney::NONE,
                'vocabulary' => 'Selesai',
                'label' => 'Semua papan sudah kembali',
                'jumlah' => $selesai,
                'tone' => 'selesai',
            ];
        }

        if ($total > 0 && $batal === $total) {
            return [
                'actor' => UnitJourney::NONE,
                'vocabulary' => 'Dibatalkan',
                'label' => 'Tidak ada tindakan',
                'jumlah' => $batal,
                'tone' => 'batal',
            ];
        }

        return null;
    }

    /** @return array{actor: string, vocabulary: string, label: string, jumlah: int, tone: string} */
    private static function chipAdmin(string $label, int $jumlah): array
    {
        return [
            'actor' => UnitJourney::ADMIN,
            'vocabulary' => UnitJourney::VOCABULARY[UnitJourney::ADMIN],
            'label' => $label,
            'jumlah' => $jumlah,
            'tone' => 'admin',
        ];
    }
}
