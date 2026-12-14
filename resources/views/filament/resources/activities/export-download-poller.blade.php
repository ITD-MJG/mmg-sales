@if (\App\Jobs\ExportActivitiesWorkbookJob::hasPendingDownloads())
    <div wire:poll.3s="downloadReadyExports"></div>
@endif
