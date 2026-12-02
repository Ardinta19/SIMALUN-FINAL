{{--
|--------------------------------------------------------------------------
| Ubah jadwal (§7.3)
|--------------------------------------------------------------------------
| Acara yang bergeser adalah kejadian biasa, tetapi dulu satu-satunya jalan
| adalah membatalkan unit (DP hangus) lalu memesan ulang. Bagian ini
| mengajukan tanggal baru tanpa menyentuh nomor pesanan dan DP: tanggal hanya
| berubah setelah admin menyetujui, dan selama menunggu tanggal lama tetap sah.
|
| Variabel dari halaman induk: $unit, $order.
--}}
@php
    // Tabel pengajuan bisa belum dimigrasi (kode ditarik lebih dulu daripada
    // migrasinya). Bagian ini lalu tidak tampil sama sekali — bukan 500.
    $tabelJadwalAda = \App\Models\RentalUnitScheduleRequest::tersedia();
    $permintaanJadwal = $tabelJadwalAda ? $unit->pendingScheduleRequest() : null;
    $terakhirJadwal = $tabelJadwalAda ? $unit->scheduleRequests->first() : null;
    $bolehAjukanJadwal = $unit->bolehUbahJadwal();
    $jendelaJadwal = \App\Services\RentalAvailability::bookingWindow();
    $galatJadwal = $errors->hasAny(['jadwal', 'starts_on', 'event_on', 'ends_on', 'reason']);

    // Penolakan yang baru saja terjadi ikut membuka bagian ini. Tanpa itu,
    // pelanggan datang ke halaman dan hanya melihat lipatan tertutup — padahal
    // jawaban yang ditunggunya ada di dalam.
    $baruDitolak = $terakhirJadwal !== null
        && $terakhirJadwal->status === \App\Models\RentalUnitScheduleRequest::REJECTED
        && $terakhirJadwal->decided_at !== null
        && $terakhirJadwal->decided_at->gt(now('Asia/Jakarta')->subDays(7));
@endphp
@if($bolehAjukanJadwal || $terakhirJadwal)
    <details class="unit-section" id="jadwal-{{ $unit->id }}"
             @if($permintaanJadwal || $galatJadwal || $baruDitolak) open @endif>
        <summary>Ubah jadwal</summary>
        <p class="muted">Acara bergeser? Ajukan tanggal baru di sini. Nomor pesanan dan DP tetap; tanggal lama tetap berlaku sampai admin menyetujui.</p>
        <p>Jadwal sekarang: <span data-live-dates>@include('rental.unit._dates')</span></p>

        @if($permintaanJadwal && ! $bolehAjukanJadwal)
            {{-- Pengajuan telanjur dibuat, lalu unitnya selesai atau dibatalkan.
                 Jangan biarkan pelanggan menunggu jawaban yang tidak akan datang. --}}
            <p class="notice">
                Tanggal unit ini sudah tidak bisa diubah lagi (papan sudah diserahkan atau
                pesanannya dibatalkan), jadi pengajuan {{ $permintaanJadwal->periodLabel() }}
                tidak akan disetujui. Kamu bisa menariknya sekarang.
            </p>
            <form method="post" action="{{ route('rental.schedule.withdraw', $permintaanJadwal) }}">
                @csrf
                <p><button type="submit" class="btn secondary">Tarik pengajuan ini</button></p>
            </form>
        @elseif($permintaanJadwal)
            <div class="card body bk-row-card">
                <p><strong>Menunggu keputusan admin.</strong> Diajukan: {{ $permintaanJadwal->periodLabel() }} (acara {{ $permintaanJadwal->requested_event_on->format('d/m/Y') }})</p>
                @if($permintaanJadwal->reason)
                    <p class="muted">Alasanmu: {{ $permintaanJadwal->reason }}</p>
                @endif
                <p class="muted">Selama menunggu, jadwal lama tetap dipakai dan pengerjaan tidak berhenti.</p>
                <form method="post" action="{{ route('rental.schedule.withdraw', $permintaanJadwal) }}">
                    @csrf
                    <p><button type="submit" class="btn secondary">Tarik pengajuan ini</button></p>
                </form>
            </div>
        @elseif($bolehAjukanJadwal)
            @if($terakhirJadwal && $terakhirJadwal->status === 'rejected')
                <p class="notice">
                    Pengajuan terakhir ({{ $terakhirJadwal->periodLabel() }}) ditolak{{ $terakhirJadwal->decision_note ? ': '.$terakhirJadwal->decision_note : '' }}.
                    Ajukan tanggal lain bila masih perlu.
                </p>
            @endif
            <form class="stack" method="post" action="{{ route('rental.schedule.request', $unit) }}">
                @csrf
                <div class="row">
                    <label>Tanggal penerimaan
                        <input type="date" name="starts_on" required
                               min="{{ $jendelaJadwal['from']->toDateString() }}"
                               max="{{ $jendelaJadwal['to']->toDateString() }}"
                               value="{{ is_scalar(old('starts_on')) ? old('starts_on') : '' }}"
                               @error('starts_on') aria-invalid="true" aria-describedby="jadwal-starts-error" @enderror>
                    </label>
                    <label>Tanggal acara
                        <input type="date" name="event_on" required
                               min="{{ $jendelaJadwal['from']->toDateString() }}"
                               max="{{ $jendelaJadwal['to']->toDateString() }}"
                               value="{{ is_scalar(old('event_on')) ? old('event_on') : '' }}"
                               @error('event_on') aria-invalid="true" aria-describedby="jadwal-event-error" @enderror>
                    </label>
                    <label>Tanggal pengembalian
                        <input type="date" name="ends_on" required
                               min="{{ $jendelaJadwal['from']->toDateString() }}"
                               max="{{ $jendelaJadwal['to']->toDateString() }}"
                               value="{{ is_scalar(old('ends_on')) ? old('ends_on') : '' }}"
                               @error('ends_on') aria-invalid="true" aria-describedby="jadwal-ends-error" @enderror>
                    </label>
                </div>
                @error('starts_on')<p class="bk-field-error" id="jadwal-starts-error" role="alert">{{ $message }}</p>@enderror
                @error('event_on')<p class="bk-field-error" id="jadwal-event-error" role="alert">{{ $message }}</p>@enderror
                @error('ends_on')<p class="bk-field-error" id="jadwal-ends-error" role="alert">{{ $message }}</p>@enderror
                @error('jadwal')<p class="bk-field-error" role="alert">{{ $message }}</p>@enderror
                <label>Alasan perubahan
                    <textarea name="reason" rows="3" maxlength="500" required placeholder="Contoh: Acara keluarga dimajukan ke tanggal 12."
                              @error('reason') aria-invalid="true" aria-describedby="jadwal-reason-error" @enderror>{{ is_scalar(old('reason')) ? old('reason') : '' }}</textarea>
                </label>
                @error('reason')<p class="bk-field-error" id="jadwal-reason-error" role="alert">{{ $message }}</p>@enderror
                <p class="muted">Pengajuan diperiksa admin terhadap ketersediaan papan pada tanggal itu. Kamu akan menerima kabar begitu diputuskan.</p>
                <p><button type="submit" class="btn secondary">Ajukan jadwal baru</button></p>
            </form>
        @else
            <p class="muted">Jadwal tidak bisa diajukan sendiri setelah papan diserahkan. Hubungi admin lewat WhatsApp di atas.</p>
        @endif
    </details>
@endif
