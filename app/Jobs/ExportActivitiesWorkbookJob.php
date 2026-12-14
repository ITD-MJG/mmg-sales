<?php

namespace App\Jobs;

use App\Exports\ActivitiesExport;
use App\Models\Activity;
use App\Models\User;
use Filament\Notifications\Notification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

/**
 * Builds the single-sheet activities workbook off-request so large exports do
 * not run inside the PHP request.
 */
class ExportActivitiesWorkbookJob implements ShouldQueue
{
    use Queueable;

    private const PENDING_SESSION_KEY = 'activities_exports_pending';

    /** Seconds after which a tracked export that never reported back is dropped. */
    private const PENDING_TTL = 1200;

    public int $timeout = 900;

    public int $tries = 1;

    /**
     * @param  array<int, int>  $activityIds
     */
    public function __construct(
        public array $activityIds,
        public int $userId,
        public string $fileName,
    ) {}

    public function handle(): void
    {
        $user = User::find($this->userId);

        if (! $user) {
            return;
        }

        self::pruneOldExports();

        $path = self::directory().'/'.$this->fileName;

        Excel::store(
            new ActivitiesExport(
                Activity::query()->whereKey($this->activityIds)->orderBy('performed_at')->orderBy('id'),
            ),
            $path,
            'local',
        );

        // The requester's open Activities page picks this up (see
        // collectReadyDownloads) and opens the browser download.
        Cache::put(
            self::readyKey($this->userId, $this->fileName),
            URL::temporarySignedRoute('storage.local', now()->addDays(7), ['path' => $path], false),
            now()->addDays(7),
        );
    }

    public function failed(Throwable $e): void
    {
        // An empty marker tells the requester's page to stop waiting for this file.
        Cache::put(self::readyKey($this->userId, $this->fileName), '', now()->addDays(7));

        $user = User::find($this->userId);

        if (! $user) {
            return;
        }

        Notification::make()
            ->title('Activities export failed')
            ->body('The workbook could not be generated: '.$e->getMessage())
            ->danger()
            ->persistent()
            ->sendToDatabase($user);
    }

    public static function readyKey(int $userId, string $fileName): string
    {
        return "activities-export-ready:{$userId}:{$fileName}";
    }

    /**
     * Remember in the requester's session that this export is being built.
     */
    public static function trackPending(string $fileName): void
    {
        session()->push(self::PENDING_SESSION_KEY, ['file' => $fileName, 'queued_at' => now()->getTimestamp()]);
    }

    public static function hasPendingDownloads(): bool
    {
        return session()->get(self::PENDING_SESSION_KEY, []) !== [];
    }

    /**
     * Signed URLs of the tracked exports that finished since the last call.
     * Failed exports and ones that outlived the job timeout are forgotten.
     *
     * @return array<int, string>
     */
    public static function collectReadyDownloads(int $userId): array
    {
        $urls = [];
        $stillPending = [];
        $expiry = now()->subSeconds(self::PENDING_TTL)->getTimestamp();

        foreach (session()->get(self::PENDING_SESSION_KEY, []) as $pending) {
            $result = Cache::pull(self::readyKey($userId, $pending['file']));

            if ($result === null) {
                if ($pending['queued_at'] > $expiry) {
                    $stillPending[] = $pending;
                }

                continue;
            }

            if ($result !== '') {
                $urls[] = $result;
            }
        }

        session()->put(self::PENDING_SESSION_KEY, $stillPending);

        return $urls;
    }

    public static function directory(): string
    {
        return 'exports/activities';
    }

    protected static function pruneOldExports(): void
    {
        $disk = Storage::disk('local');
        $cutoff = now()->subDays(7)->getTimestamp();

        foreach ($disk->files(self::directory()) as $path) {
            if ($disk->lastModified($path) < $cutoff) {
                $disk->delete($path);
            }
        }
    }
}
