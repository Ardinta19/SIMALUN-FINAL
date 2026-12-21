<?php

namespace App\Http\Controllers;

use App\Models\RentalOrderUnit;
use App\Services\RentalNotifications;
use App\Services\XenditReservationProtection;
use App\Support\RentalLabels;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RentalProgressController extends Controller
{
    public function advance(Request $request, RentalOrderUnit $unit)
    {
        $data = $request->validate(['expected_progress' => ['required', 'in:waiting,production,ready,handed_over'], 'note' => ['nullable', 'string', 'max:1000']]);
        DB::transaction(function () use ($request, $unit, $data) {
            $unit = RentalOrderUnit::lockForUpdate()->findOrFail($unit->id);
            if ($unit->status !== 'confirmed' || $unit->progress !== $data['expected_progress']) {
                throw ValidationException::withMessages(['progress' => 'Status unit berubah atau tidak lagi aktif. Muat ulang halaman.']);
            }
            $next = ['waiting' => 'production', 'production' => 'ready', 'ready' => 'handed_over', 'handed_over' => 'returned'][$unit->progress];
            if ($next === 'production' && ! $unit->designApprovedForProduction()) {
                throw ValidationException::withMessages(['progress' => 'Pratinjau terbaru harus disetujui pelanggan, atau admin melanjutkan dengan catatan setelah tenggat respons desain.']);
            }
            if ($next === 'handed_over') {
                app(XenditReservationProtection::class)->requireNoAttempts($unit, 'progress');
                if (! $unit->designApprovedForProduction()) {
                    throw ValidationException::withMessages(['progress' => 'Desain belum disetujui atau belum diputuskan admin; serah terima ditahan.']);
                }
                $total = $unit->payableAmount();
                if ($total === null || $unit->verifiedNet() < $total) {
                    throw ValidationException::withMessages(['progress' => 'Pembayaran harus lunas dan terverifikasi sebelum serah terima.']);
                }
            }
            $unit->update(['progress' => $next]);
            $unit->progressEvents()->create(['progress' => $next, 'recorded_by' => $request->user()->id, 'note' => $data['note'] ?? null]);
            // Notifikasi menyebut langkah yang baru dicapai + apa yang perlu
            // dilakukan pelanggan. Sebelumnya isinya "perkembangan telah
            // diperbarui", yang tetap memaksa pelanggan membuka WhatsApp untuk
            // bertanya "sudah sampai mana?".
            $hint = RentalLabels::progressHint($next);
            $note = trim((string) ($data['note'] ?? ''));
            app(RentalNotifications::class)->customerForUnit(
                $unit,
                'Progres: '.RentalLabels::progress($next),
                'Unit '.$unit->product_name.$unit->variantLabel().': '.$hint.($note !== '' ? ' Catatan admin: '.rtrim($note, ' .').'.' : '')
            );
        }, 3);
        return back()->with('success', 'Perkembangan unit diperbarui.');
    }

    /**
     * Tandai beberapa unit kembali sekaligus.
     *
     * Pengembalian terjadi berkelompok: satu pelanggan mengembalikan tiga
     * papan, atau petugas mengumpulkan lima papan dari satu acara. Sebelumnya
     * tiap unit harus dibuka dan disimpan sendiri-sendiri; di antara klik
     * pertama dan terakhir, daftar tugas berubah dan admin bisa kehilangan
     * jejak mana yang sudah dicoret.
     *
     * Aturannya sama dengan aksi tunggal — tidak ada jalan pintas:
     *  - hanya unit `confirmed` yang progresnya `handed_over` (papan sudah di
     *    tangan pelanggan) yang boleh menjadi `returned`;
     *  - unit yang tidak memenuhi syarat dilewati dan disebut namanya, bukan
     *    membuat seluruh kiriman gagal;
     *  - tiap unit tetap mendapat catatan progres + notifikasi pelanggannya
     *    sendiri, jadi riwayat pelanggan tidak bergantung pada aksi borongan.
     */
    public function returnMany(Request $request)
    {
        $data = $request->validate([
            'units' => ['required', 'array', 'min:1'],
            'units.*' => ['integer'],
            'note' => ['nullable', 'string', 'max:1000'],
        ], [
            'units.required' => 'Pilih sedikitnya satu unit yang sudah diterima kembali.',
            'units.min' => 'Pilih sedikitnya satu unit yang sudah diterima kembali.',
        ], [
            'units' => 'unit',
            'units.*' => 'unit',
        ]);

        $diminta = collect($data['units'])
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        $dikembalikan = 0;
        $dilewati = [];

        DB::transaction(function () use ($request, $data, $diminta, &$dikembalikan, &$dilewati) {
            $units = RentalOrderUnit::with('order')
                ->whereIn('id', $diminta->all())
                ->lockForUpdate()
                ->get();

            foreach ($units as $unit) {
                if ($unit->status !== 'confirmed' || $unit->progress !== 'handed_over') {
                    $dilewati[] = $unit->product_name.' ('.RentalLabels::unitState($unit->status, $unit->progress)['label'].')';

                    continue;
                }

                $unit->update(['progress' => 'returned']);
                $unit->progressEvents()->create([
                    'progress' => 'returned',
                    'recorded_by' => $request->user()->id,
                    'note' => $data['note'] ?? null,
                ]);

                $hint = RentalLabels::progressHint('returned');
                $catatan = trim((string) ($data['note'] ?? ''));
                app(RentalNotifications::class)->customerForUnit(
                    $unit,
                    'Progres: '.RentalLabels::progress('returned'),
                    'Unit '.$unit->product_name.$unit->variantLabel().': '.$hint.($catatan !== '' ? ' Catatan admin: '.rtrim($catatan, ' .').'.' : '')
                );

                $dikembalikan += 1;
            }
        }, 3);

        if ($dikembalikan === 0) {
            return back()->with('error', $dilewati === []
                ? 'Tidak ada unit yang bisa ditandai kembali. Muat ulang halaman dan coba lagi.'
                : 'Tidak ada unit yang ditandai kembali. Dilewati: '.implode('; ', $dilewati).'.');
        }

        $pesan = $dikembalikan.' unit ditandai sudah kembali.';
        if ($dilewati !== []) {
            $pesan .= ' Dilewati karena belum berstatus diserahkan: '.implode('; ', $dilewati).'.';
        }

        return back()->with('success', $pesan);
    }
}
