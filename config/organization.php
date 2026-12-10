<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Root unit
    |--------------------------------------------------------------------------
    |
    | Name given to the topmost unit produced by `org:backfill-units`. Only this
    | unit receives `see_all`; every other unit is scoped to its own subtree.
    |
    */

    'root_unit_name' => 'Sales Division',

    /*
    |--------------------------------------------------------------------------
    | Scope resolver
    |--------------------------------------------------------------------------
    |
    | Which service answers "which user ids can this user see": the legacy
    | role/territory/subordinate logic or the org-unit tree. Flip to `org` only
    | after `php artisan org:scope-diff` reports no differences.
    |
    */

    'resolver' => env('ORG_SCOPE_RESOLVER', 'legacy'),

];
