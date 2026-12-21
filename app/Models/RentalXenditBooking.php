<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Hubungan audit satu-ke-satu antara upaya, bukti dan pembayaran tercatat. */
class RentalXenditBooking extends Model
{
    protected $guarded = ['*'];
}
