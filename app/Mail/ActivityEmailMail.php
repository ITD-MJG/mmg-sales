<?php

namespace App\Mail;

use App\Models\ActivityEmail;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class ActivityEmailMail extends Mailable
{
    public function __construct(public ActivityEmail $email) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            replyTo: array_filter([$this->email->replyAddress() ?? $this->email->user?->email]),
            subject: $this->email->subject,
        );
    }

    public function content(): Content
    {
        return new Content(htmlString: $this->email->body);
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        if (! $this->email->attachment_path) {
            return [];
        }

        return [
            Attachment::fromStorageDisk('local', $this->email->attachment_path)
                ->as(basename($this->email->attachment_path))
                ->withMime('application/pdf'),
        ];
    }
}
