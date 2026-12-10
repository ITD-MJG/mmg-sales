<?php

use App\DTOs\ReportFilterData;
use App\Models\Department;
use App\Models\Order;
use App\Models\OrgUnit;
use App\Models\Territory;
use App\Models\User;
use App\Services\Reports\SalesReportService;
use Database\Seeders\RolesAndPermissionsSeeder;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\seed;

/**
 * Analytics reports are company reporting for every department that does not
 * carry the number. Only Sales holds a personal book here; Marketing keeps the
 * assigned-principal ceiling instead, so it never falls under this rule.
 */
beforeEach(function () {
    seed(RolesAndPermissionsSeeder::class);

    $this->travelTo('2026-06-15');

    $sales = Department::factory()->create(['name' => Department::SALES]);

    $this->rep = User::factory()->create(['department_id' => $sales->id]);
    $this->rep->assignRole('Sales Staff');

    $this->otherRep = User::factory()->create(['department_id' => $sales->id]);
    $this->otherRep->assignRole('Sales Staff');

    $finance = Department::factory()->create(['name' => 'Finance & Accounting']);

    // An own-records role: only the department decides that this viewer is not
    // narrowed to their own book.
    $this->financeUser = User::factory()->create(['department_id' => $finance->id]);
    $this->financeUser->assignRole('Sales Staff');
});

function analyticsFilters(): ReportFilterData
{
    return ReportFilterData::fromArray([
        'start_date' => now()->startOfMonth()->toDateString(),
        'end_date' => now()->endOfMonth()->toDateString(),
    ]);
}

function orderFor(User $rep): Order
{
    return Order::factory()->create([
        'sales_id' => $rep->id,
        'order_date' => now()->toDateString(),
    ]);
}

it('shows a sales rep only their own orders', function () {
    orderFor($this->rep);
    orderFor($this->otherRep);

    actingAs($this->rep);

    expect((new SalesReportService)->generate(analyticsFilters())->totalOrders)->toBe(1);
});

it('rolls a sales supervisor team into their orders', function () {
    $supervisor = User::factory()->create(['department_id' => $this->rep->department_id]);
    $supervisor->assignRole('Sales Supervisor');

    $team = OrgUnit::factory()->create(['leader_user_id' => $supervisor->id]);
    $this->otherRep->update(['org_unit_id' => $team->id]);

    orderFor($this->rep);
    orderFor($this->otherRep);

    actingAs($supervisor);

    expect((new SalesReportService)->generate(analyticsFilters())->totalOrders)->toBe(1);
});

it('rolls a territory manager area into their orders', function () {
    $jakarta = Territory::factory()->create();
    $outside = Territory::factory()->create();

    $rsm = User::factory()->create(['department_id' => $this->rep->department_id]);
    $rsm->assignRole('Regional Sales Manager');

    $area = OrgUnit::factory()->create(['leader_user_id' => $rsm->id]);
    $area->territories()->sync([$jakarta->id]);
    $this->rep->update(['org_unit_id' => $area->id]);

    $otherArea = OrgUnit::factory()->create();
    $otherArea->territories()->sync([$outside->id]);
    $this->otherRep->update(['org_unit_id' => $otherArea->id]);

    orderFor($this->rep);
    orderFor($this->otherRep);

    actingAs($rsm);

    expect((new SalesReportService)->generate(analyticsFilters())->totalOrders)->toBe(1);
});

it('shows the whole book to a viewer outside the sales department', function () {
    orderFor($this->rep);
    orderFor($this->otherRep);

    actingAs($this->financeUser);

    expect((new SalesReportService)->generate(analyticsFilters())->totalOrders)->toBe(2);
});
