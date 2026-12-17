<?php

namespace App\Models;

use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActivityEmail extends Model
{
    use HasFactory, HasUuid;

    protected $fillable = [
        'activity_id',
        'direction',
        'user_id',
        'from_address',
        'to',
        'cc',
        'subject',
        'message_id',
        'reply_token',
        'body',
        'attachment_path',
        'sent_at',
    ];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime'];
    }

    public function isInbound(): bool
    {
        return $this->direction === 'inbound';
    }

    /**
     * Plus-address of the shared inbox that routes a customer's reply back to
     * this email's activity, or null when no inbox is configured.
     */
    public function replyAddress(): ?string
    {
        $inbox = config('mail.inbound.address');

        if (! $inbox || ! $this->reply_token || ! str_contains($inbox, '@')) {
            return null;
        }

        [$local, $domain] = explode('@', $inbox, 2);

        return "{$local}+{$this->reply_token}@{$domain}";
    }

    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
