<?php

namespace Tests\Feature;

use App\Enums\Role as RoleEnum;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Models\Customer;
use App\Models\Department;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrgUnit;
use App\Models\Principal;
use App\Models\Territory;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\seed;
use function Pest\Livewire\livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    seed(RolesAndPermissionsSeeder::class);

    $this->admin = User::factory()->create();
    $this->admin->assignRole('Super Admin');
    actingAs($this->admin);
});

function orderWithSales(User $sales, array $attributes = []): Order
{
    return Order::factory()->create([
        'sales_id' => $sales->id,
        'order_date' => '2026-03-10',
        'total_amount' => 100,
        ...$attributes,
    ]);
}

it('filters orders by sales rep', function () {
    $repA = User::factory()->create();
    $repB = User::factory()->create();

    $orderA = orderWithSales($repA);
    $orderB = orderWithSales($repB);

    livewire(ListOrders::class)
        ->filterTable('sales_id', $repA->id)
        ->assertCanSeeTableRecords([$orderA])
        ->assertCanNotSeeTableRecords([$orderB]);
});

it('filters orders by territory through the sales rep', function () {
    $bali = Territory::factory()->create();
    $java = Territory::factory()->create();

    $baliUnit = OrgUnit::factory()->create();
    $baliUnit->territories()->sync([$bali->id]);
    $javaUnit = OrgUnit::factory()->create();
    $javaUnit->territories()->sync([$java->id]);

    $orderBali = orderWithSales(User::factory()->create(['org_unit_id' => $baliUnit->id]));
    $orderJava = orderWithSales(User::factory()->create(['org_unit_id' => $javaUnit->id]));

    livewire(ListOrders::class)
        ->filterTable('territory_id', $bali->id)
        ->assertCanSeeTableRecords([$orderBali])
        ->assertCanNotSeeTableRecords([$orderJava]);
});

it('filters orders by sales supervisor through the sales rep', function () {
    $department = Department::factory()->create(['name' => Department::SALES]);
    $supervisor = User::factory()->create(['department_id' => $department->id]);
    $supervisor->assignRole(RoleEnum::AreaSalesManager->value);
    $otherSupervisor = User::factory()->create(['department_id' => $department->id]);
    $otherSupervisor->assignRole(RoleEnum::AreaSalesManager->value);

    $supervisedUnit = OrgUnit::factory()->create(['leader_user_id' => $supervisor->id]);
    $otherUnit = OrgUnit::factory()->create(['leader_user_id' => $otherSupervisor->id]);

    $orderSupervised = orderWithSales(User::factory()->create(['org_unit_id' => $supervisedUnit->id]));
    $orderOther = orderWithSales(User::factory()->create(['org_unit_id' => $otherUnit->id]));

    livewire(ListOrders::class)
        ->filterTable('sales_supervisor_id', $supervisor->id)
        ->assertCanSeeTableRecords([$orderSupervised])
        ->assertCanNotSeeTableRecords([$orderOther]);
});

it('filters orders by customer', function () {
    $customer = Customer::factory()->create();
    $otherCustomer = Customer::factory()->create();

    $orderCustomer = orderWithSales($this->admin, ['end_customer_id' => $customer->id]);
    $orderOther = orderWithSales($this->admin, ['end_customer_id' => $otherCustomer->id]);

    livewire(ListOrders::class)
        ->filterTable('customer_id', $customer->id)
        ->assertCanSeeTableRecords([$orderCustomer])
        ->assertCanNotSeeTableRecords([$orderOther]);
});

it('filters orders by principal on the order or its items', function () {
    $principal = Principal::factory()->create();
    $otherPrincipal = Principal::factory()->create();

    $orderHeader = orderWithSales($this->admin, ['principal_id' => $principal->id]);
    $orderItem = orderWithSales($this->admin);
    OrderItem::factory()->create(['order_id' => $orderItem->id, 'principal_id' => $principal->id]);
    $orderOther = orderWithSales($this->admin, ['principal_id' => $otherPrincipal->id]);

    livewire(ListOrders::class)
        ->filterTable('principal_id', $principal->id)
        ->assertCanSeeTableRecords([$orderHeader, $orderItem])
        ->assertCanNotSeeTableRecords([$orderOther]);
});

it('filters orders by marketing user assigned to the principal', function () {
    $marketing = User::factory()->create();

    $principal = Principal::factory()->create();
    $principal->marketingUsers()->attach($marketing->id);

    $orderMarketing = orderWithSales($this->admin, ['principal_id' => $principal->id]);
    $orderOther = orderWithSales($this->admin, ['principal_id' => Principal::factory()->create()->id]);

    livewire(ListOrders::class)
        ->filterTable('marketing_id', $marketing->id)
        ->assertCanSeeTableRecords([$orderMarketing])
        ->assertCanNotSeeTableRecords([$orderOther]);
});

it('filters orders by year', function () {
    $thisYear = orderWithSales($this->admin, ['order_date' => '2026-03-10']);
    $lastYear = orderWithSales($this->admin, ['order_date' => '2025-12-31']);

    livewire(ListOrders::class)
        ->filterTable('order_year', 2026)
        ->assertCanSeeTableRecords([$thisYear])
        ->assertCanNotSeeTableRecords([$lastYear]);
});
