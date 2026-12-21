<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Kandidat bukti untuk review, bukan alokasi atau catatan kas. */
class RentalXenditReceipt extends Model
{
    protected $guarded = ['*'];

    protected $hidden = ['business_id', 'provider_payment_id', 'provider_request_id'];

    public function captures(): HasMany
    {
        return $this->hasMany(RentalXenditReceiptCapture::class);
    }
}
