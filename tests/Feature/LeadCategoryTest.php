<?php

use App\Filament\Resources\Leads\Pages\CreateLead;
use App\Filament\Resources\Leads\Pages\ListLeads;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Principal;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\seed;
use function Pest\Livewire\livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    seed(RolesAndPermissionsSeeder::class);

    $this->user = User::factory()->create();
    $this->user->assignRole('Super Admin');
    actingAs($this->user);
});

it('offers instruments and reagents as lead categories', function () {
    expect(Lead::CATEGORY_LABELS)->toBe([
        'instruments' => 'Instruments',
        'reagents' => 'Reagents',
    ]);
});

it('only lets reagent leads hold routine orders', function () {
    expect(Lead::factory()->make(['category' => Lead::CATEGORY_REAGENTS])->allowsRoutineOrders())->toBeTrue()
        ->and(Lead::factory()->make(['category' => Lead::CATEGORY_INSTRUMENTS])->allowsRoutineOrders())->toBeFalse()
        ->and(Lead::factory()->make(['category' => null])->allowsRoutineOrders())->toBeFalse();
});

it('saves the selected category when creating a lead', function () {
    $customer = Customer::factory()->create(['status' => 'active']);
    $principal = Principal::factory()->create(['is_active' => true]);
    $product = Product::factory()->create([
        'principal_id' => $principal->id,
        'is_active' => true,
        'unit_price' => 5_000_000,
    ]);

    livewire(CreateLead::class)
        ->fillForm([
            'title' => 'Lab reagent restock',
            'category' => 'reagents',
            'customer_id' => $customer->id,
            'phone' => '081234567890',
            'source' => 'referral',
            'priority' => 'high',
            'status' => 'new',
            'estimated_revenue' => 5_000_000,
            'expected_closing_date' => now()->addMonth()->toDateString(),
            'leadProductItems' => [[
                'principal_id' => $principal->id,
                'product_id' => $product->id,
                'quantity' => 1,
                'unit_price' => 5_000_000,
            ]],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Lead::where('title', 'Lab reagent restock')->sole()->category)
        ->toBe(Lead::CATEGORY_REAGENTS);
});

it('shows category as a column and filter on the lead list', function () {
    $reagent = Lead::factory()->create(['category' => Lead::CATEGORY_REAGENTS, 'created_by' => $this->user->id]);
    $instrument = Lead::factory()->create(['category' => Lead::CATEGORY_INSTRUMENTS, 'created_by' => $this->user->id]);

    livewire(ListLeads::class)
        ->assertTableColumnExists('category')
        ->assertTableFilterExists('category')
        ->assertCanSeeTableRecords([$reagent, $instrument])
        ->filterTable('category', Lead::CATEGORY_REAGENTS)
        ->assertCanSeeTableRecords([$reagent])
        ->assertCanNotSeeTableRecords([$instrument]);
});
