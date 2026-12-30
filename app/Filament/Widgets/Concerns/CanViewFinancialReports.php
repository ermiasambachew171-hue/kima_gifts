<?php

namespace App\Filament\Widgets\Concerns;

trait CanViewFinancialReports
{
    public static function canView(): bool
    {
        return auth()->user()?->can('view_financial_reports') ?? false;
    }
}
