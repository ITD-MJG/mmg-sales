<?php

namespace App\Services;

use App\Models\ActivityEmail;
use App\Notifications\ActivityReplyEmail;
use Carbon\CarbonInterface;

/**
 * Files a customer's reply under the activity whose email it answers.
 *
 * The match is the token in the plus-address the original email used as
 * Reply-To; anything without a known token is ignored.
 */
class ActivityReplyRecorder
{
    /**
     * @param  list<string>  $recipients  every address the reply was delivered to
     */
    public function record(
        array $recipients,
        string $from,
        string $subject,
        string $plainBody,
        ?string $messageId,
        CarbonInterface $receivedAt,
    ): ?ActivityEmail {
        $original = $this->originalFor($recipients);

        if (! $original) {
            return null;
        }

        if ($messageId && ActivityEmail::where('message_id', $messageId)->exists()) {
            return null;
        }

        $activity = $original->activity;

        // Mail clients return plain text; escape it because the history renders HTML.
        $reply = $activity->emails()->create([
            'direction' => 'inbound',
            'from_address' => $from,
            'to' => $original->replyAddress() ?? (string) config('mail.inbound.address'),
            'subject' => $subject,
            'message_id' => $messageId,
            'body' => nl2br(e(trim($plainBody))),
            'sent_at' => $receivedAt,
        ]);

        if ($activity->lead) {
            $activity->lead->forceFill(['last_contacted_at' => $receivedAt])->save();
        }

        $original->user?->notify(new ActivityReplyEmail($reply));

        return $reply;
    }

    /**
     * @param  list<string>  $recipients
     */
    private function originalFor(array $recipients): ?ActivityEmail
    {
        foreach ($recipients as $address) {
            if (preg_match('/\+([a-z0-9]{24})@/i', $address, $match)) {
                $original = ActivityEmail::where('reply_token', strtolower($match[1]))->first();

                if ($original) {
                    return $original;
                }
            }
        }

        return null;
    }
}
