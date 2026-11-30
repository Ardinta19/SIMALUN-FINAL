<?php

namespace App\Http\Controllers;

use App\Models\RentalOrderUnit;
use App\Support\RentalLabels;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RentalScheduleController extends Controller
{
    public function index(Request $request)
    {
        $input = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'status' => ['nullable', Rule::in(['pending', 'confirmed'])],
            'activity' => ['nullable', Rule::in(array_keys(RentalLabels::SCHEDULE_ACTIVITY))],
        ]);
        $month = isset($input['month'])
            ? CarbonImmutable::createFromFormat('!Y-m', $input['month'], 'Asia/Jakarta')->startOfMonth()
            : CarbonImmutable::now('Asia/Jakarta')->startOfMonth();
        $end = $month->endOfMonth();
        $units = RentalOrderUnit::with('order.customer')
            ->whereIn('status', ['pending', 'confirmed'])
            ->when(! empty($input['status']), fn ($query) => $query->where('status', $input['status']))
            ->where('starts_on', '<=', $end->toDateString())
            ->where('ends_on', '>=', $month->toDateString())
            ->orderBy('starts_on')->orderBy('id')->get();
        $days = [];
        for ($date = $month; $date->lessThanOrEqualTo($end); $date = $date->addDay()) {
            $key = $date->toDateString();
            $days[] = ['date' => $date, 'units' => $units->filter(function ($unit) use ($key, $input) {
                return match ($input['activity'] ?? null) {
                    'receiving' => $unit->starts_on->toDateString() === $key,
                    'event' => $unit->event_on->toDateString() === $key,
                    'returning' => $unit->ends_on->toDateString() === $key,
                    default => $unit->starts_on->toDateString() <= $key && $unit->ends_on->toDateString() >= $key,
                };
            })];
        }
        /*
         * Unit yang papannya sudah diserahkan tetapi belum ditandai kembali.
         * Panel pengembalian di halaman ini memakai daftar yang sama dengan
         * lembar cetaknya, jadi angka di layar dan di kertas tidak mungkin
         * berbeda.
         */
        $pengembalian = RentalOrderUnit::with('order.customer')
            ->where('status', 'confirmed')
            ->where('progress', 'handed_over')
            ->orderBy('ends_on')->orderBy('id')->get();

        return view('rental.schedule', compact('month', 'days', 'input', 'pengembalian'));
    }
    public function dailySheet(Request $request)
    {
        $input = $request->validate(['date' => ['required', 'date_format:Y-m-d']]);
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $input['date'], 'Asia/Jakarta');
        $key = $date->toDateString();
        $units = RentalOrderUnit::with('order.customer')
            ->where('status', 'confirmed')
            ->where(function ($query) use ($key) {
                $query->where('starts_on', $key)->orWhere('ends_on', $key);
            })
            ->orderBy('id')->get();
        $receiving = $units->filter(fn ($unit) => $unit->starts_on->toDateString() === $key);
        $returning = $units->filter(fn ($unit) => $unit->ends_on->toDateString() === $key);
        return response()->view('rental.daily-sheet', compact('date', 'receiving', 'returning'))
            ->header('Cache-Control', 'private, no-store');
    }

    /**
     * Lembar cetak pengembalian.
     *
     * Lembar harian hanya memuat unit yang tanggal mulainya atau tanggal
     * kembalinya jatuh pada satu hari tertentu — cukup untuk perencanaan,
     * tetapi tidak menolong petugas yang memegang tumpukan papan dan perlu
     * mencoret mana yang sudah masuk. Lembar ini memuat SEMUA unit yang belum
     * ditandai kembali, urut tanggal, dengan kolom kosong untuk kondisi dan
     * paraf.
     */
    public function returnSheet()
    {
        $hariIni = CarbonImmutable::now('Asia/Jakarta')->startOfDay();

        $units = RentalOrderUnit::with('order.customer')
            ->where('status', 'confirmed')
            ->where('progress', 'handed_over')
            ->orderBy('ends_on')->orderBy('id')->get();

        return response()->view('rental.return-sheet', [
            'units' => $units,
            'hariIni' => $hariIni,
            'lewat' => $units->filter(fn ($unit) => $unit->ends_on->toDateString() < $hariIni->toDateString())->count(),
        ])->header('Cache-Control', 'private, no-store');
    }
}
