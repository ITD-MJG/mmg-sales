<?php

namespace Tests\Feature;

use App\Filament\Pages\AnalyticsDashboard;
use App\Filament\Pages\SalesDashboard;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\seed;

uses(RefreshDatabase::class);

beforeEach(function () {
    seed(RolesAndPermissionsSeeder::class);

    $this->admin = User::factory()->create();
    $this->admin->assignRole('Super Admin');
    actingAs($this->admin);
});

it('renders the period filter as one row without a section card', function (string $page) {
    $components = Livewire::test($page)->instance()->getFiltersForm()->getComponents();

    expect($components)->toHaveCount(1)
        ->and($components[0])->toBeInstanceOf(Grid::class)
        ->and($components[0])->not->toBeInstanceOf(Section::class)
        ->and($components[0]->getColumns())->toBe(['default' => 1, 'sm' => 2])
        ->and(collect($components[0]->getChildComponents())
            ->map(fn ($component): ?string => $component->getName())
            ->all())->toBe(['month', 'year']);

    expect(collect($components[0]->getChildComponents())->every(fn ($component): bool => $component instanceof Select))->toBeTrue();
    expect($components[0]->hasInlineLabel())->toBeTrue()
        ->and(collect($components[0]->getChildComponents())->every(fn ($component): bool => $component->hasInlineLabel()))->toBeTrue();
    expect($components[0]->getChildComponents()[0]->getHelperTextId())->toBeNull();
})->with([
    'sales' => [SalesDashboard::class],
    'analytics' => [AnalyticsDashboard::class],
]);
