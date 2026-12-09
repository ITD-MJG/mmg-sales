<?php

namespace App\Filament\Widgets;

/** Reps ranked by invoiced value, measured against their target. */
class SalesRepInvoiceWidget extends SalesRepRevenueTableWidget
{
    protected static ?int $sort = 8;

    protected static ?string $heading = 'Revenue by Sales Rep (Invoice)';

    protected function measureKey(): string
    {
        return 'invoice';
    }

    protected function measureLabel(): string
    {
        return 'Invoice';
    }
}
