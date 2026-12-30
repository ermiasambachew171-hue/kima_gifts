<?php

namespace App\Filament\Widgets;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Filament\Widgets\Concerns\CanViewFinancialReports;
use App\Models\Order;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class StatsOverview extends BaseWidget
{
    use CanViewFinancialReports;

    protected ?string $pollingInterval = '60s';

    protected function getStats(): array
    {
        $paid = Order::query()->where('payment_status', PaymentStatus::Paid->value);
        $revenueEtb = (clone $paid)->where('currency', 'ETB')->sum('total_amount');
        $revenueUsd = (clone $paid)->where('currency', 'USD')->sum('total_amount');
        $averageEtb = (clone $paid)->where('currency', 'ETB')->avg('total_amount');
        $averageUsd = (clone $paid)->where('currency', 'USD')->avg('total_amount');
        $completed = Order::query()->where('status', OrderStatus::Completed->value)->count();
        $activeVip = (clone $paid)->whereHas('servicePackage', fn ($query) => $query->whereIn('tier_level', ['vip', 'vvip']))
            ->whereNotIn('status', [OrderStatus::Completed->value, OrderStatus::Cancelled->value])->count();
        $pendingArtists = Order::query()->where('artist_booking_status', 'pending')
            ->where('status', '!=', OrderStatus::Cancelled->value)->count();

        return [
            Stat::make('Revenue · ETB', 'ETB '.number_format((float) $revenueEtb, 2))->color('success'),
            Stat::make('Revenue · USD', 'USD '.number_format((float) $revenueUsd, 2))->color('success'),
            Stat::make('Completed orders', number_format($completed))
                ->description('AOV · ETB '.number_format((float) $averageEtb, 2).' / USD '.number_format((float) $averageUsd, 2)),
            Stat::make('Active VIP / VVIP events', number_format($activeVip))->color('warning'),
            Stat::make('Pending artist confirmations', number_format($pendingArtists))->color($pendingArtists ? 'danger' : 'success'),
        ];
    }
}
