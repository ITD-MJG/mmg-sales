<?php

use App\Filament\Pages\Dashboard;

test('the site root sends visitors to the panel dashboard', function () {
    $this->get('/')->assertRedirect(Dashboard::getUrl());
});
