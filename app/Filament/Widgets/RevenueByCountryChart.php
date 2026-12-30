<?php

namespace App\Filament\Widgets;

use App\Enums\PaymentStatus;
use App\Filament\Widgets\Concerns\CanViewFinancialReports;
use App\Models\Order;
use Filament\Widgets\ChartWidget;

class RevenueByCountryChart extends ChartWidget
{
    use CanViewFinancialReports;

    protected ?string $heading = 'Revenue by buyer country';
    protected ?array $options = ['indexAxis' => 'y'];

    protected function getFilters(): ?array
    {
        return ['ETB' => 'ETB', 'USD' => 'USD'];
    }

    protected function getData(): array
    {
        $currency = $this->filter ?? 'ETB';
        $rows = Order::query()->where('payment_status', PaymentStatus::Paid->value)
            ->where('currency', $currency)->groupBy('buyer_country')
            ->orderByDesc('aggregate')->selectRaw('buyer_country, SUM(total_amount) as aggregate')
            ->pluck('aggregate', 'buyer_country');

        return [
            'datasets' => [[
                'label' => "Paid revenue · {$currency}", 'data' => $rows->values()->map(fn ($value) => round((float) $value, 2)),
                'backgroundColor' => '#0d3b2e',
            ]],
            'labels' => $rows->keys()->values(),
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }
}
