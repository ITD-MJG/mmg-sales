<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Filament\Resources\Users\Widgets\UserTargetStatsWidget;
use App\Filament\Widgets\Reports\TargetVsLeadWidget;
use App\Filament\Widgets\Reports\TargetVsOrderWidget;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewUser extends ViewRecord
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return [
            UserTargetStatsWidget::class,
            TargetVsLeadWidget::class,
            TargetVsOrderWidget::class,
        ];
    }

    public function getHeaderWidgetsColumns(): int|array
    {
        return 2;
    }

    /**
     * The Target Report widgets read their scope from page filters; here the
     * only filter is the user being viewed.
     */
    public function getWidgetData(): array
    {
        return [
            'pageFilters' => ['user_id' => $this->getRecord()->getKey()],
        ];
    }
}
