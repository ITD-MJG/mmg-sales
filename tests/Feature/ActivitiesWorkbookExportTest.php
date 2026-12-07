<?php

namespace Tests\Feature;

use App\Exports\ActivitiesWorkbookExport;
use App\Models\Activity;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Opportunity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;

uses(RefreshDatabase::class);

it('builds an index sheet with descending activity codes and one detail sheet per activity', function () {
    $customer = Customer::factory()->create(['name' => 'Acme Clinic']);
    $lead = Lead::factory()->create([
        'customer_id' => $customer->id,
        'lead_code' => 'LEAD-202612-0001',
    ]);

    Activity::factory()->create([
        'lead_id' => $lead->id,
        'customer_id' => $customer->id,
        'activity_code' => 'ACT-000001',
        'performed_at' => '2026-01-02 10:00:00',
        'subject' => 'First visit',
    ]);
    Activity::factory()->create([
        'lead_id' => $lead->id,
        'customer_id' => $customer->id,
        'activity_code' => 'ACT-000002',
        'performed_at' => '2026-01-03 11:00:00',
        'subject' => 'Second visit',
    ]);

    Storage::fake('local');
    Excel::store(new ActivitiesWorkbookExport(Activity::query()), 'activities.xlsx', 'local');

    $book = IOFactory::load(Storage::disk('local')->path('activities.xlsx'));

    expect($book->getSheetNames())->toBe(['Activities', 'ACT-000002', 'ACT-000001']);

    $index = $book->getSheetByName('Activities');

    expect($index->getCell('A1')->getValue())->toBe('Activity Code')
        ->and($index->getCell('B1')->getValue())->toBe('Date & Time')
        ->and($index->getCell('C1')->getValue())->toBe('Lead Code')
        ->and($index->getCell('D1')->getValue())->toBe('Customer Name')
        ->and($index->getCell('A2')->getValue())->toBe('ACT-000002')
        ->and($index->getCell('B2')->getValue())->toBe('03 Jan 2026 11:00')
        ->and($index->getCell('C2')->getValue())->toBe('LEAD-202612-0001')
        ->and($index->getCell('D2')->getValue())->toBe('Acme Clinic')
        ->and($index->getCell('A3')->getValue())->toBe('ACT-000001')
        ->and($index->getCell('A2')->getHyperlink()->getUrl())->toBe("sheet://'ACT-000002'!A1")
        ->and($index->getCell('A3')->getHyperlink()->getUrl())->toBe("sheet://'ACT-000001'!A1");

    $detail = $book->getSheetByName('ACT-000002');

    expect($detail->getCell('A1')->getValue())->toBe('Field')
        ->and($detail->getCell('B1')->getValue())->toBe('Value');

    $rows = [];
    foreach ($detail->getRowIterator(2) as $row) {
        $rowNumber = $row->getRowIndex();
        $rows[] = [
            $detail->getCell("A{$rowNumber}")->getValue(),
            $detail->getCell("B{$rowNumber}")->getValue(),
        ];
    }

    expect($rows)->toContain(['Activity Code', 'ACT-000002'])
        ->and($rows)->toContain(['Lead Code', 'LEAD-202612-0001'])
        ->and($rows)->toContain(['Customer', 'Acme Clinic'])
        ->and($rows)->toContain(['Subject', 'Second visit']);
});

it('exports only the activities in the supplied query', function () {
    $included = Activity::factory()->create(['activity_code' => 'ACT-000010']);
    Activity::factory()->create(['activity_code' => 'ACT-000020']);

    $sheets = (new ActivitiesWorkbookExport(Activity::whereKey($included->getKey())))->sheets();

    expect($sheets)->toHaveCount(2)
        ->and($sheets[1]->title())->toBe('ACT-000010');
});

it('produces an index-only workbook when no activities match', function () {
    Storage::fake('local');
    Excel::store(new ActivitiesWorkbookExport(Activity::query()->whereRaw('1 = 0')), 'empty.xlsx', 'local');

    $book = IOFactory::load(Storage::disk('local')->path('empty.xlsx'));

    expect($book->getSheetNames())->toBe(['Activities'])
        ->and($book->getSheetByName('Activities')->getCell('A2')->getValue())->toBeNull();
});

it('keeps sheet names valid and unique when activity codes contain invalid characters', function () {
    $customer = Customer::factory()->create();
    $lead = Lead::factory()->create(['customer_id' => $customer->id]);

    foreach (['A/B:C', 'A?B*C'] as $code) {
        Activity::factory()->create([
            'lead_id' => $lead->id,
            'customer_id' => $customer->id,
            'activity_code' => $code,
        ]);
    }

    Storage::fake('local');
    Excel::store(new ActivitiesWorkbookExport(Activity::query()), 'unsafe.xlsx', 'local');

    $book = IOFactory::load(Storage::disk('local')->path('unsafe.xlsx'));

    expect($book->getSheetNames())->toBe(['Activities', 'A-B-C', 'A-B-C-2'])
        ->and($book->getSheetByName('Activities')->getCell('A3')->getHyperlink()->getUrl())
        ->toBe("sheet://'A-B-C-2'!A1");
});

it('renders placeholders for activities without a lead or customer', function () {
    $opportunity = Opportunity::factory()->create();

    Activity::factory()->create([
        'opportunity_id' => $opportunity->id,
        'lead_id' => null,
        'customer_id' => null,
        'activity_code' => 'ACT-000030',
    ]);

    Storage::fake('local');
    Excel::store(new ActivitiesWorkbookExport(Activity::query()), 'missing-relations.xlsx', 'local');

    $book = IOFactory::load(Storage::disk('local')->path('missing-relations.xlsx'));
    $index = $book->getSheetByName('Activities');

    expect($index->getCell('C2')->getValue())->toBe('-')
        ->and($index->getCell('D2')->getValue())->toBe('-');
});
