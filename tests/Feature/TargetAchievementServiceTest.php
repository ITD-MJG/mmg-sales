<?php

use App\DTOs\ReportFilterData;
use App\Models\Lead;
use App\Models\Order;
use App\Models\Target;
use App\Models\User;
use App\Services\Reports\TargetAchievementService;
use Carbon\Carbon;

function monthlyTargetFilters(User $user, array $overrides = []): ReportFilterData
{
    return new ReportFilterData(...array_merge([
        'startDate' => Carbon::now()->startOfMonth(),
        'endDate' => Carbon::now()->endOfMonth(),
        'userId' => $user->id,
    ], $overrides));
}

it('returns zeroed data when no user is selected', function () {
    $service = new TargetAchievementService;
    $result = $service->generate(new ReportFilterData(
        startDate: Carbon::now()->startOfMonth(),
        endDate: Carbon::now()->endOfMonth(),
    ));

    expect($result->monthlyTarget)->toBe(0.0);
    expect($result->orderAchievement)->toBe(0.0);
    expect($result->monthlyBreakdown)->toBeEmpty();
});

it('compares orders against the monthly target', function () {
    $user = User::factory()->create();

    Target::create([
        'user_id' => $user->id,
        'year' => Carbon::now()->year,
        'month' => Carbon::now()->month,
        'monthly_target' => 100000,
    ]);

    Order::factory()->create([
        'sales_id' => $user->id,
        'order_date' => Carbon::now()->format('Y-m-d'),
        'total_amount' => 50000,
    ]);

    $result = (new TargetAchievementService)->generate(monthlyTargetFilters($user));

    expect($result->monthlyTarget)->toBe(100000.0);
    expect($result->totalOrderRevenue)->toBe(50000.0);
    expect($result->orderAchievement)->toBe(50.0);
});

it('compares lead pipeline value against the monthly target', function () {
    $user = User::factory()->create();

    Target::create([
        'user_id' => $user->id,
        'year' => Carbon::now()->year,
        'month' => Carbon::now()->month,
        'monthly_target' => 200000,
    ]);

    Lead::factory()->create([
        'created_by' => $user->id,
        'estimated_revenue' => 80000,
    ]);

    $result = (new TargetAchievementService)->generate(monthlyTargetFilters($user));

    expect($result->totalLeadValue)->toBe(80000.0);
    expect($result->leadAchievement)->toBe(40.0);
});

it('only counts records belonging to the selected user', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();

    Target::create([
        'user_id' => $user->id,
        'year' => Carbon::now()->year,
        'month' => Carbon::now()->month,
        'monthly_target' => 100000,
    ]);

    Order::factory()->create([
        'sales_id' => $user->id,
        'order_date' => Carbon::now()->format('Y-m-d'),
        'total_amount' => 10000,
    ]);
    Order::factory()->create([
        'sales_id' => $other->id,
        'order_date' => Carbon::now()->format('Y-m-d'),
        'total_amount' => 999999,
    ]);

    $result = (new TargetAchievementService)->generate(monthlyTargetFilters($user));

    expect($result->totalOrderRevenue)->toBe(10000.0);
    expect($result->totalOrders)->toBe(1);
});

it('excludes orders outside the date range', function () {
    $user = User::factory()->create();

    Order::factory()->create([
        'sales_id' => $user->id,
        'order_date' => Carbon::now()->format('Y-m-d'),
        'total_amount' => 10000,
    ]);
    Order::factory()->create([
        'sales_id' => $user->id,
        'order_date' => Carbon::now()->subMonths(3)->format('Y-m-d'),
        'total_amount' => 50000,
    ]);

    $result = (new TargetAchievementService)->generate(monthlyTargetFilters($user));

    expect($result->totalOrderRevenue)->toBe(10000.0);
});

it('builds a monthly breakdown covering the whole range', function () {
    $user = User::factory()->create();

    Target::create([
        'user_id' => $user->id,
        'year' => Carbon::now()->year,
        'month' => Carbon::now()->month,
        'monthly_target' => 100000,
    ]);

    Order::factory()->create([
        'sales_id' => $user->id,
        'order_date' => Carbon::now()->format('Y-m-d'),
        'total_amount' => 25000,
    ]);

    Lead::factory()->create([
        'created_by' => $user->id,
        'estimated_revenue' => 40000,
    ]);

    $result = (new TargetAchievementService)->generate(monthlyTargetFilters(
        $user,
        ['endDate' => Carbon::now()->addMonths(2)->endOfMonth()],
    ));

    expect($result->monthlyBreakdown)->toHaveCount(3);

    $current = $result->monthlyBreakdown->first();
    expect($current['target'])->toBe(100000.0);
    expect($current['orders'])->toBe(25000.0);
    expect($current['leads'])->toBe(40000.0);
    expect($current['order_achievement'])->toBe(25.0);
    expect($current['lead_achievement'])->toBe(40.0);
});

it('credits orders to sales_id and leads to creator or collaborator', function () {
    $importer = User::factory()->create();
    $rep = User::factory()->create();
    $collaborator = User::factory()->create();
    $start = Carbon::now()->startOfYear()->addDays(5);

    Order::factory()->create(['created_by' => $importer->id, 'sales_id' => $rep->id, 'total_amount' => 800000, 'order_date' => $start->format('Y-m-d')]);
    Lead::factory()->create(['created_by' => $importer->id, 'estimated_revenue' => 400000, 'created_at' => $start])
        ->collaborators()->attach($collaborator->id);

    $filters = fn (User $user): ReportFilterData => new ReportFilterData(
        startDate: Carbon::now()->startOfYear(),
        endDate: Carbon::now()->endOfYear(),
        userId: $user->id,
    );
    $service = new TargetAchievementService;

    expect($service->generate($filters($rep))->totalOrderRevenue)->toBe(800000.0)
        ->and($service->generate($filters($importer))->totalOrderRevenue)->toBe(0.0)
        ->and($service->generate($filters($collaborator))->totalLeadValue)->toBe(400000.0)
        ->and($service->generate($filters($rep))->totalLeadValue)->toBe(0.0);
});
