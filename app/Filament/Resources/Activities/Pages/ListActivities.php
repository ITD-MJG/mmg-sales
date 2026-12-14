<?php

namespace App\Filament\Resources\Activities\Pages;

use App\Filament\Resources\Activities\ActivityResource;
use App\Jobs\ExportActivitiesWorkbookJob;
use App\Services\ScopeResolver;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;

class ListActivities extends ListRecords
{
    protected static string $resource = ActivityResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }

    public function getHeader(): ?View
    {
        return view('filament.resources.activities.export-download-poller');
    }

    /**
     * Polled while a queued export is pending: opens the browser download for
     * each workbook that finished.
     */
    public function downloadReadyExports(): void
    {
        foreach (ExportActivitiesWorkbookJob::collectReadyDownloads(auth()->id()) as $url) {
            $this->js('const a = document.createElement("a"); a.href = '.json_encode($url).'; a.download = ""; document.body.appendChild(a); a.click(); a.remove();');
        }
    }

    public function getTabs(): array
    {
        $user = auth()->user();

        $tabs = [];

        // A global viewer (Super Admin, Management Director) has no ownership
        // line: no team means no team tab, and their own activity log
        // is usually empty, so "My Activities" is the only tab that renders
        // and the list looks unreachable. Give them the unfiltered view and
        // open on it.
        //
        // Marketing hits the same dead end from the other side: their rule is
        // "every activity attached to a lead", they own none of them, so the
        // unfiltered tab is the only one that shows their actual scope.
        if ($user?->hasGlobalVisibility() || $user?->isMarketingDepartment()) {
            $tabs['all'] = Tab::make('All Activities');
        }

        $tabs['my'] = Tab::make('My Activities')
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('user_id', $user?->id));

        $teamIds = ScopeResolver::teamUserIds($user);

        if ($teamIds !== []) {
            $tabs['team'] = Tab::make('My Team Activities')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereIn('user_id', $teamIds));
        }

        return $tabs;
    }

    public function getDefaultActiveTab(): string
    {
        $user = auth()->user();

        return $user?->hasGlobalVisibility() || $user?->isMarketingDepartment() ? 'all' : 'my';
    }
}
