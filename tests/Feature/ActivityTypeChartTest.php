<?php

use App\Filament\Widgets\ActivityTypeChart;
use App\Models\Activity;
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

function activityTypeWidget(): ActivityTypeChart
{
    return new class extends ActivityTypeChart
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
    };
}

it('counts activities by type, most common first', function () {
    $admin = User::factory()->create();
    $admin->assignRole('Super Admin');

    Activity::factory()->count(3)->create(['type' => 'Call']);
    Activity::factory()->count(5)->create(['type' => 'Online Meeting']);
    Activity::factory()->count(1)->create(['type' => 'Demo']);

    actingAs($admin);

    $data = activityTypeWidget()->data();

    expect($data['labels'])->toBe(['Online Meeting', 'Call', 'Demo'])
        ->and($data['datasets'][0]['data'])->toBe([5, 3, 1]);
});

it('scopes activity counts to the viewer', function () {
    $staff = User::factory()->create();
    $staff->assignRole('Sales Staff');

    $other = User::factory()->create();
    $other->assignRole('Sales Staff');

    Activity::factory()->count(2)->create(['type' => 'Call', 'user_id' => $staff->id]);
    Activity::factory()->count(4)->create(['type' => 'Call', 'user_id' => $other->id]);

    actingAs($staff);

    $data = activityTypeWidget()->data();

    expect($data['labels'])->toBe(['Call'])
        ->and($data['datasets'][0]['data'])->toBe([2]);
});

it('renders as a horizontal bar chart', function () {
    $widget = activityTypeWidget();

    expect($widget->chartType())->toBe('bar')
        ->and($widget->options()['indexAxis'])->toBe('y')
        ->and($widget->options()['interaction'])->toBe(['mode' => 'index', 'intersect' => false])
        ->and($widget->options()['plugins']['tooltip']['mode'])->toBe('index')
        ->and($widget->options()['plugins']['tooltip']['intersect'])->toBeFalse();
});

it('renders on the dashboard without activities', function () {
    $admin = User::factory()->create();
    $admin->assignRole('Super Admin');
    actingAs($admin);

    Livewire::test(ActivityTypeChart::class)->assertOk();
});
