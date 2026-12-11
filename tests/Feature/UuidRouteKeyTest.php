<?php

namespace Tests\Feature;

use App\Filament\Resources\Activities\ActivityResource;
use App\Filament\Resources\Leads\LeadResource;
use App\Models\Activity;
use App\Models\Lead;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\seed;

uses(RefreshDatabase::class);

beforeEach(function () {
    seed(RolesAndPermissionsSeeder::class);
    $this->user = User::factory()->create();
    $this->user->assignRole('Super Admin');
    actingAs($this->user);
});

it('binds activities by uuid', function () {
    $activity = Activity::factory()->create(['subject' => 'Uuid bound activity']);

    expect($activity->getRouteKeyName())->toBe('uuid')
        ->and($activity->getRouteKey())->toBe($activity->uuid)
        ->and(ActivityResource::getUrl('view', ['record' => $activity]))->toContain($activity->uuid);

    $this->get(ActivityResource::getUrl('view', ['record' => $activity]))
        ->assertSuccessful()
        ->assertSee('Uuid bound activity');
});

it('binds leads by uuid', function () {
    $lead = Lead::factory()->create();

    expect($lead->getRouteKeyName())->toBe('uuid')
        ->and($lead->getRouteKey())->toBe($lead->uuid)
        ->and(LeadResource::getUrl('view', ['record' => $lead]))->toContain($lead->uuid);

    $this->get(LeadResource::getUrl('view', ['record' => $lead]))->assertSuccessful();
});

it('keeps numeric ids working so links stored before the switch still resolve', function (string $resource, string $model) {
    $record = $model::factory()->create();

    $url = $resource::getUrl('view', ['record' => $record->getKey()]);

    expect($url)->toEndWith('/'.$record->getKey())
        ->not->toContain($record->uuid);

    $this->get($url)->assertSuccessful();
})->with([
    'activities' => [ActivityResource::class, Activity::class],
    'leads' => [LeadResource::class, Lead::class],
]);

it('still 404s on an unknown uuid', function (string $resource) {
    $this->get($resource::getUrl('view', ['record' => '00000000-0000-7000-8000-000000000000']))
        ->assertNotFound();
})->with([
    'activities' => [ActivityResource::class],
    'leads' => [LeadResource::class],
]);
