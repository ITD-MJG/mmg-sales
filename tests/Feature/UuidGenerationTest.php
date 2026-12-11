<?php

use App\Models\Activity;
use App\Support\UuidTables;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

it('assigns a time-ordered uuid when a model is created', function () {
    $activity = Activity::factory()->create();

    expect($activity->uuid)->toMatch(
        '/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/'
    );
});

it('keeps a uuid that was set explicitly', function () {
    $given = (string) Str::uuid7();

    $activity = Activity::factory()->make();
    $activity->uuid = $given;
    $activity->save();

    expect($activity->fresh()->uuid)->toBe($given);
});

it('covers every tier A table with a model', function (string $table) {
    $models = collect(glob(app_path('Models/*.php')))
        ->map(fn (string $path) => 'App\\Models\\'.basename($path, '.php'))
        ->filter(fn (string $class) => class_exists($class) && (new $class)->getTable() === $table);

    expect($models)->not->toBeEmpty();
    expect($models->map(fn (string $class) => class_uses_recursive($class))->flatten()->unique())
        ->toContain(App\Traits\HasUuid::class);
})->with(UuidTables::TIER_A);
