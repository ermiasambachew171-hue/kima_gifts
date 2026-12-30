<?php

namespace App\Filament\Widgets;

use App\Enums\PaymentStatus;
use App\Filament\Widgets\Concerns\CanViewFinancialReports;
use App\Models\Order;
use Filament\Widgets\ChartWidget;

class RevenueByPackageChart extends ChartWidget
{
    use CanViewFinancialReports;

    protected ?string $heading = 'Revenue by occasion and gift bundle';

    protected function getFilters(): ?array
    {
        return ['ETB' => 'ETB', 'USD' => 'USD'];
    }

    protected function getData(): array
    {
        $currency = $this->filter ?? 'ETB';
        $rows = Order::query()
            ->join('occasions', 'occasions.id', '=', 'orders.occasion_id')
            ->join('surprise_packages', 'surprise_packages.id', '=', 'orders.surprise_package_id')
            ->where('orders.payment_status', PaymentStatus::Paid->value)
            ->where('orders.currency', $currency)
            ->groupBy('occasions.id', 'occasions.name', 'surprise_packages.id', 'surprise_packages.name')
            ->selectRaw('occasions.name as occasion_name, surprise_packages.name as bundle_name, SUM(orders.total_amount) as aggregate')
            ->get()
            ->mapWithKeys(fn ($row): array => [
                $row->occasion_name.' · '.$row->bundle_name => round((float) $row->aggregate, 2),
            ]);

        return [
            'datasets' => [[
                'label' => "Order revenue · {$currency}", 'data' => $rows->values(),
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
