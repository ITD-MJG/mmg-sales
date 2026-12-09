<?php

use App\Filament\Resources\Leads\Pages\ViewLead;
use App\Filament\Resources\Leads\RelationManagers\AuditLogRelationManager;
use App\Models\Lead;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\seed;
use function Pest\Livewire\livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    seed(RolesAndPermissionsSeeder::class);
    $this->actingAs(User::factory()->create()->assignRole('Super Admin'));
});

it('shows expected revenue and estimated finish changes in the lead audit trail', function (): void {
    $lead = Lead::factory()->create([
        'estimated_revenue' => 1000000,
        'expected_closing_date' => '2026-01-01',
    ]);
    $lead->update([
        'estimated_revenue' => 2000000,
        'expected_closing_date' => '2026-01-05',
    ]);
    $activity = $lead->activitiesAsSubject()->where('event', 'updated')->latest()->first();

    livewire(AuditLogRelationManager::class, [
        'ownerRecord' => $lead,
        'pageClass' => ViewLead::class,
    ])
        ->assertCanSeeTableRecords([$activity])
        ->assertTableColumnStateSet(
            'changes',
            "Expected Revenue: Rp 1.000.000 → Rp 2.000.000\nEstimated Finish: 2026-01-01 → 2026-01-05",
            $activity,
        );
});

it('leaves the changes cell empty for unrelated lead updates', function (): void {
    $lead = Lead::factory()->create(['title' => 'Old title']);
    $lead->update(['title' => 'New title']);
    $activity = $lead->activitiesAsSubject()->where('event', 'updated')->latest()->first();

    livewire(AuditLogRelationManager::class, [
        'ownerRecord' => $lead,
        'pageClass' => ViewLead::class,
    ])
        ->assertCanSeeTableRecords([$activity])
        ->assertTableColumnStateSet('changes', '—', $activity);
});
