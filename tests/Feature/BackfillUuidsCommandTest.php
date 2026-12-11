<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// The real columns are NOT NULL once migration 100001 has run, so the fill path
// is exercised on a probe table with the same shape the prod columns have mid-rollout.
beforeEach(function () {
    Schema::dropIfExists('uuid_backfill_probe');
    Schema::create('uuid_backfill_probe', function ($table) {
        $table->id();
        $table->uuid('uuid')->nullable();
    });
});

afterEach(function () {
    Schema::dropIfExists('uuid_backfill_probe');
});

function seedProbe(int $count): void
{
    foreach (range(1, $count) as $i) {
        DB::table('uuid_backfill_probe')->insert(['uuid' => null]);
    }
}

it('fills every missing uuid', function () {
    seedProbe(3);

    $this->artisan('uuid:backfill', ['--table' => 'uuid_backfill_probe'])
        ->expectsOutputToContain('3 filled')
        ->assertSuccessful();

    $uuids = DB::table('uuid_backfill_probe')->pluck('uuid');

    expect($uuids->filter()->count())->toBe(3)
        ->and($uuids->unique())->toHaveCount(3)
        ->and($uuids->first())->toMatch('/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-/');
});

it('is a no-op on a second run', function () {
    seedProbe(2);
    $this->artisan('uuid:backfill', ['--table' => 'uuid_backfill_probe'])->assertSuccessful();
    $before = DB::table('uuid_backfill_probe')->pluck('uuid');

    $this->artisan('uuid:backfill', ['--table' => 'uuid_backfill_probe'])
        ->expectsOutputToContain('0 filled')
        ->assertSuccessful();

    expect(DB::table('uuid_backfill_probe')->pluck('uuid'))->toEqual($before);
});

it('writes nothing on a dry run', function () {
    seedProbe(2);

    $this->artisan('uuid:backfill', ['--table' => 'uuid_backfill_probe', '--dry-run' => true])
        ->expectsOutputToContain('2 would be filled')
        ->assertSuccessful();

    expect(DB::table('uuid_backfill_probe')->whereNull('uuid')->count())->toBe(2);
});
