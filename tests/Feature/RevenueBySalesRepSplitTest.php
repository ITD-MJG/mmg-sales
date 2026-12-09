<?php

use App\Filament\Widgets\Reports\TopSalesRepresentativesWidget;
use App\Filament\Widgets\SalesRepInvoiceWidget;
use App\Filament\Widgets\SalesRepPurchaseOrderWidget;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Livewire\livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->actingAs(User::factory()->create(['is_active' => true]));
});

it('measures PO in the PO table and invoice in the invoice table', function (): void {
    livewire(SalesRepPurchaseOrderWidget::class)
        ->assertTableColumnExists('po')
        ->assertTableColumnDoesNotExist('invoice')
        ->assertTableColumnDoesNotExist('revenue');

    livewire(SalesRepInvoiceWidget::class)
        ->assertTableColumnExists('invoice')
        ->assertTableColumnDoesNotExist('po')
        ->assertTableColumnDoesNotExist('revenue');
})->group('dashboard');

it('keeps both figures in the reports sales rep table', function (): void {
    livewire(TopSalesRepresentativesWidget::class)
        ->assertTableColumnExists('po')
        ->assertTableColumnExists('invoice')
        ->assertTableColumnDoesNotExist('revenue');
})->group('dashboard');
