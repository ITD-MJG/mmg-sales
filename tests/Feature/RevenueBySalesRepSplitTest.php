<?php

use App\Filament\Widgets\Reports\TopSalesRepresentativesWidget;
use App\Filament\Widgets\SalesRepRevenueLeaderboardWidget;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Livewire\livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->actingAs(User::factory()->create(['is_active' => true]));
});

it('shows PO and invoice columns in both sales rep revenue widgets', function (string $widget): void {
    livewire($widget)
        ->assertTableColumnExists('po')
        ->assertTableColumnExists('invoice')
        ->assertTableColumnDoesNotExist('revenue');
})->with([
    [SalesRepRevenueLeaderboardWidget::class],
    [TopSalesRepresentativesWidget::class],
])->group('dashboard');
