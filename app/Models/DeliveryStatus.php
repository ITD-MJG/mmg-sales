<?php

namespace App\Models;

use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeliveryStatus extends Model
{
    use HasFactory, HasUuid;

    /**
     * Common courier statuses, in the order they normally occur.
     *
     * @var array<string, string>
     */
    public const STATUS_OPTIONS = [
        'pending' => 'Pending',
        'picked_up' => 'Picked Up',
        'in_transit' => 'In Transit',
        'out_for_delivery' => 'Out for Delivery',
        'delivered' => 'Delivered',
        'failed_attempt' => 'Failed Attempt',
        'returned' => 'Returned',
    ];

    protected $fillable = [
        'order_id',
        'carrier',
        'tracking_number',
        'shipped_date',
        'delivered_date',
        'status',
        'proof_of_delivery',
        'notes',
    ];

    protected $casts = [
        'shipped_date' => 'date',
        'delivered_date' => 'date',
    ];

    /**
     * The stage this row represents. A chosen status wins; otherwise it is
     * derived from its own fields, never stored, so a row cannot disagree with
     * what it records.
     */
    public function getStatusAttribute(): string
    {
        return $this->attributes['status'] ?? match (true) {
            (bool) $this->delivered_date => 'delivered',
            (bool) $this->shipped_date => 'shipped',
            (bool) $this->carrier => 'in_transit',
            default => 'pending',
        };
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUS_OPTIONS[$this->status] ?? ucfirst(str_replace('_', ' ', $this->status));
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
