<?php

namespace App\Filament\Widgets;

use App\Enums\PaymentStatus;
use App\Filament\Widgets\Concerns\CanViewFinancialReports;
use App\Models\OrderItem;
use Filament\Widgets\ChartWidget;

class RevenueByCategoryChart extends ChartWidget
{
    use CanViewFinancialReports;

    protected ?string $heading = 'Revenue by product category';

    protected function getFilters(): ?array
    {
        return ['ETB' => 'ETB', 'USD' => 'USD'];
    }

    protected function getData(): array
    {
        $currency = $this->filter ?? 'ETB';
        $rows = OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('products', 'products.id', '=', 'order_items.product_id')
            ->join('categories', 'categories.id', '=', 'products.category_id')
            ->where('orders.payment_status', PaymentStatus::Paid->value)
            ->where('orders.currency', $currency)
            ->groupBy('categories.id', 'categories.name')
            ->orderByDesc('aggregate')
            ->selectRaw('categories.name, SUM(order_items.total_price) as aggregate')
            ->pluck('aggregate', 'name');

        return [
            'datasets' => [[
                'label' => "Gift revenue · {$currency}", 'data' => $rows->values()->map(fn ($value) => round((float) $value, 2)),
                'backgroundColor' => ['#0d3b2e', '#d4af37', '#718278', '#b78a20', '#315c4d', '#e2c454'],
            ]],
            'labels' => $rows->keys()->values(),
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }
}
