<?php

use App\Filament\Widgets\SalesRepRevenueLeaderboardWidget;
use App\Models\Department;
use App\Models\Order;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\seed;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->travelTo(Carbon::parse('2026-06-15 09:00:00'));
    seed(RolesAndPermissionsSeeder::class);

    $sales = Department::factory()->create(['name' => Department::SALES]);

    actingAs(User::factory()->create(['name' => 'Management Director'])->assignRole('Management Director'));

    $this->reps = collect(range(1, 7))->map(function (int $index) use ($sales): User {
        $rep = User::factory()->create([
            'name' => "Rep {$index}",
            'department_id' => $sales->id,
        ]);
        $rep->assignRole('Sales Staff');

        Order::factory()->create([
            'sales_id' => $rep->id,
            'order_date' => '2026-06-10',
            'total_amount' => $index * 1000,
        ]);

        return $rep;
    });
});

it('caps the leaderboard at the five best reps', function (): void {
    $rows = (fn (): array => $this->rows())->call(app(SalesRepRevenueLeaderboardWidget::class));

    expect($rows)->toHaveCount(5)
        ->and(array_column($rows, 'po'))->toBe([7000.0, 6000.0, 5000.0, 4000.0, 3000.0])
        ->and(array_column($rows, 'name'))->toBe(['Rep 7', 'Rep 6', 'Rep 5', 'Rep 4', 'Rep 3']);
});
