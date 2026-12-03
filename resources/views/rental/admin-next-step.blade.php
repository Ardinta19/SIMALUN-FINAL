{{--
|--------------------------------------------------------------------------
| Panel "Langkah berikutnya" per unit (putaran 43)
|--------------------------------------------------------------------------
| Dulu tindakan utama admin — memajukan pengerjaan — tersembunyi di dalam
| <details> "Riwayat dan perkembangan" di dasar kartu unit. Admin harus
| menggulir, membuka lipatan, lalu mencari tombolnya. Konfirmasi unit dan
| melanjutkan unit yang batal juga terpencar di tempat lain.
|
| Panel ini menyatukan semuanya di puncak kartu: satu kalimat "apa sekarang",
| satu tombol utama, plus alasan bila tombol itu belum bisa dipakai. Riwayat
| dan stepper tetap ada di lipatan bawah, tanpa tombol duplikat.
--}}
@php
    // Label tombol pengerjaan datang dari `UnitJourney::PROGRESS_ACTIONS`:
    // satu tabel untuk panel admin dan halaman pelanggan.
    $nextStep = $unit->status === 'confirmed'
        ? (\App\Support\UnitJourney::PROGRESS_ACTIONS[$unit->progress]['label'] ?? null)
        : null;

    // Alasan tombol belum bisa dipakai, dihitung dari aturan yang sama dengan
    // RentalProgressController supaya admin tidak menekan tombol lalu ditolak.
    $nextStepBlocker = null;
    $nextStepAnchor = null;
    $nextStepAnchorLabel = null;
    if ($nextStep !== null) {
        $tagihan = $unit->payableAmount();
        if ($unit->progress === 'waiting' && ! $unit->designApprovedForProduction()) {
            $nextStepBlocker = 'Pratinjau desain belum disetujui pelanggan.';
            [$nextStepAnchor, $nextStepAnchorLabel] = ['desain', 'Buka pratinjau desain'];
        } elseif ($unit->progress === 'ready') {
            if (! $unit->designApprovedForProduction()) {
                $nextStepBlocker = 'Desain belum disetujui pelanggan.';
                [$nextStepAnchor, $nextStepAnchorLabel] = ['desain', 'Buka pratinjau desain'];
            } elseif ($tagihan === null) {
                $nextStepBlocker = 'Tagihan belum final karena ongkos belum disetujui.';
                [$nextStepAnchor, $nextStepAnchorLabel] = ['ongkos', 'Buka ongkos dan tagihan'];
            } elseif ($unit->verifiedNet() < $tagihan) {
                $nextStepBlocker = 'Pembayaran belum lunas: kurang Rp '.number_format(max(0, $tagihan - $unit->verifiedNet()), 0, ',', '.');
                [$nextStepAnchor, $nextStepAnchorLabel] = ['pembayaran', 'Buka pembayaran'];
            }
        }
    }

    $deadlinePolicy = app(\App\Services\RentalPaymentDeadline::class);
    $bisaLanjut = false;
    $alasanTidakLanjut = null;
    if ($unit->status === 'cancelled') {
        if (! in_array($unit->status_before_cancel, ['pending', 'confirmed'], true)) {
            $alasanTidakLanjut = 'Status sebelum pembatalan tidak tersedia; unit tidak dapat dilanjutkan otomatis.';
        } elseif ($unit->deposit_forfeited_at) {
            $alasanTidakLanjut = 'DP sudah dinyatakan hangus; unit tidak dapat dilanjutkan.';
        } else {
            // Batas ini sama dengan penjaga di resume(): H+1 12.00 WIB untuk
            // gagal bayar, akhir hari penerimaan untuk pembatalan lainnya.
            $batasLanjut = $unit->cancel_code === 'payment_timeout'
                ? $deadlinePolicy->graceDeadline($unit)
                : \Carbon\CarbonImmutable::parse($unit->starts_on->toDateString(), 'Asia/Jakarta')->addDay()->subSecond();
            if (now('Asia/Jakarta')->greaterThan($batasLanjut)) {
                $alasanTidakLanjut = 'Batas melanjutkan sudah terlewati.';
            } elseif ($unit->status_before_cancel === 'pending' && ! ($unit->order->confirmation_deadline?->isFuture() ?? false)) {
                $alasanTidakLanjut = 'Tenggat konfirmasi sudah terlewati atau tidak tersedia; unit tidak dapat dilanjutkan.';
            } else {
                $bisaLanjut = true;
            }
        }
    }

    // Satu jawaban untuk "apa langkah berikutnya": kelas yang sama yang dipakai
    // halaman pelanggan. Sebelumnya panel ini punya salinan aturannya sendiri,
    // jadi judulnya bisa menjanjikan tombol yang ternyata tidak bisa ditekan.
    $journey = \App\Support\UnitJourney::for($unit);
    $journeyJudul = $unit->status === 'cancelled'
        ? ($bisaLanjut ? 'Lanjutkan unit yang dibatalkan' : 'Unit dibatalkan')
        : $journey['label'];
    $journeyVocab = \App\Support\UnitJourney::vocabularyFor($journey['actor'], 'admin');

    // §7.7: panel konfirmasi menyebut sisa unit untuk tanggal ini. Stok dihitung
    // lewat `RentalAvailability` — sumber yang sama dengan penjaga konfirmasi —
    // supaya admin melihat angka yang benar-benar dipakai sistem, bukan
    // perkiraan dari jumlah pesanan di layar.
    $sisaUntukTanggal = null;
    if ($unit->status === 'pending' && $unit->starts_on && $unit->ends_on && $unit->product) {
        $sisaUntukTanggal = app(\App\Services\RentalAvailability::class)->minimumAvailable(
            $unit->product,
            $unit->starts_on->toDateString(),
            $unit->ends_on->toDateString(),
        );
    }

    // Pengajuan ubah jadwal yang belum diputuskan (§7.3). Tanggal unit belum
    // berubah; yang dibutuhkan hanya keputusan admin.
    $permintaanJadwal = $unit->pendingScheduleRequest();

    // Papan yang lewat tanggal kembali: admin diarahkan menghubungi pelanggan
    // lebih dulu, bukan langsung menandai "kembali" tanpa kabar.
    $pelangganWa = $unit->progress === 'handed_over'
        ? \App\Support\RentalWhatsApp::customerLink($unit->order, $unit)
        : null;
