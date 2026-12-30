<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\ArtistPerformanceTable;
use App\Filament\Widgets\OrderProfitabilityTable;
use App\Filament\Widgets\RevenueByCategoryChart;
use App\Filament\Widgets\RevenueByCountryChart;
use App\Filament\Widgets\RevenueByPackageChart;
use App\Filament\Widgets\RevenueTrendChart;
use App\Filament\Widgets\StatsOverview;
use BackedEnum;
use Filament\Pages\Page;
use UnitEnum;

class Reports extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar-square';
    protected static string|UnitEnum|null $navigationGroup = 'Operations';
    protected static ?string $navigationLabel = 'Reports & BI';
    protected static ?string $title = 'Financial & Operational Reports';
    protected static ?int $navigationSort = 2;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('view_financial_reports') ?? false;
    }

    protected function getHeaderWidgets(): array
    {
        return [StatsOverview::class, RevenueTrendChart::class, RevenueByCategoryChart::class, RevenueByPackageChart::class, RevenueByCountryChart::class];
    }

    protected function getFooterWidgets(): array
    {
        return [ArtistPerformanceTable::class, OrderProfitabilityTable::class];
    }
}
