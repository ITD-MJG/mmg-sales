<?php

use App\Support\UuidTables;
use Illuminate\Support\Facades\Schema;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

dataset('tier a tables', UuidTables::TIER_A);

it('has a uuid column', function (string $table) {
    expect(Schema::hasColumn($table, 'uuid'))->toBeTrue();
})->with('tier a tables');

it('places uuid directly after the primary key', function (string $table) {
    $order = collect(Schema::getColumns($table))->pluck('name')->flip();

    expect($order['uuid'])->toBe($order['id'] + 1);
})->with('tier a tables');

it('requires a value once the backfill has run', function (string $table) {
    $column = collect(Schema::getColumns($table))->firstWhere('name', 'uuid');

    expect($column['nullable'])->toBeFalse();
})->with('tier a tables');

it('enforces uniqueness of uuid', function (string $table) {
    $index = collect(Schema::getIndexes($table))
        ->first(fn (array $index) => $index['unique'] && in_array('uuid', $index['columns'], true));

    expect($index)->not->toBeNull();
})->with('tier a tables');
