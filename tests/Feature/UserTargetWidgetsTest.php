<?php

use App\Filament\Resources\Users\Pages\ViewUser;
use App\Filament\Resources\Users\Widgets\UserTargetStatsWidget;
use App\Filament\Widgets\Reports\TargetVsLeadWidget;
use App\Filament\Widgets\Reports\TargetVsOrderWidget;
use App\Models\Department;
use App\Models\Target;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    $management = Department::factory()->create(['name' => Department::MANAGEMENT]);
    $admin = User::factory()->create(['department_id' => $management->id]);
    $admin->assignRole('Management Director');
    actingAs($admin);
});

it('scopes the view page widgets to the viewed user', function () {
    $rep = User::factory()->create();

    $page = new ViewUser;
    $page->record = $rep;

    expect($page->getWidgetData())->toBe(['pageFilters' => ['user_id' => $rep->id]])
        ->and((fn (): array => $this->getHeaderWidgets())->call($page))
        ->toBe([UserTargetStatsWidget::class, TargetVsLeadWidget::class, TargetVsOrderWidget::class])
        ->and($page->getHeaderWidgetsColumns())->toBe(2);
});

it("shows the viewed user's target and order value", function () {
    $rep = User::factory()->create();
    $other = User::factory()->create();

    Target::create(['user_id' => $rep->id, 'year' => now()->year, 'month' => 1, 'monthly_target' => 1000000]);
    Target::create(['user_id' => $other->id, 'year' => now()->year, 'month' => 1, 'monthly_target' => 9000000]);

    Livewire::test(UserTargetStatsWidget::class, ['pageFilters' => ['user_id' => $rep->id]])
        ->assertSuccessful()
        ->assertSee('Total Target')
        ->assertSee('Order Value')
        ->assertSee('Total Leads')
        ->assertSee('1.000.000')
        ->assertDontSee('9.000.000');

    Livewire::test(TargetVsOrderWidget::class, ['pageFilters' => ['user_id' => $rep->id]])
        ->assertSuccessful();
});
