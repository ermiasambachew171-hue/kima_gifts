<?php

namespace App\Filament\Widgets;

use App\Enums\PaymentStatus;
use App\Filament\Widgets\Concerns\CanViewFinancialReports;
use App\Models\Order;
use Filament\Widgets\ChartWidget;

class RevenueByPackageChart extends ChartWidget
{
    use CanViewFinancialReports;

    protected ?string $heading = 'Revenue by surprise package';

    protected function getFilters(): ?array
    {
        return ['ETB' => 'ETB', 'USD' => 'USD'];
    }

    protected function getData(): array
    {
        $currency = $this->filter ?? 'ETB';
        $rows = Order::query()->join('surprise_packages', 'surprise_packages.id', '=', 'orders.surprise_package_id')
            ->where('orders.payment_status', PaymentStatus::Paid->value)
            ->where('orders.currency', $currency)
            ->groupBy('surprise_packages.id', 'surprise_packages.name')
            ->selectRaw('surprise_packages.name, SUM(orders.total_amount) as aggregate')
            ->pluck('aggregate', 'name');

        return [
            'datasets' => [[
                'label' => "Order revenue · {$currency}", 'data' => $rows->values()->map(fn ($value) => round((float) $value, 2)),
                'backgroundColor' => ['#718278', '#d4af37', '#0d3b2e'],
            ]],
            'labels' => $rows->keys()->values(),
        ];
    }

    protected function getType(): string
    {
        return 'doughnut';
    }
}
