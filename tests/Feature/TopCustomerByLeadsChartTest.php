<?php

use App\Filament\Widgets\TopCustomerByLeadsChart;
use App\Models\Customer;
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

function topCustomerWidget(): TopCustomerByLeadsChart
{
    return new class extends TopCustomerByLeadsChart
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

function topCustomerSalesStaff(): User
{
    $department = Department::query()->firstOrCreate(
        ['name' => Department::SALES],
        ['code' => 'SLS', 'description' => 'Sales'],
    );

    $user = User::factory()->create(['department_id' => $department->id]);
    $user->assignRole('Sales Staff');

    return $user;
}

it('shows only the top five customers by lead count', function () {
    $admin = User::factory()->create();
    $admin->assignRole('Super Admin');
    actingAs($admin);

    $counts = [3, 7, 1, 5, 9, 4];

    foreach ($counts as $index => $count) {
        $customer = Customer::factory()->create(['name' => 'Customer '.($index + 1)]);

        Lead::factory()->count($count)->create([
            'customer_id' => $customer->id,
            'customer_name' => $customer->name,
        ]);
    }

    $data = topCustomerWidget()->data();

    expect($data['labels'])->toBe(['Customer 5', 'Customer 2', 'Customer 4', 'Customer 6', 'Customer 1'])
        ->and($data['datasets'][0]['data'])->toBe([9, 7, 5, 4, 3]);
});

it('scopes customer lead counts to the viewer', function () {
    $staff = topCustomerSalesStaff();
    $other = User::factory()->create();
    $other->assignRole('Sales Staff');

    $ownCustomer = Customer::factory()->create(['name' => 'Own Customer']);
    $otherCustomer = Customer::factory()->create(['name' => 'Other Customer']);

    Lead::factory()->count(2)->create([
        'customer_id' => $ownCustomer->id,
        'customer_name' => $ownCustomer->name,
        'created_by' => $staff->id,
    ]);
    Lead::factory()->count(5)->create([
        'customer_id' => $otherCustomer->id,
        'customer_name' => $otherCustomer->name,
        'created_by' => $other->id,
    ]);

    actingAs($staff);

    $data = topCustomerWidget()->data();

    expect($data['labels'])->toBe(['Own Customer'])
        ->and($data['datasets'][0]['data'])->toBe([2]);
});

it('truncates long customer names so the axis stays readable', function () {
    $admin = User::factory()->create();
    $admin->assignRole('Super Admin');
    actingAs($admin);

    $customer = Customer::factory()->create([
        'name' => 'PT Sumber Makmur Sejahtera Abadi Nusantara',
    ]);

    Lead::factory()->create([
        'customer_id' => $customer->id,
        'customer_name' => $customer->name,
    ]);

    $data = topCustomerWidget()->data();

    expect($data['labels'])->toHaveCount(1)
        ->and($data['labels'][0])->toStartWith('PT Sumber')
        ->and(mb_strlen($data['labels'][0]))->toBeLessThanOrEqual(20)
        ->and($data['datasets'][0]['data'])->toBe([1]);
});

it('renders as a horizontal bar chart', function () {
    $widget = topCustomerWidget();

    expect($widget->chartType())->toBe('bar')
        ->and($widget->options()['indexAxis'])->toBe('y')
        ->and($widget->options())->not->toHaveKey('interaction')
        ->and($widget->options()['plugins'])->not->toHaveKey('tooltip');
});

it('renders on the dashboard without leads', function () {
    $admin = User::factory()->create();
    $admin->assignRole('Super Admin');
    actingAs($admin);

    Livewire::test(TopCustomerByLeadsChart::class)->assertOk();
});
