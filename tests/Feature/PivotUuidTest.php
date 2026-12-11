<?php

use App\Models\Lead;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

it('gives pivot rows a uuid without any model involvement', function () {
    $lead = Lead::factory()->create();
    $product = Product::factory()->create();

    $lead->products()->attach($product->id);

    $row = DB::table('lead_product')
        ->where('lead_id', $lead->id)
        ->where('product_id', $product->id)
        ->first();

    expect($row->uuid)->not->toBeNull()
        ->and($row->uuid)->toMatch('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/');
});

it('adds a required uuid to every tier B table', function (string $table) {
    $column = collect(Schema::getColumns($table))->firstWhere('name', 'uuid');

    expect($column)->not->toBeNull()
        ->and($column['nullable'])->toBeFalse();
})->with(App\Support\UuidTables::TIER_B);

it('keeps the uuid stable across a second attach', function () {
    $lead = Lead::factory()->create();
    $product = Product::factory()->create();

    $lead->products()->attach($product->id);
    $uuid = DB::table('lead_product')->where('lead_id', $lead->id)->value('uuid');

    $lead->products()->sync([$product->id => ['quantity' => 2]]);

    expect(DB::table('lead_product')->where('lead_id', $lead->id)->value('uuid'))->toBe($uuid);
});
