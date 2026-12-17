<?php

namespace App\Filament\Resources\Activities\Pages;

use App\Filament\Resources\Activities\ActivityResource;
use App\Mail\ActivityEmailMail;
use App\Models\ActivityEmail;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

class CreateActivity extends CreateRecord
{
    protected static string $resource = ActivityResource::class;

    /** @var array{to?: string, cc?: ?string, subject?: string, body?: string}|null */
    protected ?array $email = null;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $email = Arr::pull($data, 'email');

        $this->email = $data['type'] === 'Email' ? $email : null;

        return $data;
    }

    protected function afterCreate(): void
    {
        if (! $this->email) {
            return;
        }

        $email = new ActivityEmail([
            ...Arr::only($this->email, ['to', 'cc', 'subject', 'body']),
            'attachment_path' => $this->email['attachment'] ?? null,
            'user_id' => auth()->id(),
            'reply_token' => Str::lower(Str::random(24)),
            'sent_at' => now(),
        ]);
        $email->activity()->associate($this->record);

        try {
            $mail = Mail::to($email->to);

            if ($email->cc) {
                $mail->cc($email->cc);
            }

            $mail->send(new ActivityEmailMail($email));
        } catch (Throwable $e) {
            report($e);

            Notification::make()
                ->danger()
                ->title('Activity saved, but the email could not be sent')
                ->body('Compose it again from a new activity or send it manually.')
                ->persistent()
                ->send();

            return;
        }

        $email->save();
    }

    protected function getCreatedNotification(): ?Notification
    {
        return Notification::make()
            ->success()
            ->title('Activity created successfully');
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
