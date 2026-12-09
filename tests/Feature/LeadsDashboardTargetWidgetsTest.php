<?php

use App\Filament\Pages\LeadsDashboard;
use App\Filament\Pages\SalesDashboard;
use App\Filament\Widgets\Reports\TargetVsLeadsWidget;
use App\Filament\Widgets\Reports\TargetVsLeadWidget;
use App\Filament\Widgets\Reports\TargetVsOrdersWidget;
use App\Filament\Widgets\Reports\TargetVsOrderWidget;

it('registers lead target comparison widgets on the Leads dashboard', function (): void {
    $widgets = (new LeadsDashboard)->getWidgets();

    expect($widgets)->toContain(TargetVsLeadsWidget::class)
        ->and($widgets)->toContain(TargetVsLeadWidget::class);
});

it('does not register order target comparison widgets on the Leads dashboard', function (): void {
    $widgets = (new LeadsDashboard)->getWidgets();

    expect($widgets)->not->toContain(TargetVsOrdersWidget::class)
        ->and($widgets)->not->toContain(TargetVsOrderWidget::class);
});

it('keeps lead target comparison widgets off the Sales dashboard', function (): void {
    $widgets = (new SalesDashboard)->getWidgets();

    expect($widgets)->not->toContain(TargetVsLeadsWidget::class)
        ->and($widgets)->not->toContain(TargetVsLeadWidget::class);
});
