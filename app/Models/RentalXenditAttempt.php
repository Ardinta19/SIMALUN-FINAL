<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Penyimpanan upaya sesi, bukan catatan bahwa uang telah diterima.
 * Histori dapat menahan kapasitas pada sebagian jalur konservatif. Route dan
 * worker uji tetap tertutup secara default dan belum siap untuk dana nyata.
 */
class RentalXenditAttempt extends Model
{
    // Transisi dan atribut hanya boleh diisi layanan tepercaya;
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
