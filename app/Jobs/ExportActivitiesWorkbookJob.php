<?php

namespace App\Jobs;

use App\Exports\ActivitiesExport;
use App\Models\Activity;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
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

        Notification::make()
            ->title('Activities export ready')
            ->body(count($this->activityIds).' activities. The download link expires in 7 days.')
            ->success()
            ->persistent()
            ->actions([
                Action::make('download')
                    ->label('Download Excel')
                    ->url(URL::temporarySignedRoute('storage.local', now()->addDays(7), ['path' => $path], false))
                    ->button(),
            ])
            ->sendToDatabase($user);
    }

    public function failed(Throwable $e): void
    {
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
