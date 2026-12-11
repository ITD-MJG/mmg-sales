<?php

use App\Models\OrgUnit;
use App\Models\Target;
use App\Models\User;
use App\Policies\TargetPolicy;
use App\Services\DashboardMetricsService;
use App\Services\ScopeResolver;
use App\Services\TargetScopeService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\seed;

uses(RefreshDatabase::class);

beforeEach(function () {
    seed(RolesAndPermissionsSeeder::class);
});

/**
 * @return array{0: User, 1: User, 2: User}
 */
function managerWithTwoReps(): array
{
    $manager = User::factory()->create();
    $manager->assignRole('Sales Manager');

    $unit = OrgUnit::factory()->create([
        'name' => 'RSM Barat',
        'leader_user_id' => $manager->id,
    ]);

    $firstRep = User::factory()->create(['org_unit_id' => $unit->id]);
    $secondRep = User::factory()->create(['org_unit_id' => $unit->id]);
    $firstRep->assignRole('Sales Staff');
    $secondRep->assignRole('Sales Staff');

    return [$manager, $firstRep, $secondRep];
}

function targetFor(User $user, int $monthlyTarget, ?int $month = null): Target
{
    return Target::query()->create([
        'user_id' => $user->id,
        'year' => (int) now()->year,
        'month' => $month ?? (int) now()->month,
        'monthly_target' => $monthlyTarget,
    ]);
}

it('adds up the reps below a manager and ignores the manager row', function () {
    [$manager, $firstRep, $secondRep] = managerWithTwoReps();

    targetFor($firstRep, 1_000_000);
    targetFor($secondRep, 2_000_000);
    targetFor($manager, 9_000_000);

    $owners = TargetScopeService::ownerIdsFor($manager);

    expect($owners)->toEqualCanonicalizing([$firstRep->id, $secondRep->id])
        ->and(Target::query()->whereIn('user_id', $owners)->sum('monthly_target'))->toBe('3000000.00')
        ->and(TargetScopeService::isManager($manager))->toBeTrue()
        ->and(TargetScopeService::isManager($firstRep))->toBeFalse();
});

it('counts a rep once even when the book holds a supervisor above them', function () {
    [$manager, $firstRep, $secondRep] = managerWithTwoReps();

    targetFor($firstRep, 1_000_000);
    targetFor($secondRep, 2_000_000);

    expect(ScopeResolver::bookUserIds($manager))
        ->toEqualCanonicalizing([$manager->id, $firstRep->id, $secondRep->id])
        ->and(TargetScopeService::ownerIdsFor($manager))->toEqualCanonicalizing([$firstRep->id, $secondRep->id]);
});

it('lets a manager read a rep target without being allowed to change it', function () {
    [$manager, $firstRep] = managerWithTwoReps();
    $target = targetFor($firstRep, 1_000_000);

    $policy = new TargetPolicy;

    expect($policy->view($manager, $target))->toBeTrue()
        ->and($policy->update($manager, $target))->toBeFalse()
        ->and($policy->delete($manager, $target))->toBeFalse();
});

it('still lets a rep read and change their own target', function () {
    [$manager, $firstRep] = managerWithTwoReps();
    $target = targetFor($firstRep, 1_000_000);

    $policy = new TargetPolicy;

    expect($policy->view($firstRep, $target))->toBeTrue()
        ->and($policy->update($firstRep, $target))->toBeTrue()
        ->and($policy->delete($firstRep, $target))->toBeTrue();
});

it('rolls a manager selection up to their team in the dashboard totals', function () {
    [$manager, $firstRep, $secondRep] = managerWithTwoReps();

    targetFor($firstRep, 1_000_000);
    targetFor($secondRep, 2_000_000);
    targetFor($manager, 9_000_000);

    $metrics = app(DashboardMetricsService::class);
    $months = [now()->startOfMonth()];

    expect(array_sum($metrics->monthlyTargets($months, $manager->id)))->toBe(3_000_000.0);
});

it('leaves manager rows out of the company-wide dashboard total', function () {
    [$manager, $firstRep, $secondRep] = managerWithTwoReps();

    targetFor($firstRep, 1_000_000);
    targetFor($secondRep, 2_000_000);
    targetFor($manager, 9_000_000);

    $rows = app(DashboardMetricsService::class)->targetTotalsByUser([now()->startOfMonth()]);
    expect($rows)->not->toHaveKey($manager->id)
        ->and($rows[$firstRep->id] ?? null)->not->toBeNull()
        ->and($rows[$secondRep->id] ?? null)->not->toBeNull();
});
