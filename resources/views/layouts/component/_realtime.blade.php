{{--
|--------------------------------------------------------------------------
| Lapisan pembaruan tanpa muat ulang halaman (putaran 57)
|--------------------------------------------------------------------------
| Dipasang di kerangka pelanggan dan kerangka admin, sekali per halaman.
| Halaman yang ingin bagiannya ikut bergerak mendaftarkan dirinya lewat
| `@section('realtime_units', json_encode([...]))`:
|
|     @section('realtime_units', json_encode([
|         ['id' => $unit->id, 'url' => route('realtime.unit', $unit)],
|     ]))
|
| Lalu menandai bagian yang boleh diganti dengan `data-live-unit="<id>"`,
| `data-live-journey`, dan `data-live-nextstep`. Tanpa pendaftaran, skrip tetap
| berjalan untuk lonceng notifikasi saja.
--}}
@auth
    @php
        $rtRole = (auth()->user()->role ?? '') === 'admin' ? 'admin' : 'customer';
        $rtUnits = json_decode(trim($__env->yieldContent('realtime_units')) ?: '[]', true);
        if (! is_array($rtUnits)) {
            $rtUnits = [];
        } else {
            $rtUnits = array_values(array_filter($rtUnits, function ($unit) {
                return is_array($unit) && ! empty($unit['url']);
            }));
        }
        $rtScript = public_path('js/bk-realtime.js');

        // Konfigurasi disusun di sini, bukan lewat `@json([...])` yang ditulis
        // beberapa baris: `@json` adalah direktif satu ekspresi, dan array
        // multi-baris di dalamnya dikompilasi menjadi PHP yang tidak seimbang
        // ("Unclosed '[' on line 9 does not match ')'"). Menyimpan array di
        // variabel lalu mencetaknya dengan `json_encode` tidak punya masalah
        // itu, dan tetap aman karena flag HEX menetralkan `<`, `&`, dan kutip.
        $rtConfig = [
            'notifUrl' => route('realtime.notifications'),
            'units' => $rtUnits,
            'variant' => $rtRole,
            'interval' => 20000,
            'inbox' => request()->routeIs('customer.notifications') || request()->routeIs('admin.notifications'),
        ];
    @endphp
    <script type="application/json" id="bk-realtime-config">{!! json_encode($rtConfig, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
    <script src="{{ asset('js/bk-realtime.js') }}{{ file_exists($rtScript) ? '?v='.filemtime($rtScript) : '' }}" defer></script>
    <style>
        /* Pita kabar: duduk di atas navigasi bawah ponsel, tidak menutupi isi
           yang sedang dibaca, dan tidak menggeser apa pun (position: fixed). */
        .bk-live-toasts{position:fixed;z-index:1200;left:50%;transform:translateX(-50%);bottom:calc(104px + env(safe-area-inset-bottom,0px));display:flex;flex-direction:column;gap:8px;width:min(420px,calc(100vw - 24px));pointer-events:none}
        .bk-live-toast{pointer-events:auto;display:flex;align-items:flex-start;gap:10px;padding:12px 14px;border-radius:16px;border:1px solid rgba(139,78,89,.18);background:rgba(255,252,249,.97);box-shadow:0 12px 30px rgba(84,5,31,.16);color:#3b2b31;font-size:var(--bk-fs-sm);line-height:1.45;opacity:0;transform:translateY(10px) scale(.99);transition:opacity .22s ease,transform .22s cubic-bezier(.22,1,.36,1)}
        .bk-live-toast.is-in{opacity:1;transform:none}
        .bk-live-toast__body{display:flex;flex-direction:column;gap:2px;min-width:0;flex:1}
        .bk-live-toast__title{font-weight:800;font-size:var(--bk-fs-sm);color:#85092d}
        .bk-live-toast__msg{color:#5c4b52;display:-webkit-box;-webkit-line-clamp:3;-webkit-box-orient:vertical;overflow:hidden}
        .bk-live-toast__link{align-self:flex-start;margin-top:4px;font-weight:800;color:#85092d;text-decoration:none;border-bottom:1px solid rgba(133,9,45,.3)}
        .bk-live-toast__close{border:0;background:transparent;color:#8b7a80;font-size:1.15rem;line-height:1;padding:0 2px;cursor:pointer;border-radius:8px}
        .bk-live-toast__close:focus-visible{outline:2px solid #bc5b75;outline-offset:2px}
        .bk-live-toast--quiet .bk-live-toast__title{color:#5b3b46}

        /* Strip "ada pembaruan lain": duduk di dalam kartu unit, di atas blok
           langkah. Bukan lapisan melayang — letaknya menjelaskan bagian mana
           yang perlu disegarkan. */
        .bk-live-strip{display:flex;align-items:center;gap:10px;margin:0 0 10px;padding:8px 12px;border-radius:12px;border:1px solid rgba(139,78,89,.2);background:#fff8f6;font-size:var(--bk-fs-2xs,12px);color:#4a333a}
        .bk-live-strip__btn{border:0;border-radius:10px;background:#85092d;color:#fff;font-weight:800;font-size:var(--bk-fs-2xs,12px);padding:5px 10px;cursor:pointer}
        .bk-live-strip__close{margin-left:auto;border:0;background:transparent;color:#8b7a80;font-size:1.1rem;line-height:1;cursor:pointer;padding:0 2px}
        .bk-live-strip__btn:focus-visible,.bk-live-strip__close:focus-visible{outline:2px solid #bc5b75;outline-offset:2px}

        /* Baris baru di daftar notifikasi: menyala sekali, lalu tenang. */
        .bk-live-item.is-fresh{animation:bkLiveFresh 1.6s ease-out 1}
        @keyframes bkLiveFresh{0%{background:rgba(255,235,238,.95)}100%{background:transparent}}

        /* Potongan yang diganti tanpa muat ulang: memudar masuk, bukan
           berkedip. Tidak ada perubahan tinggi mendadak karena isinya sejenis. */
        [data-live-journey].is-updated,[data-live-nextstep].is-updated{animation:bkLiveSwap .28s ease-out 1}
        @keyframes bkLiveSwap{0%{opacity:.35}100%{opacity:1}}

        [data-live-notif-count][hidden]{display:none!important}

        @media(min-width:701px){.bk-live-toasts{bottom:24px}}
        @media(prefers-reduced-motion:reduce){.bk-live-toast{transition:none;opacity:1;transform:none}.bk-live-item.is-fresh,[data-live-journey].is-updated,[data-live-nextstep].is-updated{animation:none}}
    </style>
@endauth
