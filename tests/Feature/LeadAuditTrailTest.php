<?php

use App\Filament\Resources\Leads\Pages\ViewLead;
use App\Filament\Resources\Leads\RelationManagers\AuditLogRelationManager;
use App\Models\Lead;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Number;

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
            sprintf(
                "Expected Revenue: %s → %s\nEstimated Finish: %s → %s",
                Number::currency(1000000, 'IDR'),
                Number::currency(2000000, 'IDR'),
                strtoupper(Carbon::parse('2026-01-01')->translatedFormat('d M Y')),
                strtoupper(Carbon::parse('2026-01-05')->translatedFormat('d M Y')),
            ),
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

it('shows the new value only when a lead is created with tracked fields', function (): void {
    $lead = Lead::factory()->create([
        'estimated_revenue' => 1500000,
        'expected_closing_date' => '2026-02-10',
    ]);
    $activity = $lead->activitiesAsSubject()->where('event', 'created')->latest()->first();

    livewire(AuditLogRelationManager::class, [
        'ownerRecord' => $lead,
        'pageClass' => ViewLead::class,
    ])
        ->assertCanSeeTableRecords([$activity])
        ->assertTableColumnStateSet(
            'changes',
            sprintf(
                "Expected Revenue: — → %s\nEstimated Finish: — → %s",
                Number::currency(1500000, 'IDR'),
                strtoupper(Carbon::parse('2026-02-10')->translatedFormat('d M Y')),
            ),
            $activity,
        );
});
