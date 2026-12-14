<?php

namespace App\Models;

use App\Observers\ActivityObserver;
use App\Services\ResourceCodeGenerator;
use App\Services\ScopeResolver;
use App\Traits\BindsByUuid;
use App\Traits\HasCode;
use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use InvalidArgumentException;

#[ObservedBy(ActivityObserver::class)]
class Activity extends Model
{
    use BindsByUuid, HasCode, HasFactory, HasUuid;

    protected $fillable = [
        'lead_id',
        'opportunity_id',
        'user_id',
        'customer_id',
        'contact_id',
        'type',
        'subject',
        'description',
        'performed_at',
        'visit_started_at',
        'visit_ended_at',
        'location',
        'purpose',
        'expectations',
        'targets',
        'stakeholder_feedback',
        'is_worth_keeping',
        'confidence_level',
        'next_contact_date',
        'follow_up_notes',
        'meeting_link',
        'messaging_platform',
        'messaging_proof',
        'duration_minutes',
        'outcome',
        'activity_code',
    ];

    /**
     * Activity types that do not require a lead or opportunity.
     *
     * @var list<string>
     */
    public const TYPES_WITHOUT_LEAD_OR_OPPORTUNITY = [
        'Internal Meeting',
        'Monthly Meeting',
        'Event',
        'Exhibition',
    ];

    protected $casts = [
        'performed_at' => 'datetime',
        'visit_started_at' => 'datetime',
        'visit_ended_at' => 'datetime',
        'is_worth_keeping' => 'boolean',
        'confidence_level' => 'integer',
        'next_contact_date' => 'date',
    ];

    protected static function boot(): void
    {
        parent::boot();

        static::saving(function (Activity $activity) {
            $hasLead = filled($activity->lead_id);
            $hasOpportunity = filled($activity->opportunity_id);

            if ($hasLead && $hasOpportunity) {
                throw new InvalidArgumentException(
                    'Activity cannot belong to both a lead and an opportunity.'
                );
            }

            $requiresRelationship = ! in_array($activity->type, self::TYPES_WITHOUT_LEAD_OR_OPPORTUNITY, true);

            if (! $hasLead && ! $hasOpportunity && $requiresRelationship) {
                throw new InvalidArgumentException(
                    'Activity must belong to either a lead or an opportunity.'
                );
            }
        });

    }

    protected $codeColumn = 'activity_code';

    protected $codePrefix = 'ACT';

    public function generateCode(): string
    {
        return app(ResourceCodeGenerator::class)->generateForActivity();
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class, 'lead_id');
    }

    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(Opportunity::class, 'opportunity_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function attendees(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(ActivityComment::class)->latest();
    }

    public function emails(): HasMany
    {
        return $this->hasMany(ActivityEmail::class)->latest('sent_at');
    }

    /**
     * Whether the user is attached to this activity: the rep who logged it,
     * a listed attendee, the creator of the parent lead, or anyone attached
     * to the parent opportunity.
     */
    public function isAccessibleBy(?User $user): bool
    {
        if (! $user) {
            return false;
        }
        // Global viewers (Super Admin, Management Director) see every activity
        // and may comment on it — same contract as the activities list.
        if ($user->hasGlobalVisibility()) {
            return true;
        }

        if ($user->hasRole('Super Admin')) {
            return true;
        }

        if ($this->user_id === $user->id) {
            return true;
        }

        if ($this->attendees()->whereKey($user->getKey())->exists()) {
            return true;
        }

        // A manager may comment on their team's activities without being
        // creator, attendee or collaborator — mirrors how ActivityScopeService
        // already shows them these records.
        return ScopeResolver::canSee($user, $this->lead?->created_by)
            || ($this->opportunity?->isAccessibleBy($user) ?? false)
            || ScopeResolver::canSee($user, $this->user_id);
    }

    /**
     * Scope to activities the user is attached to (own, attendee, lead-created,
     * or opportunity-accessible).
     */
    public function scopeAccessibleBy(Builder $query, User $user): Builder
    {
        if ($user->hasRole('Super Admin')) {
            return $query;
        }

        return $query->where(function (Builder $query) use ($user): void {
            $query->where('user_id', $user->id)
                ->orWhereHas('attendees', fn (Builder $attendees) => $attendees->whereKey($user->getKey()))
                ->orWhereHas('lead', fn (Builder $lead) => $lead->where('created_by', $user->id))
                ->orWhereHas('opportunity', fn (Builder $opportunity) => $opportunity->accessibleBy($user));
        });
    }
}
