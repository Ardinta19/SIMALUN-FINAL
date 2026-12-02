<?php

namespace App\Support;

use App\Models\RentalOrderUnit;

/**
 * Perjalanan satu unit: sekarang bola di tangan siapa, apa satu hal berikutnya,
 * mengapa, dan sampai kapan.
 *
 * Sebelum ini, jawaban atas pertanyaan itu tersebar di empat tempat yang tidak
 * pernah dijamin sama: panel "Langkah berikutnya" di halaman unit (Blade
 * bercabang panjang), `CustomerActions` (chip daftar pesanan), `AdminQueues`
 * (pil antrean admin), dan `admin-next-step` (panel admin). Pelanggan bisa
 * membaca "Menunggu tindakanmu" sementara admin melihat "tidak ada tugas".
 *
 * Kelas ini menjawab dengan SATU daftar aturan berurutan. Aturan pertama yang
 * cocok menang; tidak pernah ada dua jawaban. Hasilnya dipakai oleh:
 *
 *  - blok "Langkah berikutnya" di halaman unit pelanggan (`_journey.blade.php`);
 *  - chip status di daftar pesanan pelanggan;
 *  - kepala panel "langkah berikutnya" di halaman pesanan admin;
 *  - antrean admin, lewat `AdminQueues` yang membaca keadaan yang sama.
 *
 * Inti penilaiannya murni (`fromFacts()`), jadi bisa diuji tanpa basis data —
 * penting karena repo ini tidak menjalankan DB di lingkungan uji.
 */
final class UnitJourney
{
    /** Siapa yang harus bergerak sekarang. */
    public const CUSTOMER = 'customer';
    public const ADMIN = 'admin';
    public const NONE = 'none';

    /** Kosakata pelanggan: siapa yang ditunggu, bukan istilah basis data. */

    /**
     * Tombol pengerjaan per tahap — label yang sama dipakai panel admin dan
     * halaman unit. Dulu panel admin menyimpan tabelnya sendiri
     * (`$nextStepLabels`), sehingga menambah satu tahap berarti menyunting dua
     * tempat dan mudah tertinggal.
     */
    public const PROGRESS_ACTIONS = [
        'waiting' => ['key' => 'start_work', 'label' => 'Mulai pengerjaan'],
        'production' => ['key' => 'mark_ready', 'label' => 'Tandai siap diserahkan'],
        'ready' => ['key' => 'hand_over', 'label' => 'Tandai sudah diserahkan'],
        'handed_over' => ['key' => 'mark_return', 'label' => 'Tandai sudah dikembalikan'],
    ];
    public const VOCABULARY = [
        self::CUSTOMER => 'Menunggu kamu',
        self::ADMIN => 'Menunggu admin',
        self::NONE => 'Tidak ada tindakan',
    ];

    /**
     * Kosakata yang sama dari sudut pandang admin. "Menunggu kamu" di halaman
     * admin berarti "menunggu pelanggan", dan "Menunggu admin" berarti
     * "giliranmu" — tanpa pemetaan ini, panel admin akan menyapa dirinya
     * sendiri dengan kata "kamu".
     */
    public const VOCABULARY_ADMIN = [
        self::CUSTOMER => 'Menunggu pelanggan',
        self::ADMIN => 'Giliranmu',
        self::NONE => 'Selesai',
    ];

    /**
     * Kalimat yang dibaca PELANGGAN ketika bola di tangan admin.
     *
     * Label di `fromFacts()` ditulis sebagai kalimat kerja ("Unggah pratinjau
     * desain") karena itu yang dibutuhkan panel admin. Kalau kalimat itu
     * dicetak apa adanya di halaman pelanggan, pembaca merasa disuruh
     * mengerjakan tugas admin. Peta ini hanya mengubah cara menyebutnya —
     * bukan aturannya.
     */
    public const CUSTOMER_WAITING = [
        'confirm' => 'Menunggu konfirmasi admin',
        'schedule_decide' => 'Menunggu persetujuan jadwal baru',
        'transport_quote' => 'Menunggu penawaran ongkos',
        'design_upload' => 'Menunggu pratinjau desain',
        'payment_verify' => 'Bukti pembayaran sedang diperiksa',
        'start_work' => 'Menunggu pengerjaan dimulai',
        'mark_ready' => 'Papan sedang dikerjakan',
        'hand_over' => 'Menunggu serah terima',
        'mark_return' => 'Menunggu pengembalian papan',
    ];

