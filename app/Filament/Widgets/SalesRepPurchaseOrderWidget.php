<?php

namespace App\Filament\Widgets;

/** Reps ranked by PO value, measured against their target. */
class SalesRepPurchaseOrderWidget extends SalesRepRevenueTableWidget
{
    protected static ?int $sort = 7;

    protected static ?string $heading = 'Revenue by Sales Rep (PO)';

    protected function measureKey(): string
    {
        return 'po';
    }

    protected function measureLabel(): string
    {
        return 'PO';
    }
}
