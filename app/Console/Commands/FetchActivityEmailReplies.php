<?php

namespace App\Console\Commands;

use App\Services\ActivityReplyRecorder;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Webklex\PHPIMAP\ClientManager;
use Webklex\PHPIMAP\Message;

class FetchActivityEmailReplies extends Command
{
    protected $signature = 'activity-emails:fetch-replies';

    protected $description = 'Read the shared inbox and file customer replies under their activities';

    public function handle(ActivityReplyRecorder $recorder): int
    {
        $imap = config('mail.inbound.imap');

        if (blank($imap['host']) || blank(config('mail.inbound.address'))) {
            $this->warn('Inbound mailbox is not configured; skipping.');

            return Command::SUCCESS;
        }

        $client = (new ClientManager)->make([
            'host' => $imap['host'],
            'port' => (int) $imap['port'],
            'encryption' => $imap['encryption'],
            'validate_cert' => true,
            'username' => $imap['username'],
            'password' => $imap['password'],
            'protocol' => 'imap',
        ]);
        $client->connect();

        $recorded = 0;

        /** @var Message $message */
        foreach ($client->getFolder('INBOX')->query()->unseen()->get() as $message) {
            $reply = $recorder->record(
                recipients: $this->recipients($message),
                from: (string) ($message->getFrom()->first()?->mail ?? ''),
                subject: (string) $message->getSubject(),
                plainBody: (string) ($message->getTextBody() ?: strip_tags((string) $message->getHTMLBody())),
                messageId: (string) $message->getMessageId() ?: null,
                receivedAt: Carbon::parse((string) $message->getDate()),
            );

            if ($reply) {
                $recorded++;
                $message->setFlag('Seen');
            }
        }

        $this->info("Recorded {$recorded} repl".($recorded === 1 ? 'y' : 'ies').'.');

        return Command::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private function recipients(Message $message): array
    {
        $addresses = [];

        foreach (['to', 'cc', 'delivered_to', 'x_original_to'] as $header) {
            foreach ($message->get($header)->all() as $value) {
                $addresses[] = is_object($value) && isset($value->mail) ? $value->mail : (string) $value;
            }
        }

        return $addresses;
    }
}
