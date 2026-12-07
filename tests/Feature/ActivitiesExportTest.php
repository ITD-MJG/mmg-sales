<?php

namespace Tests\Feature;

use App\Exports\ActivitiesExport;
use App\Exports\ActivitiesWorkbookExport;
use App\Filament\Resources\Activities\Pages\ListActivities;
use App\Models\Activity;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Maatwebsite\Excel\Facades\Excel;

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

it('can export activities to excel', function () {
    Excel::fake();

    Activity::factory()->count(5)->create();

    $this->travelTo('2026-12-04 16:55:30');

    livewire(ListActivities::class)
        ->callTableAction('exportExcel');

    Excel::assertDownloaded('activities-export-2026-12-04_165530.xlsx', function (ActivitiesWorkbookExport $export) {
        return true;
    });
});

it('shows the activity owner as the sales rep, not the lead creator', function () {
    $leadCreator = User::factory()->create(['name' => 'Lead Creator']);
    $activityOwner = User::factory()->create(['name' => 'Activity Owner']);
    $customer = Customer::factory()->create();
    $lead = Lead::factory()->create([
        'customer_id' => $customer->id,
        'created_by' => $leadCreator->id,
    ]);
    Activity::factory()->create([
        'lead_id' => $lead->id,
        'customer_id' => $customer->id,
        'user_id' => $activityOwner->id,
        'performed_at' => now(),
    ]);

    $html = livewire(ListActivities::class)->html();

    // The column is the activity's own owner (`user_id`), never the lead's creator.
    expect($html)->toContain('Sales Rep')
        ->toContain('Activity Owner')
        ->not->toContain('Activity Creator');
});

it('can export filtered activities to excel', function () {
    Excel::fake();

    $customer1 = Customer::factory()->create();
    $customer2 = Customer::factory()->create();

    Activity::factory()->count(3)->create(['customer_id' => $customer1->id]);
    Activity::factory()->count(2)->create(['customer_id' => $customer2->id]);

    $this->travelTo('2026-12-04 16:55:30');

    livewire(ListActivities::class)
        ->filterTable('customer', $customer1->id)
        ->callTableAction('exportExcel');

    Excel::assertDownloaded('activities-export-2026-12-04_165530.xlsx', function (ActivitiesWorkbookExport $export) {
        return true;
    });
});

it('includes the lead code in the export', function () {
    $activity = Activity::factory()->create();
    $export = new ActivitiesExport;

    $headings = $export->headings();
    $row = $export->map($activity->load('lead'));
    $index = array_search('Lead Code', $headings, true);

    expect($index)->not->toBeFalse()
        ->and($row[$index])->toBe($activity->lead->lead_code)
        ->and(array_search('Lead', $headings, true))->toBeFalse();
});

it('bulk exports only selected activities in workbook structure', function () {
    Excel::fake();
    $this->travelTo('2026-12-04 16:55:30');

    $customer = Customer::factory()->create();
    $lead = Lead::factory()->create(['customer_id' => $customer->id]);

    $first = Activity::factory()->create([
        'user_id' => $this->user->id,
        'lead_id' => $lead->id,
        'customer_id' => $customer->id,
        'activity_code' => 'ACT-0000002',
        'performed_at' => now(),
    ]);

    $second = Activity::factory()->create([
        'user_id' => $this->user->id,
        'lead_id' => $lead->id,
        'customer_id' => $customer->id,
        'activity_code' => 'ACT-0000001',
        'performed_at' => now(),
    ]);

    Activity::factory()->create([
        'user_id' => $this->user->id,
        'lead_id' => $lead->id,
        'customer_id' => $customer->id,
        'activity_code' => 'ACT-0000003',
        'performed_at' => now(),
    ]);

    livewire(ListActivities::class)
        ->assertTableBulkActionVisible('bulkExportExcel')
        ->assertTableBulkActionHasLabel('bulkExportExcel', 'Bulk Export to Excel')
        ->assertTableBulkActionHasIcon('bulkExportExcel', 'heroicon-o-arrow-down-tray')
        ->assertTableBulkActionHasColor('bulkExportExcel', 'success')
        ->callTableBulkAction('bulkExportExcel', [$first->getKey(), $second->getKey()]);

    Excel::assertDownloaded('activities-export-2026-12-04_165530.xlsx', function (ActivitiesWorkbookExport $export) use ($first, $second): bool {
        $sheets = collect($export->sheets());

        expect($sheets)->toHaveCount(3)
            ->and($sheets->map(fn ($sheet, int $index): string => $index === 0 ? 'Activities' : $sheet->title())->all())->toBe([
                'Activities',
                $first->activity_code,
                $second->activity_code,
            ]);

        return true;
    });
});