    /** Judul untuk pelanggan: kalimat kerja bila gilirannya, kalimat menunggu bila bukan. */
    public static function customerLabel(array $journey): string
    {
        if (($journey['actor'] ?? self::NONE) !== self::ADMIN) {
            return (string) ($journey['label'] ?? '');
        }

        return self::CUSTOMER_WAITING[$journey['key'] ?? ''] ?? (string) ($journey['label'] ?? '');
    }

    /** Kosakata untuk satu audiens (`customer` atau `admin`). */
    public static function vocabularyFor(string $actor, string $audiens = 'customer'): string
    {
        $daftar = $audiens === 'admin' ? self::VOCABULARY_ADMIN : self::VOCABULARY;

        return $daftar[$actor] ?? $daftar[self::NONE];
    }

    /**
     * Satu unit → keadaan perjalanannya.
     *
     * @param  UnitPaymentState|null  $bayar  hasil hitung pembayaran bila sudah ada
     * @return array<string, mixed>
     */
    public static function for(RentalOrderUnit $unit, ?UnitPaymentState $bayar = null, bool $sudahDirating = false): array
    {
        return self::fromFacts(self::facts($unit, $bayar, $sudahDirating));
    }

    /**
     * Kumpulkan fakta dari model. Semua kueri tambahan dijaga `loadMissing`
     * supaya daftar yang sudah memuat relasinya tidak menembak kueri baru.
     *
     * @return array<string, mixed>
     */
    public static function facts(RentalOrderUnit $unit, ?UnitPaymentState $bayar = null, bool $sudahDirating = false): array
    {
        // `scheduleRequests` hanya dimuat bila tabelnya ada: relasi ke tabel yang
        // belum dimigrasi akan menggagalkan seluruh perhitungan journey.
        $relasi = ['order', 'previews', 'payments.refunds', 'transportQuoteEvents', 'cancellationEvents'];
        if (\App\Models\RentalUnitScheduleRequest::tersedia()) {
            $relasi[] = 'scheduleRequests';
        }
        $unit->loadMissing($relasi);

        $bayar ??= UnitPaymentState::for($unit);

        $previews = $unit->previews->sortBy('version')->values();
        $terakhir = $previews->last();
        $adaPratinjau = $terakhir !== null;
        $menungguTinjauan = $adaPratinjau && $terakhir->status === 'pending';
        $revisiDiminta = $adaPratinjau && $terakhir->status === 'revision';
        $pembayaranDitolak = $unit->payments->contains(fn ($bayar) => $bayar->status === 'rejected');

        // Permintaan pembatalan oleh pelanggan yang belum diputuskan admin
        // dicatat sebagai peristiwa `request` (tanpa kolom baru).
        $eventBatal = $unit->cancellationEvents->last();
        $permintaanBatal = $eventBatal !== null
            && $eventBatal->action === 'request'
            && $unit->status !== 'cancelled';

        // Pengajuan ubah jadwal yang belum diputuskan. Tanggal unit TIDAK
        // berubah selama pengajuan menunggu; yang berubah hanya siapa yang
        // harus bergerak.
        // Pengajuan yang masih menunggu. Setelah papan diserahkan tanggal tidak
        // bisa dipindahkan lagi, jadi pengajuan seperti itu tidak boleh tampil
        // sebagai "langkah berikutnya" admin.
        $permintaanJadwal = in_array($unit->progress ?: 'waiting', ['handed_over', 'returned'], true)
            ? null
            : $unit->pendingScheduleRequest();

        $hariIni = now('Asia/Jakarta')->toDateString();

        return [
            'status' => (string) $unit->status,
            'progress' => (string) $unit->progress,
            'transport_required' => $unit->transportRequired(),
            'transport_quote' => $unit->transport_quote === null ? null : (int) $unit->transport_quote,
            'transport_approved' => $unit->transport_approved_at !== null,
            'has_preview' => $adaPratinjau,
            'preview_pending' => $menungguTinjauan,
            'preview_revision' => $revisiDiminta,
            'preview_version' => $adaPratinjau ? (int) $terakhir->version : null,
            'design_approved' => $unit->designApprovedForProduction(),
            'design_overridden' => (bool) $unit->designOverrideActive(),
            'payment_rejected' => $pembayaranDitolak,
            'payment_pending' => $bayar->pendingAmount > 0,
            'payable' => $bayar->payable,
            'outstanding' => $bayar->outstanding(),
            'net_paid' => $bayar->netPaid,
            'can_submit' => $bayar->canSubmit,
            'late_eligible' => $bayar->lateEligible,
            'cancel_requested' => $permintaanBatal,
            'schedule_pending' => $permintaanJadwal !== null,
            'schedule_dates' => $permintaanJadwal === null ? null : [
                'starts_on' => $permintaanJadwal->requested_starts_on->toDateString(),
                'event_on' => $permintaanJadwal->requested_event_on->toDateString(),
                'ends_on' => $permintaanJadwal->requested_ends_on->toDateString(),
            ],
            'cancel_code' => $unit->cancel_code,
            'cancel_responsibility' => $unit->cancel_responsibility,
            'rated' => $sudahDirating,
            'starts_on' => $unit->starts_on?->toDateString(),
            'ends_on' => $unit->ends_on?->toDateString(),
            'event_on' => $unit->event_on?->toDateString(),
            'hari_ini' => $hariIni,
            'confirmation_deadline' => $unit->order?->confirmation_deadline?->toIso8601String(),
            'design_deadline' => $bayar->designDeadline?->toIso8601String(),
            'payment_deadline' => ($bayar->graceDeadline ?? $bayar->graceDeadlineBatas)?->toIso8601String(),
        ];
    }

