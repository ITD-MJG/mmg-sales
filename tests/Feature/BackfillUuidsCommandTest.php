<?php

use App\Models\Territory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('fills every missing uuid', function () {
    $territories = Territory::factory()->count(2)->create();
    DB::table('territories')->update(['uuid' => null]);

    $this->artisan('uuid:backfill', ['--table' => 'territories'])
        ->expectsOutputToContain('2 filled')
        ->assertSuccessful();

    $uuids = DB::table('territories')->whereIn('id', $territories->pluck('id'))->pluck('uuid');

    expect($uuids)->toHaveCount(2)
        ->and($uuids->filter()->count())->toBe(2)
        ->and($uuids->unique())->toHaveCount(2)
        ->and($uuids->first())->toMatch('/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-/');
});

it('is a no-op on a second run', function () {
    Territory::factory()->create();
    DB::table('territories')->update(['uuid' => null]);

    $this->artisan('uuid:backfill', ['--table' => 'territories'])->assertSuccessful();
    $before = DB::table('territories')->pluck('uuid');

    $this->artisan('uuid:backfill', ['--table' => 'territories'])
        ->expectsOutputToContain('0 filled')
        ->assertSuccessful();

    expect(DB::table('territories')->pluck('uuid'))->toEqual($before);
});

it('writes nothing on a dry run', function () {
    Territory::factory()->create();
    DB::table('territories')->update(['uuid' => null]);

    $this->artisan('uuid:backfill', ['--table' => 'territories', '--dry-run' => true])
        ->expectsOutputToContain('1 would be filled')
        ->assertSuccessful();

    expect(DB::table('territories')->whereNull('uuid')->count())->toBe(1);
});
