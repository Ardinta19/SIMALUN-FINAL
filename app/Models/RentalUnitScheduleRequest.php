<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu pengajuan ubah jadwal untuk satu unit.
 *
 * Tanggal unit **tidak** berubah saat pengajuan dibuat. Perubahan hanya terjadi
 * ketika admin menyetujui (`status = approved`), dan saat itu ketersediaan
 * tanggal baru diperiksa ulang — stok bisa berubah antara pengajuan dan
 * keputusan.
 */
class RentalUnitScheduleRequest extends Model
{
    public const PENDING = 'pending';
    public const APPROVED = 'approved';
    public const REJECTED = 'rejected';

    protected $fillable = [
        'rental_order_unit_id',
        'requested_starts_on',
        'requested_event_on',
        'requested_ends_on',
        'reason',
        'status',
        'decided_by',
        'decided_at',
        'decision_note',
    ];

    protected $casts = [
        'requested_starts_on' => 'date',
        'requested_event_on' => 'date',
        'requested_ends_on' => 'date',
        'decided_at' => 'datetime',
    ];

    public function unit(): BelongsTo
    {
        return $this->belongsTo(RentalOrderUnit::class, 'rental_order_unit_id');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
    }

    /** "10/12/2026 – 12/12/2026" untuk kalimat di layar dan notifikasi. */
    public function periodLabel(): string
    {
        return $this->requested_starts_on->format('d/m/Y').' – '.$this->requested_ends_on->format('d/m/Y');
    }
}
