<?php

namespace App\Models;

use App\Traits\HasCode;
use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class Principal extends Model
{
    use HasCode, HasFactory, HasUuid, LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnlyDirty()
            ->dontLogIfAttributesChangedOnly(['updated_at']);
    }

    protected $fillable = [
        'name',
        'initial',
        'description',
        'address',
        'is_active',
        'website',
        'principal_code',
        'principal_acc_code',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    protected $codeColumn = 'principal_code';

    protected $codePrefix = 'PRN';

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /**
     * Marketing users assigned to this principal.
     */
    public function marketingUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withTimestamps();
    }
}
