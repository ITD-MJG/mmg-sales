<?php

use App\Filament\Widgets\SalesRepInvoiceWidget;
use App\Filament\Widgets\SalesRepPurchaseOrderWidget;
use App\Models\Department;
use App\Models\Order;
use App\Models\PaymentStatus;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\seed;
use function Pest\Livewire\livewire;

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

        $order = Order::factory()->create([
            'sales_id' => $rep->id,
            'order_date' => '2026-06-10',
            'total_amount' => $index * 1000,
        ]);

        PaymentStatus::create([
            'order_id' => $order->id,
            'status' => 'full',
            'amount' => $index * 1000,
            'effective_date' => '2026-06-12',
        ]);

        return $rep;
    });
});

it('ranks every rep by PO without capping the rows', function (): void {
    $rows = (fn (): array => $this->rows())->call(app(SalesRepPurchaseOrderWidget::class));

    expect($rows)->toHaveCount(7)
        ->and(array_column($rows, 'po'))->toBe([7000.0, 6000.0, 5000.0, 4000.0, 3000.0, 2000.0, 1000.0])
        ->and(array_column($rows, 'name'))->toBe(['Rep 7', 'Rep 6', 'Rep 5', 'Rep 4', 'Rep 3', 'Rep 2', 'Rep 1']);
});

it('ranks every rep by invoice without capping the rows', function (): void {
    $rows = (fn (): array => $this->rows())->call(app(SalesRepInvoiceWidget::class));

    expect($rows)->toHaveCount(7)
        ->and(array_column($rows, 'invoice'))->toBe([7000.0, 6000.0, 5000.0, 4000.0, 3000.0, 2000.0, 1000.0])
        ->and(array_column($rows, 'name'))->toBe(['Rep 7', 'Rep 6', 'Rep 5', 'Rep 4', 'Rep 3', 'Rep 2', 'Rep 1']);
});

it('shows five rows per page by default on both tables', function (string $widget): void {
    $table = livewire($widget)->instance()->getTable();

    expect($table->getDefaultPaginationPageOption())->toBe(5)
        ->and($table->getPaginationPageOptions())->toBe([5, 10]);
})->with([
    'po' => SalesRepPurchaseOrderWidget::class,
    'invoice' => SalesRepInvoiceWidget::class,
]);
