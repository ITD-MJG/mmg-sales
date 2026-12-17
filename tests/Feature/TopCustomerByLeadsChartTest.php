<?php

use App\Filament\Widgets\TopCustomerByLeadsChart;
use App\Models\Customer;
use App\Models\Department;
use App\Models\Lead;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Support\RawJs;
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

        public function options(): array|RawJs
        {
            return $this->getOptions();
        }

        public function rawOptions(): string
        {
            $options = $this->getOptions();

            return $options instanceof RawJs ? $options->toHtml() : json_encode($options);
        }

        public function maxHeight(): ?string
        {
            return $this->getMaxHeight();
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

it('shows the full customer name in the tooltip for a truncated label', function () {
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

    $widget = topCustomerWidget();
    $data = $widget->data();
    $raw = $widget->rawOptions();

    expect($data['datasets'][0]['fullCustomerNames'])->toBe([$customer->name])
        ->and($raw)->toContain('tooltip')
        ->and($raw)->toContain('callbacks')
        ->and($raw)->toContain('fullCustomerNames');
});

it('uses slimmer horizontal bars with tighter spacing', function () {
    $admin = User::factory()->create();
    $admin->assignRole('Super Admin');
    actingAs($admin);

    $widget = topCustomerWidget();

    expect($widget->data()['datasets'][0]['maxBarThickness'])->toBe(18)
        ->and($widget->maxHeight())->toBe('200px');
});

it('renders as a horizontal bar chart', function () {
    $raw = topCustomerWidget()->rawOptions();

    expect(topCustomerWidget()->chartType())->toBe('bar')
        ->and($raw)->toContain("indexAxis: 'y'")
        ->and($raw)->not->toContain('interaction')
        ->and($raw)->not->toContain('mode:')
        ->and($raw)->not->toContain('intersect:');
});

it('renders on the dashboard without leads', function () {
    $admin = User::factory()->create();
    $admin->assignRole('Super Admin');
    actingAs($admin);

    Livewire::test(TopCustomerByLeadsChart::class)->assertOk();
});
