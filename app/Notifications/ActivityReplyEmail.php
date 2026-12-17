<?php

namespace App\Notifications;

use App\Filament\Resources\Activities\ActivityResource;
use App\Models\ActivityEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ActivityReplyEmail extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public ActivityEmail $reply) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $activity = $this->reply->activity;

        return (new MailMessage)
            ->subject('Reply received on '.$activity->activity_code)
            ->greeting('Hello '.$notifiable->name.',')
            ->line($this->reply->from_address.' replied to your email "'.$activity->subject.'".')
            ->action('View Activity', ActivityResource::getUrl('view', ['record' => $activity]));
    }
}