    /**
     * Inti penilaian. Urutan 13 aturan dari `docs/ALUR-PESANAN-USULAN.md` §2,
     * dengan satu pemecahan yang lebih jujur: "ongkos wajib" dipisah menjadi
     * "admin belum menawar" (admin) dan "penawaran belum disetujui" (pelanggan).
     * Tanpa pemecahan itu, unit yang belum ditawar akan menyuruh pelanggan
     * menyetujui sesuatu yang belum ada.
     *
     * @param  array<string, mixed>  $f
     * @return array<string, mixed>
     */
    public static function fromFacts(array $f): array
    {
        $f += [
            'status' => 'confirmed', 'progress' => 'waiting',
            'transport_required' => false, 'transport_quote' => null, 'transport_approved' => false,
            'has_preview' => false, 'preview_pending' => false, 'preview_revision' => false, 'preview_version' => null,
            'design_approved' => false, 'design_overridden' => false,
            'payment_rejected' => false, 'payment_pending' => false,
            'payable' => null, 'outstanding' => null, 'net_paid' => 0,
            'can_submit' => false, 'late_eligible' => false,
            'cancel_requested' => false, 'cancel_code' => null, 'cancel_responsibility' => null,
            'schedule_pending' => false, 'schedule_dates' => null,
            'rated' => false, 'starts_on' => null, 'ends_on' => null, 'event_on' => null,
            'hari_ini' => null, 'confirmation_deadline' => null, 'design_deadline' => null, 'payment_deadline' => null,
        ];

        $tahap = array_search($f['progress'], RentalLabels::PROGRESS_STEPS, true);
        $tahapIndex = $tahap === false ? 1 : (int) $tahap + 1;
        $tahapLabel = RentalLabels::progress((string) $f['progress']);

        $dasar = [
            'stage_index' => $tahapIndex,
            'stage_total' => count(RentalLabels::PROGRESS_STEPS),
            'stage_label' => $tahapLabel,
        ];

        $buat = static function (
            int $rule,
            string $key,
            string $actor,
            string $label,
            string $why,
            ?string $action = null,
            ?array $deadline = null,
            string $tone = 'jalan',
        ) use ($dasar): array {
            return $dasar + [
                'rule' => $rule,
                'key' => $key,
                'actor' => $actor,
                'vocabulary' => self::VOCABULARY[$actor],
                'label' => $label,
                'why' => $why,
                'action' => $action,
                'deadline' => $deadline['nilai'] ?? null,
                'deadline_label' => $deadline['label'] ?? null,
                'deadline_teks' => $deadline['teks'] ?? null,
                'tone' => $tone,
                'waiting_customer' => $actor === self::CUSTOMER,
                'waiting_admin' => $actor === self::ADMIN,
                'selesai' => $actor === self::NONE,
            ];
        };

        // 1. Dibatalkan.
        if ($f['status'] === 'cancelled') {
            $kode = (string) $f['cancel_code'];
            $why = match ($kode) {
                'payment_timeout' => $f['late_eligible']
                    ? 'Tenggat pelunasan terlewat. Pelanggan masih boleh mengirim bukti selama masa tenggang.'
                    : 'Tenggat pelunasan terlewat dan masa tenggang sudah berakhir.',
                'customer_request' => 'Unit dibatalkan atas permintaan pelanggan.',
                default => $f['cancel_responsibility'] === 'seller'
                    ? 'Dibatalkan karena kendala dari penjual. Bila ada pembayaran, admin menindaklanjuti pengembalian dana.'
                    : 'Unit ini dibatalkan.',
            };

            return $buat(
                1, 'cancelled', self::NONE, 'Dibatalkan', $why,
                $f['late_eligible'] ? 'payment-submit' : 'reorder',
                null, 'batal'
            );
        }

        // 2. Menunggu konfirmasi admin.
        if ($f['status'] === 'pending') {
            return $buat(
                2, 'confirm', self::ADMIN, 'Konfirmasi unit',
                'Tanggal sudah ditahan, tetapi belum dipastikan. Pelanggan tidak perlu berbuat apa pun sampai admin memutuskan.',
                'confirm',
                self::deadline($f['confirmation_deadline'], 'Batas konfirmasi')
            );
        }

        // 3. Ada pengajuan ubah jadwal yang menunggu keputusan admin.
        //
        // Diletakkan sebelum ongkos dan desain: tanggal menentukan semuanya —
        // ongkos dan jadwal kerja dihitung dari tanggal, jadi menyetujui
        // tanggal lebih dulu mencegah pekerjaan dilakukan untuk tanggal yang
        // akhirnya batal.
        if ($f['schedule_pending']) {
            $tanggal = $f['schedule_dates'] ?? [];
            $periode = ($tanggal['starts_on'] ?? '') === '' ? '' : self::tanggal($tanggal['starts_on'])
                .'–'.self::tanggal((string) ($tanggal['ends_on'] ?? $tanggal['starts_on']));

            return $buat(
                3, 'schedule_decide', self::ADMIN, 'Setujui ubah jadwal',
                'Pelanggan mengajukan jadwal baru '.$periode.'. Tanggal lama tetap berlaku sampai diputuskan.',
                'schedule-decide'
            );
        }

        // 3a. Ongkos wajib, admin belum menawar.
        if ($f['transport_required'] && $f['transport_quote'] === null) {
            return $buat(
                3, 'transport_quote', self::ADMIN, 'Kirim penawaran ongkos',
                'Unit ini minta diantar atau dijemput. Selama ongkos belum ditawar, tagihan belum bisa dihitung.',
                'transport-quote'
            );
        }

        // 3b. Ongkos sudah ditawar, pelanggan belum menyetujui.
        if ($f['transport_required'] && ! $f['transport_approved']) {
            return $buat(
                4, 'transport_approve', self::CUSTOMER, 'Setujui ongkos',
                'Penawaran ongkos Rp '.number_format((int) $f['transport_quote'], 0, ',', '.').' menunggu persetujuan pelanggan.',
                'transport-approve'
            );
        }

        // 4. Pratinjau menunggu tinjauan pelanggan.
        if ($f['preview_pending']) {
            $versi = $f['preview_version'] === null ? '' : ' versi '.$f['preview_version'];

            return $buat(
                5, 'design_review', self::CUSTOMER, 'Tinjau pratinjau desain',
                'Pratinjau'.$versi.' belum disetujui pelanggan.'
                .($f['design_overridden'] ? ' Pengerjaan sudah dimulai admin karena batas respons lewat.' : ''),
                'design-review',
                self::deadline($f['design_deadline'], 'Batas respons desain')
            );
        }

        // 5. Belum ada pratinjau, atau revisi diminta sementara pengerjaan belum mulai.
        if ($f['progress'] === 'waiting' && (! $f['has_preview'] || $f['preview_revision'])) {
            return $buat(
                6, 'design_upload', self::ADMIN,
                $f['preview_revision'] ? 'Unggah pratinjau revisi' : 'Unggah pratinjau desain',
                $f['preview_revision']
                    ? 'Pelanggan meminta revisi, dan belum ada pratinjau baru untuknya.'
                    : 'Pelanggan belum menerima pratinjau apa pun sejak unit dikonfirmasi.',
                'design-upload'
            );
        }

        // 6. Bukti pembayaran ditolak.
        if ($f['payment_rejected']) {
            return $buat(
                7, 'payment_retry', self::CUSTOMER, 'Kirim ulang bukti bayar',
                'Bukti pembayaran terakhir ditolak. Pelanggan perlu mengirim ulang bukti yang benar.',
                'payment-submit'
            );
        }

        // 7. Bukti menunggu pemeriksaan admin.
        if ($f['payment_pending']) {
            return $buat(
                8, 'payment_verify', self::ADMIN, 'Verifikasi bukti bayar',
                'Ada bukti pembayaran yang belum diperiksa. Papan belum bisa diserahkan sebelum ini beres.',
                'payment-verify'
            );
        }

        // 8. Tagihan belum tertutup & pelanggan masih boleh membayar.
        $sisa = $f['outstanding'];
        if ($sisa !== null && $sisa > 0 && $f['can_submit']) {
            return $buat(
                9, 'payment_submit', self::CUSTOMER, 'Kirim bukti bayar',
                'Sisa tagihan Rp '.number_format((int) $sisa, 0, ',', '.')
                .'. Pembayaran pertama minimal '.DepositPolicy::labelFor((int) ($f['payable'] ?? $sisa))
                .' ('.DepositPolicy::PERCENT.'% dari total); pelunasan sekaligus juga boleh.',
                'payment-submit',
                self::deadline($f['payment_deadline'], 'Batas pelunasan')
            );
        }

        // 9–12. Pengerjaan sampai pengembalian: bola di tangan admin.
        if ($f['progress'] === 'waiting') {
            return $buat(
                10, 'start_work', self::ADMIN, 'Mulai pengerjaan',
                'Desain sudah disetujui, tetapi pengerjaan belum ditandai mulai. Pelanggan menunggu kabar itu.',
                'start-work'
            );
        }

        if ($f['progress'] === 'production') {
            return $buat(
                11, 'mark_ready', self::ADMIN, 'Tandai siap diserahkan',
                'Papan sedang dikerjakan. Tandai setelah benar-benar selesai.',
                'mark-ready'
            );
        }

        if ($f['progress'] === 'ready') {
            $lunas = $sisa !== null && $sisa <= 0;

            return $buat(
                12, 'hand_over', self::ADMIN, 'Tandai sudah diserahkan',
                $lunas
                    ? 'Pembayaran lunas, jadi serah terima boleh dicatat sekarang.'
                    : 'Tagihan belum lunas. Verifikasi pembayaran lebih dulu sebelum menyerahkan papan.',
                'mark-handover'
            );
        }

        if ($f['progress'] === 'handed_over') {
            $lewat = self::hariSejak($f['ends_on'], $f['hari_ini']);
            $why = 'Papan sudah di tangan pelanggan. Tandai setelah papan benar-benar kembali.';

            if ($lewat !== null && $lewat > 0) {
                $why = 'Lewat '.$lewat.' hari dari tanggal kembali. Hubungi pelanggan lebih dulu, lalu tandai setelah papan diterima.';
            }

            return $buat(13, 'mark_return', self::ADMIN, 'Tandai sudah dikembalikan', $why, 'mark-return');
        }

        // 13. Sudah kembali: sisanya pelanggan (rating), sekali saja.
        if ($f['progress'] === 'returned') {
            if ($f['rated']) {
                return $buat(14, 'done', self::NONE, 'Selesai', 'Papan sudah kembali dan penilaianmu sudah tersimpan.', null, null, 'selesai');
            }

            return $buat(
                14, 'rating', self::CUSTOMER, 'Beri rating',
                'Papan sudah kembali. Penilaianmu membantu pelanggan lain memilih papan.',
                'rating', null, 'selesai'
            );
        }

        return $buat(99, 'unknown', self::NONE, 'Tidak ada tindakan', 'Keadaan unit ini belum dikenali.', null, null, 'selesai');
    }

