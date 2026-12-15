<?php

namespace Tests\Feature;

use App\Exports\ActivitiesExport;
use App\Filament\Resources\Activities\Pages\ListActivities;
use App\Jobs\ExportActivitiesWorkbookJob;
use App\Models\Activity;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;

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

it('queues only the filtered activities', function () {
    Queue::fake();

    $customer = Customer::factory()->create();
    $customer2 = Customer::factory()->create();
    Activity::factory()->count(2)->create(['customer_id' => $customer->id]);
    Activity::factory()->count(2)->create(['customer_id' => $customer2->id]);

    livewire(ListActivities::class)
        ->filterTable('customer', $customer->id)
        ->callTableAction('exportExcel');

    Queue::assertPushed(ExportActivitiesWorkbookJob::class, function (ExportActivitiesWorkbookJob $job) use ($customer) {
        return count($job->activityIds) === 2
            && Activity::whereKey($job->activityIds)->where('customer_id', $customer->id)->count() === 2;
    });
});

it('queues the export instead of generating the workbook in the request', function () {
    Queue::fake();

    $admin = User::factory()->create(['is_active' => true])->assignRole('Super Admin');
    actingAs($admin);
    Activity::factory()->count(5)->create();

    livewire(ListActivities::class)
        ->callTableAction('exportExcel')
        ->assertNotified('Export queued');

    Queue::assertPushed(ExportActivitiesWorkbookJob::class, function (ExportActivitiesWorkbookJob $job) use ($admin) {
        return count($job->activityIds) === 5
            && $job->userId === $admin->id
            && str_ends_with($job->fileName, '.xlsx');
    });
});

it('queues only the selected records from the bulk export action', function () {
    Queue::fake();

    $admin = User::factory()->create(['is_active' => true])->assignRole('Super Admin');
    actingAs($admin);
    $selected = Activity::factory()->count(2)->create()->modelKeys();
    Activity::factory()->create();

    livewire(ListActivities::class)
        ->callTableBulkAction('bulkExportExcel', $selected)
        ->assertNotified('Export queued');

    Queue::assertPushed(ExportActivitiesWorkbookJob::class, function (ExportActivitiesWorkbookJob $job) use ($selected) {
        sort($selected);
        $ids = $job->activityIds;
        sort($ids);

        return $ids === $selected;
    });
});

it('does not queue an export when no activities match', function () {
    Queue::fake();

    $admin = User::factory()->create(['is_active' => true])->assignRole('Super Admin');
    actingAs($admin);

    livewire(ListActivities::class)
        ->callTableAction('exportExcel')
        ->assertNotified('No activities to export');

    Queue::assertNothingPushed();
});

it('stores the workbook and publishes a signed download link for the requester', function () {
    Storage::fake('local');

    $user = User::factory()->create(['is_active' => true]);
    $activities = Activity::factory()->count(2)->create();

    (new ExportActivitiesWorkbookJob($activities->modelKeys(), $user->id, 'activities-export-test.xlsx'))->handle();

    Storage::disk('local')->assertExists('exports/activities/activities-export-test.xlsx');

    $url = Cache::get(ExportActivitiesWorkbookJob::readyKey($user->id, 'activities-export-test.xlsx'));
    expect($url)->toContain('activities-export-test.xlsx')
        ->and($user->notifications()->count())->toBe(0);

    $this->get($url)->assertOk();
});

it('hands each finished export to the requester page exactly once', function () {
    ExportActivitiesWorkbookJob::trackPending('done.xlsx');
    ExportActivitiesWorkbookJob::trackPending('slow.xlsx');
    Cache::put(ExportActivitiesWorkbookJob::readyKey($this->user->id, 'done.xlsx'), 'https://example.test/done.xlsx');

    expect(ExportActivitiesWorkbookJob::collectReadyDownloads($this->user->id))->toBe(['https://example.test/done.xlsx'])
        ->and(ExportActivitiesWorkbookJob::hasPendingDownloads())->toBeTrue()
        ->and(ExportActivitiesWorkbookJob::collectReadyDownloads($this->user->id))->toBe([]);

    Cache::put(ExportActivitiesWorkbookJob::readyKey($this->user->id, 'slow.xlsx'), 'https://example.test/slow.xlsx');

    expect(ExportActivitiesWorkbookJob::collectReadyDownloads($this->user->id))->toBe(['https://example.test/slow.xlsx'])
        ->and(ExportActivitiesWorkbookJob::hasPendingDownloads())->toBeFalse();
});

