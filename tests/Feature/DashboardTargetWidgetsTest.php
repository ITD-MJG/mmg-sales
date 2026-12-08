<?php

namespace Tests\Feature;

use App\Filament\Widgets\InvoiceVsTargetChart;
use App\Filament\Widgets\TargetVsAchievementChart;
use App\Models\Department;
use App\Models\Order;
use App\Models\PaymentStatus;
use App\Models\Target;
use App\Models\User;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 09:00:00'));

    $sales = Department::factory()->create(['name' => Department::SALES]);

    $this->rep = User::factory()->create(['name' => 'Rep', 'department_id' => $sales->id]);
    $this->importer = User::factory()->create(['name' => 'Importer', 'department_id' => $sales->id]);

    Target::create(['user_id' => $this->rep->id, 'year' => 2026, 'month' => 6, 'monthly_target' => 1000]);
});

afterEach(function () {
    $this->travelBack();
});






it('plots the rep own revenue against the target rows in rupiah', function () {
    Order::factory()->create([
        'sales_id' => $this->rep->id,
        'order_date' => '2026-06-10',
        'total_amount' => 1_500_000,
    ]);

    actingAs($this->rep);

    $data = (function (): array {
        return $this->getData();
    })->call(app(TargetVsAchievementChart::class));

    $revenue = $data['datasets'][0]['data'];
    $targets = $data['datasets'][1]['data'];

    expect($data['labels'])->toHaveCount(12)
        ->and($data['labels'][11])->toBe('Jun 2026')
        ->and($revenue[11])->toBe(1_500_000.0)
        ->and($targets[11])->toBe(1_000.0)
        ->and($data['datasets'][1]['type'])->toBe('line');
});

it('leaves another rep orders out of the target chart', function () {
    $otherRep = User::factory()->create();

    Order::factory()->create([
        'sales_id' => $otherRep->id,
        'order_date' => '2026-06-10',
        'total_amount' => 9_000_000,
    ]);

    actingAs($this->rep);

    $data = (function (): array {
        return $this->getData();
    })->call(app(TargetVsAchievementChart::class));

    expect(array_sum($data['datasets'][0]['data']))->toBe(0.0);
});

it('counts a partially paid order as invoiced', function () {
    $order = Order::factory()->create([
        'sales_id' => $this->rep->id,
        'order_date' => '2026-06-10',
        'total_amount' => 1_500_000,
    ]);

    PaymentStatus::create([
        'order_id' => $order->id,
        'status' => 'partial',
        'amount' => 500_000,
        'effective_date' => '2026-06-12',
    ]);

    actingAs($this->rep);

    $data = (function (): array {
        return $this->getData();
    })->call(app(InvoiceVsTargetChart::class));

    expect($data['labels'])->toHaveCount(12)
        ->and($data['datasets'][0]['label'])->toBe('Invoice (Rp)')
        // The order's net sales count in full once any payment lands.
        ->and($data['datasets'][0]['data'][11])->toBe(1_500_000.0);
});

it('leaves unpaid orders out of the invoice chart', function () {
    Order::factory()->create([
        'sales_id' => $this->rep->id,
        'order_date' => '2026-06-10',
        'total_amount' => 9_000_000,
    ]);

    actingAs($this->rep);

    $data = (function (): array {
        return $this->getData();
    })->call(app(InvoiceVsTargetChart::class));

    expect(array_sum($data['datasets'][0]['data']))->toBe(0.0);
});


it('shows both dataset tooltips when hovering a target comparison month', function (string $widget) {
    $widget = app($widget);
    $options = (new \ReflectionMethod($widget, 'getOptions'))->invoke($widget);

    expect($options['interaction'] ?? null)->toBe(['mode' => 'index', 'intersect' => false]);
})->with([
    \App\Filament\Widgets\Reports\TargetVsOrdersWidget::class,
    \App\Filament\Widgets\Reports\TargetVsOrderWidget::class,
    \App\Filament\Widgets\Reports\TargetVsLeadsWidget::class,
    \App\Filament\Widgets\Reports\TargetVsLeadWidget::class,
    \App\Filament\Widgets\EstimateRevenue::class,
    InvoiceVsTargetChart::class,
    TargetVsAchievementChart::class,
])->group('dashboard');
