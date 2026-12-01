<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu foto pada galeri papan.
 *
 * Foto tanpa warna (`rental_product_variant_id` kosong) berlaku untuk semua
 * warna; foto berwarna hanya tampil saat warna itu dipilih pengunjung.
 */
class RentalProductImage extends Model
{
    protected $fillable = ['rental_product_id', 'rental_product_variant_id', 'path', 'alt', 'sort_order'];

    protected $casts = ['sort_order' => 'integer', 'rental_product_variant_id' => 'integer'];

    public function product(): BelongsTo { return $this->belongsTo(RentalProduct::class, 'rental_product_id'); }

    public function variant(): BelongsTo { return $this->belongsTo(RentalProductVariant::class, 'rental_product_variant_id'); }
}