@endphp

<div class="adm-next {{ $nextStepBlocker ? 'adm-next--blocked' : '' }}" data-adm-reveal="next">
    <div class="adm-next__body">
        <span class="adm-kicker">Langkah berikutnya · {{ $journeyVocab }}</span>
        <p class="adm-next__title">{{ $journeyJudul }}</p>
        <p class="adm-help adm-flat">{{ $journey['why'] }}</p>
        @if($journey['deadline_label'])
            <p class="adm-help adm-flat">
                <strong>{{ $journey['deadline_label'] }}:</strong> {{ $journey['deadline_teks'] }}
            </p>
        @endif
        @if($unit->status === 'pending' && $sisaUntukTanggal !== null)
            <p class="adm-help adm-flat">
                Sisa unit untuk {{ $unit->starts_on->format('d/m/Y') }}–{{ $unit->ends_on->format('d/m/Y') }}:
                <strong>{{ $sisaUntukTanggal }}</strong> termasuk unit ini.
                @if($sisaUntukTanggal < 1)
                    <span class="adm-note adm-note--warn adm-flat">Stok untuk tanggal ini habis; konfirmasi akan ditolak sampai ada unit kembali.</span>
                @endif
            </p>
        @endif
        @if($unit->status === 'cancelled' && $bisaLanjut)
            <p class="adm-help adm-flat">
                Stok perlu dicek ulang. {{ $unit->status_before_cancel === 'pending' ? 'Unit kembali menunggu konfirmasi.' : 'Unit kembali dikonfirmasi bila pembayaran lunas dan stok tersedia.' }}
            </p>
        @endif
        @if($alasanTidakLanjut)
            <p class="adm-help adm-flat">{{ $alasanTidakLanjut }}</p>
        @endif
        @if($journey['actor'] === 'customer' && $nextStep && ! $nextStepBlocker)
            {{-- Dua hal bisa berjalan sekaligus: pelanggan membayar, admin mulai
                 mengerjakan (pengerjaan hanya mensyaratkan desain disetujui).
                 Dulu panel hanya menyebut satu, sehingga admin menunggu
                 pembayaran yang sebenarnya tidak menghalangi apa pun. --}}
            <p class="adm-help adm-flat">
                Pengerjaan tidak menunggu pelunasan: tombol <strong>{{ $nextStep }}</strong> di bawah sudah bisa dipakai sekarang.
            </p>
        @endif
        @if($nextStepBlocker)
            <p class="adm-note adm-note--warn adm-flat adm-next__blocker" id="blocker-{{ $unit->id }}">
                {{ $nextStepBlocker }}
                <a href="#{{ $nextStepAnchor }}-{{ $unit->id }}">{{ $nextStepAnchorLabel }}</a>
            </p>
        @endif
    </div>

    <div class="adm-next__action">
        @if($unit->status === 'pending')
            <form class="adm-stack" method="post" action="{{ route('admin.rental.confirm', $unit) }}">
                @csrf
                @if($unit->needsSpecialConfirmation())
                    <p class="adm-help adm-flat">Tanggal penerimaan jatuh pada atau sebelum batas konfirmasi; persetujuan khusus diperlukan.</p>
                    <label class="adm-switch">
                        <input type="checkbox" name="special_confirmation" value="1" required>
                        <span class="adm-switch__track" aria-hidden="true"></span>
                        <span>Saya menyetujui penanganan khusus untuk jadwal dekat.</span>
                    </label>
                @endif
                <div><button class="btn" type="submit">Konfirmasi unit</button></div>
            </form>
        @elseif($unit->status === 'cancelled' && $bisaLanjut)
            <form class="adm-stack" method="post" action="{{ route('admin.rental.resume', $unit) }}">
                @csrf
                <div class="adm-field">
                    <label for="resume-reason-{{ $unit->id }}">Alasan melanjutkan (tercatat di riwayat, terlihat pelanggan)</label>
                    <input id="resume-reason-{{ $unit->id }}" placeholder="Contoh: Pembayaran lunas dan unit tersedia kembali." name="reason" maxlength="500" required>
                </div>
                <div><button class="btn secondary" type="submit">Lanjutkan unit</button></div>
            </form>
        @elseif($nextStep)
            @if($permintaanJadwal)
                {{-- Keputusan jadwal di utama panel: tanggal menentukan ongkos
                     dan jadwal kerja, jadi menundanya membuat pekerjaan bisa
                     berjalan untuk tanggal yang akhirnya ditolak. --}}
                <div class="adm-next__inline">
                    <p class="adm-help adm-flat">
                        <strong>Pengajuan ubah jadwal.</strong>
                        {{ $permintaanJadwal->periodLabel() }} (acara {{ $permintaanJadwal->requested_event_on->format('d/m/Y') }}).
                        @if($permintaanJadwal->reason) Alasan pelanggan: {{ $permintaanJadwal->reason }}@endif
                    </p>
                    <p class="adm-help adm-flat">
                        Biaya sewa <strong>tidak dihitung ulang</strong> saat tanggal dipindahkan; DP dan nomor
                        pesanan tetap. Bila durasinya berubah dan harganya perlu menyesuaikan, sepakati dulu
                        dengan pelanggan.
                    </p>
                    @if($unit->bolehUbahJadwal())
                        <form class="adm-stack" method="post" action="{{ route('admin.rental.schedule.approve', $permintaanJadwal) }}">
                            @csrf
                            <div class="adm-field">
                                <label for="jadwal-note-{{ $unit->id }}">Catatan persetujuan (opsional)</label>
                                <input id="jadwal-note-{{ $unit->id }}" name="note" maxlength="500" placeholder="Contoh: Tanggal baru tersedia, ongkos menyesuaikan.">
                            </div>
                            <div><button class="btn" type="submit">Setujui jadwal baru</button></div>
                        </form>
                    @else
                        {{-- Tombol yang pasti berujung galat lebih buruk daripada tidak
                             ada tombol: tanggal sudah menjadi catatan sejarah, jadi
                             satu-satunya jalan adalah menolak agar tidak menggantung. --}}
                        <p class="adm-help adm-flat">
                            Tanggal unit ini <strong>tidak bisa diubah lagi</strong> karena papan sudah
                            diserahkan/kembali atau pesanannya dibatalkan. Tolak pengajuan supaya tidak
                            menggantung di antrean.
                        </p>
                    @endif
                    <form class="adm-stack" method="post" action="{{ route('admin.rental.schedule.reject', $permintaanJadwal) }}">
                        @csrf
                        <div class="adm-field">
                            <label for="jadwal-reject-{{ $unit->id }}">Alasan penolakan (wajib, dikirim ke pelanggan)</label>
                            <input id="jadwal-reject-{{ $unit->id }}" name="note" maxlength="500" required placeholder="Contoh: Tanggal itu sudah terpakai papan lain.">
                        </div>
                        <div><button class="btn secondary" type="submit">Tolak pengajuan</button></div>
                    </form>
                </div>
            @endif
            @if($nextStepBlocker && $nextStepAnchor === 'desain' && $unit->progress === 'waiting')
                {{-- Penghalangnya pratinjau desain: form unggahnya ditaruh di sini
                     supaya admin tidak perlu menggulir ke lipatan bawah lalu
                     kembali ke atas untuk menekan "Mulai pengerjaan". --}}
                <div class="adm-next__inline">
                    <p class="adm-help adm-flat"><strong>Unggah pratinjau di sini.</strong> Setelah pelanggan menyetujui, tombol di bawah aktif sendiri.</p>
                    @include('rental._design_upload', ['unit' => $unit, 'designPrefix' => 'next-'])
                </div>
            @endif
            <form class="adm-stack" method="post" action="{{ route('admin.rental.progress.advance', $unit) }}">
                @csrf
                <input type="hidden" name="expected_progress" value="{{ $unit->progress }}">
                <div class="adm-field">
                    <label for="next-note-{{ $unit->id }}">Catatan untuk pelanggan (opsional)</label>
                    <input id="next-note-{{ $unit->id }}" placeholder="Contoh: Rangkaian selesai dirakit, siap diantar pukul 14.00." name="note" maxlength="1000">
                </div>
                <div class="adm-row adm-row--tight">
                    <button class="btn" type="submit" @if($nextStepBlocker) disabled aria-describedby="blocker-{{ $unit->id }}" @endif>{{ $nextStep }}</button>
                    <a class="adm-btn adm-btn--ghost adm-btn--sm" href="#riwayat-{{ $unit->id }}">Riwayat</a>
                    @if($pelangganWa)
                        <a class="adm-btn adm-btn--ghost adm-btn--sm" href="{{ $pelangganWa }}" target="_blank" rel="noopener noreferrer">Hubungi pelanggan</a>
                    @endif
                </div>
            </form>
        @else
            <a class="adm-btn adm-btn--ghost adm-btn--sm" href="#riwayat-{{ $unit->id }}">Lihat riwayat</a>
        @endif
    </div>
</div>
