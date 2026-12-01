<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use App\Support\AuditLabels;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    /**
     * Halaman read-only untuk melihat jejak aksi admin.
     *
     * Yang dicari dari halaman ini hampir selalu satu hal: "siapa mengubah apa,
     * kapan". Karena itu penyaringnya dibuat lengkap (kata kunci, modul, aktor,
     * rentang tanggal), hasilnya dikelompokkan per hari, dan tiap baris dibaca
     * sebagai kalimat — kode aksinya tetap ada, tetapi sebagai keterangan.
     *
     * Penyaring memakai validasi: nilai yang tidak sah (tanggal mengarang,
     * `actor_id` bukan angka) tidak boleh berubah menjadi kueri aneh yang
     * diam-diam mengembalikan seluruh tabel.
     */
    public function index(Request $request)
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'actor_id' => ['nullable', 'integer', 'min:1'],
            'action' => ['nullable', 'string', 'max:80'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $kataKunci = trim((string) ($filters['q'] ?? ''));
        $aktorId = isset($filters['actor_id']) ? (int) $filters['actor_id'] : null;
        $modul = trim((string) ($filters['action'] ?? ''));
        $dari = $filters['date_from'] ?? null;
        $sampai = $filters['date_to'] ?? null;

        // Tanggal yang dibalik (dari > sampai) menghasilkan daftar kosong tanpa
        // penjelasan. Lebih baik ditukar dan diberi tahu, karena maksudnya jelas.
        $rentangDibalik = $dari !== null && $sampai !== null && $dari > $sampai;
        if ($rentangDibalik) {
            [$dari, $sampai] = [$sampai, $dari];
        }

        $logs = AuditLog::with('actor')
            ->when($kataKunci !== '', function ($query) use ($kataKunci) {
                $pola = '%'.$kataKunci.'%';

                $query->where(function ($sub) use ($pola) {
                    $sub->where('action', 'like', $pola)
                        ->orWhere('summary', 'like', $pola)
                        ->orWhere('ip', 'like', $pola);
                });
            })
            ->when($aktorId !== null, fn ($query) => $query->where('actor_id', $aktorId))
            ->when($modul !== '', fn ($query) => $query->where('action', 'like', $modul.'%'))
            ->when($dari !== null, fn ($query) => $query->whereDate('created_at', '>=', $dari))
            ->when($sampai !== null, fn ($query) => $query->whereDate('created_at', '<=', $sampai))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(30)
            ->withQueryString();

        // Dikelompokkan per tanggal WIB di server: pembaca berpikir "hari apa",
        // bukan "catatan ke-17". Urutan tetap seperti kueri (terbaru dulu).
        $perHari = $logs->getCollection()->groupBy(
            fn (AuditLog $log) => $log->created_at->copy()->timezone('Asia/Jakarta')->toDateString()
        );

        $actors = User::query()
            ->whereIn('id', AuditLog::query()->select('actor_id')->whereNotNull('actor_id'))
            ->orderBy('name')
            ->get(['id', 'name', 'role']);

        // Hitungan per modul (bukan per aksi mentah): "Katalog papan 34" jauh
        // lebih berguna daripada dua belas kode aksi terpisah.
        $modulTersedia = AuditLog::query()
            ->selectRaw('action, COUNT(*) as total')
            ->groupBy('action')
            ->get()
            ->groupBy(fn ($baris) => AuditLabels::modul((string) $baris->action))
            ->map(fn ($grup, $kunci) => [
                'kunci' => (string) $kunci,
                'label' => AuditLabels::labelModul((string) $kunci),
                'total' => (int) $grup->sum('total'),
            ])
            ->sortByDesc('total')
            ->values();

        $hariIni = now('Asia/Jakarta')->startOfDay();

        $ringkasan = [
            'total' => AuditLog::count(),
            'hariIni' => AuditLog::whereDate('created_at', $hariIni->toDateString())->count(),
            'tujuhHari' => AuditLog::where('created_at', '>=', $hariIni->copy()->subDays(6))->count(),
            'aktor' => AuditLog::whereNotNull('actor_id')->distinct()->count('actor_id'),
            'jenisAksi' => AuditLog::distinct()->count('action'),
            'tanpaAktor' => AuditLog::whereNull('actor_id')->count(),
            'ip' => AuditLog::whereNotNull('ip')->distinct()->count('ip'),
        ];

        $rentangCepat = collect([
            ['label' => 'Hari ini', 'dari' => $hariIni->toDateString()],
            ['label' => '7 hari terakhir', 'dari' => $hariIni->copy()->subDays(6)->toDateString()],
            ['label' => '30 hari terakhir', 'dari' => $hariIni->copy()->subDays(29)->toDateString()],
        ])->map(fn (array $rentang) => [
            'label' => $rentang['label'],
            'dari' => $rentang['dari'],
            'sampai' => $hariIni->toDateString(),
            'aktif' => $dari === $rentang['dari'] && $sampai === $hariIni->toDateString(),
            'url' => route('admin.audit.index', array_merge(
                $request->except(['page', 'date_from', 'date_to']),
                ['date_from' => $rentang['dari'], 'date_to' => $hariIni->toDateString()]
            )),
        ]);

        $adaFilter = $kataKunci !== '' || $aktorId !== null || $modul !== ''
            || $dari !== null || $sampai !== null;

        return view('roles.admin.audit.index', [
            'logs' => $logs,
            'perHari' => $perHari,
            'actors' => $actors,
            'modulTersedia' => $modulTersedia,
            'ringkasan' => $ringkasan,
            'rentangCepat' => $rentangCepat,
            'kataKunci' => $kataKunci,
            'aktorId' => $aktorId,
            'modulTerpilih' => $modul,
            'dari' => $dari,
            'sampai' => $sampai,
            'rentangDibalik' => $rentangDibalik,
            'adaFilter' => $adaFilter,
        ]);
    }
}