it('stops waiting for exports that failed or never reported back', function () {
    ExportActivitiesWorkbookJob::trackPending('broken.xlsx');
    (new ExportActivitiesWorkbookJob([999], $this->user->id, 'broken.xlsx'))->failed(new \RuntimeException('boom'));

    expect(ExportActivitiesWorkbookJob::collectReadyDownloads($this->user->id))->toBe([])
        ->and(ExportActivitiesWorkbookJob::hasPendingDownloads())->toBeFalse();

    ExportActivitiesWorkbookJob::trackPending('lost.xlsx');
    $this->travel(21)->minutes();

    expect(ExportActivitiesWorkbookJob::collectReadyDownloads($this->user->id))->toBe([])
        ->and(ExportActivitiesWorkbookJob::hasPendingDownloads())->toBeFalse();
});

it('starts the browser download when a polled export is ready', function () {
    ExportActivitiesWorkbookJob::trackPending('ready.xlsx');
    Cache::put(ExportActivitiesWorkbookJob::readyKey($this->user->id, 'ready.xlsx'), 'https://example.test/ready.xlsx');

    $component = livewire(ListActivities::class)->call('downloadReadyExports');

    expect($component->effects['xjs'][0]['expression'])->toContain('"https:\/\/example.test\/ready.xlsx"', '.click()');
});

it('notifies the requester when the export fails', function () {
    $user = User::factory()->create(['is_active' => true]);

    (new ExportActivitiesWorkbookJob([999], $user->id, 'broken.xlsx'))
        ->failed(new \RuntimeException('disk unavailable'));

    $notification = $user->notifications()->first();
    expect($notification->data['title'])->toBe('Activities export failed')
        ->and($notification->data['body'])->toContain('disk unavailable');
});

it('prunes export files older than seven days', function () {
    Storage::fake('local');

    $disk = Storage::disk('local');
    $path = 'exports/activities/old.xlsx';
    $disk->put($path, 'old');
    touch($disk->path($path), now()->subDays(8)->getTimestamp());

    $user = User::factory()->create(['is_active' => true]);
    (new ExportActivitiesWorkbookJob(Activity::factory()->count(1)->create()->modelKeys(), $user->id, 'new.xlsx'))->handle();

    $disk->assertMissing($path);
    $disk->assertExists('exports/activities/new.xlsx');
});

it('exports one Activities sheet with a row per activity in chronological order', function () {
    Storage::fake('local');

    $user = User::factory()->create(['is_active' => true]);
    $later = Activity::factory()->create(['performed_at' => '2026-06-02 11:10:00', 'subject' => 'Later visit']);
    $earlier = Activity::factory()->create(['performed_at' => '2026-05-19 15:00:00', 'subject' => 'Earlier visit']);
    Activity::factory()->create(['subject' => 'Not requested']);

    (new ExportActivitiesWorkbookJob([$later->id, $earlier->id], $user->id, 'single.xlsx'))->handle();

    $book = IOFactory::load(Storage::disk('local')->path('exports/activities/single.xlsx'));
    $sheet = $book->getSheetByName('Activities');

    expect($book->getSheetNames())->toBe(['Activities'])
        ->and($sheet->getHighestRow())->toBe(3)
        ->and($sheet->getCell('A1')->getValue())->toBe('No')
        ->and($sheet->getCell('A2')->getValue())->toBe(1)
        ->and($sheet->getCell('A3')->getValue())->toBe(2)
        ->and($sheet->getCell('B1')->getValue())->toBe('Date & Time')
        ->and($sheet->getCell('H1')->getValue())->toBe('Subject')
        ->and($sheet->getCell('H2')->getValue())->toBe('Earlier visit')
        ->and($sheet->getCell('H3')->getValue())->toBe('Later visit');
});

it('shows the New Activity button to a user allowed to create activities', function () {
    $this->user->removeRole('Super Admin');
    $this->user->givePermissionTo(['view_any_activity', 'create_activity']);

    livewire(ListActivities::class)
        ->assertActionVisible('create');
});
