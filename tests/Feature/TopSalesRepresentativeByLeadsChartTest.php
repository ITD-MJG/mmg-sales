<?php

use App\Filament\Widgets\TopSalesRepresentativeByLeadsChart;
use App\Models\Department;
use App\Models\Lead;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\seed;

uses(RefreshDatabase::class);

beforeEach(function () {
    seed(RolesAndPermissionsSeeder::class);
});

function topSalesRepWidget(): TopSalesRepresentativeByLeadsChart
{
    return new class extends TopSalesRepresentativeByLeadsChart
    {
        public function data(): array
        {
            return $this->getData();
        }

        public function chartType(): string
        {
            return $this->getType();
        }

        public function options(): array
        {
            return $this->getOptions();
        }

        public function maxHeight(): ?string
        {
            return $this->getMaxHeight();
        }
    };
}

function topSalesRepStaff(): User
{
    $department = Department::query()->firstOrCreate(
        ['name' => Department::SALES],
        ['code' => 'SLS', 'description' => 'Sales'],
    );

    $user = User::factory()->create(['department_id' => $department->id]);
    $user->assignRole('Sales Staff');

    return $user;
}

it('shows only the top five sales representatives by lead count', function () {
    $admin = User::factory()->create();
    $admin->assignRole('Super Admin');
    actingAs($admin);

    $counts = [3, 7, 1, 5, 9, 4];
    $representatives = [];

    foreach ($counts as $index => $count) {
        $representative = User::factory()->create(['name' => 'Rep '.($index + 1)]);
        $representatives[] = $representative;

        Lead::factory()->count($count)->create(['created_by' => $representative->id]);
    }

    $data = topSalesRepWidget()->data();

    expect($data['labels'])->toBe(['Rep 5', 'Rep 2', 'Rep 4', 'Rep 6', 'Rep 1'])
        ->and($data['datasets'][0]['data'])->toBe([9, 7, 5, 4, 3]);
});

it('scopes sales representative lead counts to the viewer', function () {
    $staff = topSalesRepStaff();
    $other = User::factory()->create();
    $other->assignRole('Sales Staff');

    Lead::factory()->count(2)->create(['created_by' => $staff->id]);
    Lead::factory()->count(5)->create(['created_by' => $other->id]);

    actingAs($staff);

    $data = topSalesRepWidget()->data();

    expect($data['labels'])->toBe([$staff->name])
        ->and($data['datasets'][0]['data'])->toBe([2]);
});

it('uses slimmer horizontal bars with tighter spacing', function () {
    $admin = User::factory()->create();
    $admin->assignRole('Super Admin');
    actingAs($admin);

    $widget = topSalesRepWidget();

    expect($widget->data()['datasets'][0]['maxBarThickness'])->toBe(18)
        ->and($widget->maxHeight())->toBe('200px');
});

it('renders as a horizontal bar chart', function () {
    $widget = topSalesRepWidget();

    expect($widget->chartType())->toBe('bar')
        ->and($widget->options()['indexAxis'])->toBe('y')
        ->and($widget->options())->not->toHaveKey('interaction')
        ->and($widget->options()['plugins'])->not->toHaveKey('tooltip');
});

it('renders on the dashboard without leads', function () {
    $admin = User::factory()->create();
    $admin->assignRole('Super Admin');
    actingAs($admin);

    Livewire::test(TopSalesRepresentativeByLeadsChart::class)->assertOk();
});
