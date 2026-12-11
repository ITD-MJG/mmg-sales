<?php

use App\Models\Territory;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;

use function Pest\Laravel\seed;

uses(RefreshDatabase::class);

beforeEach(function () {
    seed(RolesAndPermissionsSeeder::class);

    $this->makeUser = function (string $role): User {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    };
});

it('lets Sales Admin manage territories', function () {
    $salesAdmin = ($this->makeUser)('Sales Admin');
    $territory = Territory::create(['name' => 'Barat']);

    expect(Gate::forUser($salesAdmin)->allows('viewAny', Territory::class))->toBeTrue()
        ->and(Gate::forUser($salesAdmin)->allows('create', Territory::class))->toBeTrue()
        ->and(Gate::forUser($salesAdmin)->allows('update', $territory))->toBeTrue()
        ->and(Gate::forUser($salesAdmin)->allows('delete', $territory))->toBeTrue();
});

it('keeps territories read-only for roles that only reference them', function () {
    $staff = ($this->makeUser)('Sales Staff');
    $territory = Territory::create(['name' => 'Timur']);

    expect(Gate::forUser($staff)->allows('viewAny', Territory::class))->toBeTrue()
        ->and(Gate::forUser($staff)->allows('view', $territory))->toBeTrue()
        ->and(Gate::forUser($staff)->allows('create', Territory::class))->toBeFalse()
        ->and(Gate::forUser($staff)->allows('update', $territory))->toBeFalse()
        ->and(Gate::forUser($staff)->allows('delete', $territory))->toBeFalse();
});
