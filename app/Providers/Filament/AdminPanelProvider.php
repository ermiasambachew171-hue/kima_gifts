<?php

namespace App\Providers\Filament;

use App\Filament\Widgets\ArtistPerformanceTable;
use App\Filament\Widgets\OrderProfitabilityTable;
use App\Filament\Widgets\RevenueByCategoryChart;
use App\Filament\Widgets\RevenueByCountryChart;
use App\Filament\Widgets\RevenueByPackageChart;
use App\Filament\Widgets\RevenueTrendChart;
use App\Filament\Widgets\StatsOverview;
use BezhanSalleh\FilamentShield\FilamentShieldPlugin;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\Widgets\AccountWidget;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->passwordReset()
            ->brandName('Kima Gifts · Operations')
            ->favicon(asset('favicon.svg'))
            ->colors([
                'primary' => Color::hex('#0d3b2e'),
                'warning' => Color::hex('#d4af37'),
                'success' => Color::hex('#287a55'),
            ])
            ->maxContentWidth(Width::Full)
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->pages([Dashboard::class])
            ->widgets([
                AccountWidget::class,
                StatsOverview::class,
                RevenueTrendChart::class,
                RevenueByCategoryChart::class,
                RevenueByPackageChart::class,
                RevenueByCountryChart::class,
                ArtistPerformanceTable::class,
                OrderProfitabilityTable::class,
            ])
            ->plugins([FilamentShieldPlugin::make()]);
    }
}
