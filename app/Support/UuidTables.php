<?php

namespace App\Support;

/**
 * Tables that carry a `uuid` column.
 *
 * TIER_A are reached by Eloquent on every write, so App\Traits\HasUuid fills
 * their uuid in PHP. TIER_B (pivots, no model on the write path) rely on a
 * database-level DEFAULT (UUID()) instead.
 */
class UuidTables
{
    public const TIER_A = [
        'activities',
        'activity_comments',
        'contact_phones',
        'contacts',
        'customer_groups',
        'customers',
        'delivery_statuses',
        'departments',
        'distributors',
        'leads',
        'opportunities',
        'order_items',
        'orders',
        'org_units',
        'payment_statuses',
        'positions',
        'principals',
        'products',
        'segments',
        'sub_segments',
        'targets',
        'territories',
        'users',
    ];

    public const TIER_B = [
        'activity_user',
        'lead_collaborators',
        'lead_product',
        'opportunity_collaborators',
        'opportunity_product',
        'principal_user',
        'sales_types',
    ];
}
