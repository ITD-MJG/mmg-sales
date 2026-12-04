<?php

use App\Filament\Resources\Territories\TerritoryResource;

it('registers territories in the sidebar', function () {
    expect(TerritoryResource::shouldRegisterNavigation())->toBeTrue();
});
