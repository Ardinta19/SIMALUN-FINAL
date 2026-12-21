<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RentalPayment extends Model
{
    /** Awalan penanda konfirmasi demo dari HP yang dikirim tanpa berkas bukti. */
    public const DEMO_PHONE_NO_PROOF_PREFIX = 'demo-hp/tanpa-berkas-';

    protected $fillable = ['rental_order_unit_id', 'amount', 'proof_path', 'status', 'submitted_at', 'verified_at', 'verified_by', 'admin_note', 'finance_entry_id'];
    protected $casts = ['submitted_at' => 'datetime', 'verified_at' => 'datetime'];
    /** Jalur sistem tidak menunjuk berkas bukti pelanggan yang dapat diunduh. */
    public function isXenditSystemPayment(): bool { return str_starts_with((string) $this->proof_path, 'xendit-system/receipt-'); }
    /** Konfirmasi demo dari HP tanpa berkas juga tidak punya berkas untuk dibuka. */
    public function isDemoPhoneNoProof(): bool { return str_starts_with((string) $this->proof_path, self::DEMO_PHONE_NO_PROOF_PREFIX); }
    public function corrections(): HasMany { return $this->hasMany(RentalPaymentCorrection::class)->orderBy('id'); }
    public function refunds(): HasMany { return $this->hasMany(RentalPaymentRefund::class)->orderBy('id'); }
    public function unit(): BelongsTo { return $this->belongsTo(RentalOrderUnit::class, 'rental_order_unit_id'); }
}
