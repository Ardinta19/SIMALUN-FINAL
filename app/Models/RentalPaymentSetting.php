<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RentalPaymentSetting extends Model
{
    public $incrementing = false;
    protected $fillable = ['id', 'instructions', 'qris_path', 'whatsapp_number'];

    /** Nama berkas QR demo lokal (bukan QRIS sungguhan). */
    public const DEMO_QRIS_BASENAME = 'qris-demo-siberkah.png';

    public function isDemoQris(): bool
    {
        return $this->qris_path !== null && basename((string) $this->qris_path) === self::DEMO_QRIS_BASENAME;
    }
}
