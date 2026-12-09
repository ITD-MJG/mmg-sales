<?php

use App\Filament\Pages\LeadsDashboard;
use App\Filament\Widgets\Reports\TargetVsLeadsWidget;
use App\Filament\Widgets\Reports\TargetVsLeadWidget;

it('keeps lead target comparison widgets off the Leads dashboard', function (): void {
    $widgets = (new LeadsDashboard)->getWidgets();

    expect($widgets)->not->toContain(TargetVsLeadsWidget::class)
        ->and($widgets)->not->toContain(TargetVsLeadWidget::class);
});
