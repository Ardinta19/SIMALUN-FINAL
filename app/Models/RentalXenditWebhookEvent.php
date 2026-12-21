<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Inbox event terenkripsi; penyimpanan bukan bukti bahwa pembayaran valid. */
class RentalXenditWebhookEvent extends Model
{
    protected $guarded = ['*'];

    protected $hidden = ['business_id', 'body_sha256', 'payload', 'session_reference_id', 'provider_payment_id'];

    protected $casts = ['payload' => 'encrypted'];
}
