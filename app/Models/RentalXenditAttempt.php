<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Penyimpanan upaya sesi, bukan catatan bahwa uang telah diterima.
 * Belum dipakai route, penghitungan tagihan, atau pemroses pembayaran.
 */
class RentalXenditAttempt extends Model
{
    // Transisi dan atribut harus diisi oleh layanan tepercaya yang belum ada;
    // jangan pernah melakukan mass assignment dari input browser.
    protected $guarded = ['*'];

    protected $hidden = ['reference_id', 'business_id', 'provider_session_id', 'checkout_url'];

    protected $casts = [
        'amount' => 'integer',
        'checkout_url' => 'encrypted',
    ];

    public function unit(): BelongsTo
    {
        return $this->belongsTo(RentalOrderUnit::class, 'rental_order_unit_id');
    }
}