    /**
     * Selisih hari (tanggal) tanpa jam; null bila salah satu kosong.
     *
     * Memakai `DateTimeImmutable`, bukan Carbon: inti penilaian kelas ini harus
     * bisa dijalankan tanpa Laravel (pemeriksa berkas di `tools/` dan suite
     * tanpa basis data), dan keduanya butuh hasil yang sama persis.
     */
    /** "10/12/2026" dari "2026-12-10"; dipakai kalimat sebab. */
    private static function tanggal(string $iso): string
    {
        return (new \DateTimeImmutable(substr($iso, 0, 10)))->format('d/m/Y');
    }

    private static function hariSejak(?string $tanggal, ?string $sekarang): ?int
    {
        if ($tanggal === null || $sekarang === null) {
            return null;
        }

        $mulai = new \DateTimeImmutable(substr($tanggal, 0, 10));
        $akhir = new \DateTimeImmutable(substr($sekarang, 0, 10));

        return (int) $mulai->diff($akhir)->format('%r%a');
    }

    /**
     * Tenggat terdekat, sudah dalam teks WIB siap cetak.
     *
     * @return array{nilai: ?string, label: ?string, teks: ?string}|null
     */
    private static function deadline(?string $iso, string $sebutan): ?array
    {
        if ($iso === null) {
            return null;
        }

        $waktu = (new \DateTimeImmutable($iso))->setTimezone(new \DateTimeZone('Asia/Jakarta'));

        return [
            'nilai' => $waktu->format(\DateTimeInterface::ATOM),
            'label' => $sebutan,
            'teks' => $waktu->format('d/m/Y H:i').' WIB',
        ];
    }
}
