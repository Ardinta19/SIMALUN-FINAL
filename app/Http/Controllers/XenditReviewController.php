<?php

namespace App\Http\Controllers;

use App\Models\RentalXenditAttempt;
use App\Models\RentalXenditReceipt;
use App\Models\RentalXenditWebhookEvent;
use App\Support\XenditTestFeature;
use Illuminate\Support\Facades\DB;

/** Antrean operator test; semua isi sensitif hanya untuk admin terautentikasi. */
final class XenditReviewController extends Controller
{
    public function index()
    {
        abort_unless(XenditTestFeature::enabled(), 404);
        $attempts = RentalXenditAttempt::query()->with('unit.order')
            ->where('environment', 'test')->whereNotExists(function ($query): void {
                $query->selectRaw('1')->from('rental_xendit_bookings as b')
                    ->whereColumn('b.rental_xendit_attempt_id', 'rental_xendit_attempts.id');
            })->orderBy('id')->limit(50)->get();
        $events = RentalXenditWebhookEvent::query()->where('environment', 'test')->where('state', 'received')
            ->orderBy('id')->limit(50)->get(['id', 'event_name', 'state', 'created_at']);
        $receipts = RentalXenditReceipt::query()->where('environment', 'test')->whereNotExists(function ($query): void {
            $query->selectRaw('1')->from('rental_xendit_bookings as b')
                ->whereColumn('b.rental_xendit_receipt_id', 'rental_xendit_receipts.id');
        })->orderBy('id')->limit(50)->get(['id', 'rental_xendit_attempt_id', 'amount', 'created_at']);
        $counts = [
            'attempts' => DB::table('rental_xendit_attempts as a')->where('a.environment', 'test')->whereNotExists(function ($query): void {
                $query->selectRaw('1')->from('rental_xendit_bookings as b')->whereColumn('b.rental_xendit_attempt_id', 'a.id');
            })->count(),
            'events' => DB::table('rental_xendit_webhook_events')->where('environment', 'test')->where('state', 'received')->count(),
            'receipts' => DB::table('rental_xendit_receipts as r')->where('r.environment', 'test')->whereNotExists(function ($query): void {
                $query->selectRaw('1')->from('rental_xendit_bookings as b')->whereColumn('b.rental_xendit_receipt_id', 'r.id');
            })->count(),
        ];

        return response()->view('rental.xendit-review', compact('attempts', 'events', 'receipts', 'counts'))
            ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function event(RentalXenditWebhookEvent $event)
    {
        abort_unless(XenditTestFeature::enabled() && $event->environment === 'test', 404);

        return response()->view('rental.xendit-event', compact('event'))
            ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
