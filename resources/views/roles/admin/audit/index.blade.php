@extends('layouts.admin')

@section('back', route('dashboard.admin'))
@section('title', 'Jejak audit')
@section('crumbs')<strong>Jejak audit</strong>@endsection

{{-- Halaman baca-saja: tidak ada satu pun formulir yang mengubah data di sini.
     Yang dirapikan adalah cara membacanya — kode aksi diterjemahkan, catatan
     dikelompokkan per hari, dan rincian perubahan hanya dibuka saat dibutuhkan. --}}
@section('content')
@php
    /* Nama-nama pendek untuk pembaca markup: semua terjemahan ada di satu kelas
       (`App\Support\AuditLabels`), bukan tersebar sebagai kondisi di view. */
    $labelAksi = static fn (string $aksi): string => \App\Support\AuditLabels::label($aksi);
    $labelKolom = static fn (string $kolom): string => \App\Support\AuditLabels::labelKolom($kolom);
    $labelNilai = static fn (string $kolom, $nilai): string => \App\Support\AuditLabels::nilai($kolom, $nilai);
    $nadaAksi = static fn (string $aksi): string => \App\Support\AuditLabels::nada($aksi);
    $targetAksi = static fn (?string $tipe, $id): ?array => \App\Support\AuditLabels::target($tipe, $id);

    $tanggalPanjang = static fn ($waktu): string => $waktu->copy()->timezone('Asia/Jakarta')
        ->locale('id')->translatedFormat('l, j F Y');

    /* Rincian perubahan: hanya kolom yang benar-benar berbeda. Snapshot lama dan
       baru disimpan terpisah, jadi tanpa pembanding ini admin harus mencocokkan
       dua larik sendiri. */
    $kolomBerubah = static function ($log): array {
        $lama = is_array($log->before) ? $log->before : [];
        $baru = is_array($log->after) ? $log->after : [];

        $hasil = [];
        foreach (array_unique(array_merge(array_keys($lama), array_keys($baru))) as $kolom) {
            $sebelum = $lama[$kolom] ?? null;
            $sesudah = $baru[$kolom] ?? null;

            if (is_array($sebelum)) {
                $sebelum = json_encode($sebelum, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
            if (is_array($sesudah)) {
                $sesudah = json_encode($sesudah, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }

            if ($sebelum === $sesudah) {
                continue;
            }

            $hasil[] = ['kolom' => (string) $kolom, 'sebelum' => $sebelum, 'sesudah' => $sesudah];
        }

        return $hasil;
    };
@endphp

<div class="adm-page-head" data-adm-reveal="head">
    <div class="adm-page-head__text">
        <span class="adm-kicker">Keamanan &amp; jejak</span>
        <h1>Jejak audit</h1>
        <p class="adm-page-sub">Setiap tindakan admin tercatat: siapa, kapan, dari IP mana, dan apa yang berubah.</p>
        <details class="adm-page-note">
            <summary>Cara membaca halaman ini</summary>
            <p>Catatan diurutkan dari yang terbaru dan dikelompokkan per hari (WIB). Kode kecil di samping judul adalah nama aksi di basis data — dipakai saat mencari di kode program. Klik satu baris untuk melihat IP, sasaran tindakan, dan kolom apa saja yang berubah. Halaman ini hanya membaca; tidak ada data yang bisa diubah dari sini.</p>
        </details>
    </div>
    <div class="adm-actions">
        <span class="adm-badge" role="status" aria-live="polite">{{ $logs->total() }} catatan cocok</span>
        <a class="btn secondary" href="{{ route('admin.audit.index') }}">Muat ulang</a>
    </div>
</div>

{{-- Empat angka yang menjawab pertanyaan pertama saat membuka halaman ini:
     seberapa ramai, ada aktivitas hari ini atau tidak, siapa saja pelakunya, dan
     berapa jenis tindakan yang pernah tercatat. --}}
<div class="adm-stats" data-adm-reveal="stats">
    <div class="adm-stat">
        <div class="adm-stat__top"><span class="adm-stat__icon adm-stat__icon--blue" aria-hidden="true">@include('layouts.component._icon', ['name' => 'file-text', 'size' => 20])</span></div>
        <div class="adm-stat__value" data-adm-count data-to="{{ $ringkasan['total'] }}">{{ $ringkasan['total'] }}</div>
        <div class="adm-stat__label">Catatan tersimpan</div>
        <div class="adm-stat__hint">{{ $ringkasan['jenisAksi'] }} jenis tindakan</div>
    </div>
    <div class="adm-stat">
        <div class="adm-stat__top"><span class="adm-stat__icon adm-stat__icon--green" aria-hidden="true">@include('layouts.component._icon', ['name' => 'calendar', 'size' => 20])</span></div>
        <div class="adm-stat__value" data-adm-count data-to="{{ $ringkasan['hariIni'] }}">{{ $ringkasan['hariIni'] }}</div>
        <div class="adm-stat__label">Hari ini</div>
        <div class="adm-stat__hint">{{ $ringkasan['tujuhHari'] }} catatan dalam 7 hari terakhir</div>
    </div>
    <div class="adm-stat">
        <div class="adm-stat__top"><span class="adm-stat__icon" aria-hidden="true">@include('layouts.component._icon', ['name' => 'user-round', 'size' => 20])</span></div>
        <div class="adm-stat__value" data-adm-count data-to="{{ $ringkasan['aktor'] }}">{{ $ringkasan['aktor'] }}</div>
        <div class="adm-stat__label">Aktor tercatat</div>
        <div class="adm-stat__hint">{{ $ringkasan['tanpaAktor'] === 0 ? 'semua catatan punya aktor' : $ringkasan['tanpaAktor'].' catatan tanpa aktor (sistem)' }}</div>
    </div>
    <div class="adm-stat">
        <div class="adm-stat__top"><span class="adm-stat__icon adm-stat__icon--amber" aria-hidden="true">@include('layouts.component._icon', ['name' => 'map-pin', 'size' => 20])</span></div>
        <div class="adm-stat__value" data-adm-count data-to="{{ $ringkasan['ip'] }}">{{ $ringkasan['ip'] }}</div>
        <div class="adm-stat__label">Alamat IP berbeda</div>
        <div class="adm-stat__hint">perangkat yang pernah masuk ke panel</div>
    </div>
</div>

@if($rentangDibalik)
    <div class="notice" role="status">Tanggal “dari” lebih akhir daripada “sampai”, jadi keduanya ditukar: {{ \Carbon\Carbon::parse($dari)->format('d/m/Y') }} sampai {{ \Carbon\Carbon::parse($sampai)->format('d/m/Y') }}.</div>
@endif

@php
    $modulAktif = $modulTersedia->firstWhere('kunci', $modulTerpilih);
@endphp
<form class="adm-toolbar adm-mt-3" method="GET" action="{{ route('admin.audit.index') }}" data-adm-reveal="filter" role="search" aria-label="Saring jejak audit">
    <div class="adm-field-grid">
        <div class="adm-field adm-field--grow">
            <label for="audit-cari">Cari</label>
            <input type="search" name="q" id="audit-cari" maxlength="120" value="{{ $kataKunci }}" placeholder="Nama aksi, ringkasan, atau alamat IP…" autocomplete="off">
        </div>

        <div class="adm-field">
            <label for="action-filter">Modul</label>
            <select name="action" id="action-filter">
                <option value="">Semua modul</option>
                @foreach($modulTersedia as $modulBaris)
                    <option value="{{ $modulBaris['kunci'] }}" @selected($modulTerpilih === $modulBaris['kunci'])>{{ $modulBaris['label'] }} ({{ $modulBaris['total'] }})</option>
                @endforeach
            </select>
        </div>

        <div class="adm-field">
            <label for="actor">Aktor</label>
            <select name="actor_id" id="actor">
                <option value="">Semua aktor</option>
                @foreach($actors as $aktor)
                    <option value="{{ $aktor->id }}" @selected($aktorId === (int) $aktor->id)>{{ $aktor->name }}</option>
                @endforeach
            </select>
        </div>

        <div class="adm-field">
            <label for="date-from">Dari tanggal</label>
            <input type="date" name="date_from" id="date-from" value="{{ $dari }}">
        </div>

        <div class="adm-field">
            <label for="date-to">Sampai tanggal</label>
            <input type="date" name="date_to" id="date-to" value="{{ $sampai }}">
        </div>
    </div>

    <div class="adm-actions">
        <button type="submit" class="adm-btn">
            @include('layouts.component._icon', ['name' => 'check', 'size' => 16])
            Tampilkan
        </button>
        <a href="{{ route('admin.audit.index') }}" class="adm-btn adm-btn--ghost">
            @include('layouts.component._icon', ['name' => 'refresh-cw', 'size' => 16])
            Atur ulang filter
        </a>
    </div>

    <p class="adm-toolbar__hint">Pilihan dan tanggal langsung berlaku saat diubah.</p>

    <div class="adm-chipbar adm-chipbar--inline" aria-label="Rentang cepat">
        <span class="adm-chipbar__label">Rentang</span>
        @foreach($rentangCepat as $rentang)
            <a href="{{ $rentang['url'] }}"
               class="adm-chip adm-chip--link {{ $rentang['aktif'] ? 'is-active' : '' }}"
               @if($rentang['aktif']) aria-current="true" @endif>{{ $rentang['label'] }}</a>
        @endforeach
    </div>
</form>

@php
    $hapusAudit = fn (string $kunci) => route('admin.audit.index', array_filter(request()->except($kunci, 'page')));
    $chipAudit = [];
    if ($kataKunci !== '') {
        $chipAudit[] = ['label' => 'Cari: '.$kataKunci, 'remove' => $hapusAudit('q')];
    }
    if ($modulTerpilih !== '') {
        $chipAudit[] = ['label' => 'Modul: '.($modulAktif['label'] ?? $modulTerpilih), 'remove' => $hapusAudit('action')];
    }
    if ($aktorId !== null) {
        $aktorTerpilih = $actors->firstWhere('id', $aktorId);
        $chipAudit[] = ['label' => 'Aktor: '.($aktorTerpilih->name ?? 'tidak dikenal'), 'remove' => $hapusAudit('actor_id')];
    }
    if ($dari !== null) {
        $chipAudit[] = ['label' => 'Dari '.\Carbon\Carbon::parse($dari)->format('d/m/Y'), 'remove' => $hapusAudit('date_from')];
    }
    if ($sampai !== null) {
        $chipAudit[] = ['label' => 'Sampai '.\Carbon\Carbon::parse($sampai)->format('d/m/Y'), 'remove' => $hapusAudit('date_to')];
    }
@endphp
@include('layouts.component.admin._filter_state', ['chips' => $chipAudit, 'resetUrl' => route('admin.audit.index')])

<section class="adm-card" data-adm-reveal="logs" aria-labelledby="adm-audit-list-title">
    <div class="adm-card__head">
        <h2 id="adm-audit-list-title">Catatan terbaru</h2>
        <span class="adm-log__tools">
            <button type="button" class="adm-btn adm-btn--ghost adm-btn--sm" data-adm-audit-open="all" aria-pressed="false">Buka semua</button>
            <button type="button" class="adm-btn adm-btn--ghost adm-btn--sm" data-adm-audit-open="none" aria-pressed="true">Tutup semua</button>
        </span>
        <span class="adm-help">Halaman {{ $logs->currentPage() }} dari {{ max(1, $logs->lastPage()) }}</span>
    </div>

    @forelse($perHari as $tanggal => $catatan)
        <section class="adm-log__day" aria-labelledby="hari-{{ $tanggal }}">
            <div class="adm-log__dayhead">
                <h3 id="hari-{{ $tanggal }}">{{ $tanggalPanjang($catatan->first()->created_at) }}</h3>
                <span class="adm-chip">{{ $catatan->count() }} catatan</span>
                @if($tanggal === now('Asia/Jakarta')->toDateString())
                    <span class="adm-badge adm-badge--info">Hari ini</span>
                @endif
            </div>

            @foreach($catatan as $log)
                @php
                    $berubah = $kolomBerubah($log);
                    $target = $targetAksi($log->auditable_type, $log->auditable_id);
                @endphp
                <details class="adm-log" data-adm-audit>
                    <summary class="adm-log__sum">
                        <time class="adm-log__time" datetime="{{ $log->created_at->toIso8601String() }}">{{ $log->created_at->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB</time>
                        <span class="adm-log__dot is-{{ $nadaAksi($log->action) }}" aria-hidden="true"></span>
                        <strong class="adm-log__title">{{ $labelAksi($log->action) }}</strong>
                        <code class="adm-log__code">{{ $log->action }}</code>
                        <span class="adm-chip adm-push">{{ $log->actor?->name ?? 'Sistem' }}</span>
                        @if($berubah !== [])
                            <span class="adm-chip">{{ count($berubah) }} kolom</span>
                        @endif
                    </summary>

                    <div class="adm-log__body">
                        @if($log->summary)
                            <p class="adm-log__note adm-wrapany">{{ $log->summary }}</p>
                        @endif

                        <dl class="adm-log__meta">
                            <div>
                                <dt>Aktor</dt>
                                <dd>{{ $log->actor?->name ?? 'Sistem' }}@if($log->actor) <span class="muted">({{ $log->actor->role }})</span>@endif</dd>
                            </div>
                            <div>
                                <dt>Alamat IP</dt>
                                <dd><code class="adm-log__ip">{{ $log->ip ?? 'tidak tercatat' }}</code></dd>
                            </div>
                            @if($target !== null)
                                <div>
                                    <dt>Sasaran</dt>
                                    <dd>
                                        @if($target['url'])
                                            <a href="{{ $target['url'] }}">{{ $target['label'] }} #{{ $log->auditable_id }}</a>
                                        @else
                                            {{ $target['label'] }} #{{ $log->auditable_id }}
                                        @endif
                                    </dd>
                                </div>
                            @endif
                            <div>
                                <dt>Dicatat</dt>
                                <dd>{{ $tanggalPanjang($log->created_at) }}, pukul {{ $log->created_at->copy()->timezone('Asia/Jakarta')->format('H:i') }} WIB</dd>
                            </div>
                        </dl>

                        @if($berubah !== [])
                            <div class="adm-log__diff">
                                <span class="adm-log__diffhead">Yang berubah</span>
                                @foreach($berubah as $baris)
                                    <div class="adm-log__diffrow">
                                        <span class="adm-log__field">{{ $labelKolom($baris['kolom']) }}</span>
                                        @if($baris['sebelum'] !== null)
                                            <span class="adm-diff__lama adm-wrapany">{{ $labelNilai($baris['kolom'], $baris['sebelum']) }}</span>
                                            <span class="adm-log__arrow" aria-hidden="true">→</span>
                                            <span class="bk-sr-only">menjadi</span>
                                        @else
                                            <span class="adm-log__arrow" aria-hidden="true">+</span>
                                            <span class="bk-sr-only">diisi menjadi</span>
                                        @endif
                                        <span class="adm-diff__baru adm-wrapany">{{ $baris['sesudah'] === null ? '(dihapus)' : $labelNilai($baris['kolom'], $baris['sesudah']) }}</span>
                                    </div>
                                @endforeach
                            </div>
                        @else
                            <p class="adm-help adm-flat">Catatan ini tidak menyertakan rincian kolom — biasanya karena tindakannya tidak mengubah satu kolom pun (mis. membuka atau menyalin data).</p>
                        @endif

                        <div class="adm-log__footer">
                            <code class="bk-sr-only" id="audit-meta-{{ $log->id }}">{{ $labelAksi($log->action) }} — {{ $log->action }} — {{ $tanggalPanjang($log->created_at) }} {{ $log->created_at->copy()->timezone('Asia/Jakarta')->format('H:i') }} WIB — aktor {{ $log->actor?->name ?? 'Sistem' }} — IP {{ $log->ip ?? 'tidak tercatat' }}</code>
                            <button type="button" class="adm-btn adm-btn--ghost adm-btn--sm adm-copy" data-adm-copy="audit-meta-{{ $log->id }}" hidden>Salin rincian</button>
                            <span class="muted adm-flat">ID catatan #{{ $log->id }}</span>
                        </div>
                    </div>
                </details>
            @endforeach
        </section>
    @empty
        <div class="adm-empty">
            <span class="adm-empty__icon" aria-hidden="true">@include('layouts.component._icon', ['name' => 'file-text', 'size' => 32])</span>
            @if($adaFilter)
                <span class="adm-empty__title">Tidak ada catatan yang cocok</span>
                <p class="adm-help adm-flat">Coba longgarkan kata kunci, pilih modul lain, atau geser rentang tanggalnya.</p>
                <a href="{{ route('admin.audit.index') }}" class="adm-btn adm-btn--ghost adm-btn--sm adm-mt-3">
                    @include('layouts.component._icon', ['name' => 'refresh-cw', 'size' => 16])
                    Atur ulang filter
                </a>
            @else
                <span class="adm-empty__title">Belum ada catatan audit</span>
                <p class="adm-help adm-flat">Catatan muncul sendiri setelah ada tindakan admin: menambah papan, mengubah tarif, mencatat kas, dan seterusnya.</p>
            @endif
        </div>
    @endforelse

    @if($logs->hasPages())
        <div class="adm-row adm-row--center adm-mt-4">
            {{ $logs->links() }}
        </div>
    @endif
</section>
@endsection
