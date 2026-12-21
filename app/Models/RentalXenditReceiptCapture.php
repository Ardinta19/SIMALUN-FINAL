<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Identitas capture untuk mencegah pemakaian ulang lintas kandidat review. */
class RentalXenditReceiptCapture extends Model
{
    protected $guarded = ['*'];

    protected $hidden = ['business_id', 'provider_capture_id'];
}
