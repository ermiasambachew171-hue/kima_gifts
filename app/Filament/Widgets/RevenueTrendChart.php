<?php

namespace App\Filament\Widgets;

use App\Enums\PaymentStatus;
use App\Filament\Widgets\Concerns\CanViewFinancialReports;
use App\Models\Order;
use Carbon\CarbonPeriod;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Facades\DB;

class RevenueTrendChart extends ChartWidget
{
    use CanViewFinancialReports;

    protected ?string $heading = 'Daily / monthly revenue trend';
    protected ?string $pollingInterval = '60s';
    protected int|string|array $columnSpan = 'full';

    protected function getFilters(): ?array
    {
        return [
            'daily_ETB' => 'Daily · ETB', 'daily_USD' => 'Daily · USD',
            'monthly_ETB' => 'Monthly · ETB', 'monthly_USD' => 'Monthly · USD',
        ];
    }

    protected function getData(): array
    {
        [$period, $currency] = explode('_', $this->filter ?? 'daily_ETB', 2);
        $daily = $period === 'daily';
        $start = $daily ? now()->subDays(29)->startOfDay() : now()->subMonths(11)->startOfMonth();
        $driver = DB::connection()->getDriverName();
        $expression = match ($driver) {
            'mysql' => $daily ? 'DATE(created_at)' : "DATE_FORMAT(created_at, '%Y-%m')",
            'sqlite' => $daily ? 'DATE(created_at)' : "strftime('%Y-%m', created_at)",
            'pgsql' => $daily ? "TO_CHAR(created_at, 'YYYY-MM-DD')" : "TO_CHAR(created_at, 'YYYY-MM')",
            default => $daily ? 'DATE(created_at)' : "DATE_FORMAT(created_at, '%Y-%m')",
        };

        $rows = Order::query()->selectRaw("{$expression} as period, SUM(total_amount) as aggregate")
            ->where('payment_status', PaymentStatus::Paid->value)
            ->where('currency', $currency)->where('created_at', '>=', $start)
            ->groupBy('period')->orderBy('period')->pluck('aggregate', 'period');

        $interval = $daily ? '1 day' : '1 month';
        $dates = CarbonPeriod::create($start, $interval, now());
        $labels = [];
        $data = [];

        foreach ($dates as $date) {
            $key = $date->format($daily ? 'Y-m-d' : 'Y-m');
            $labels[] = $date->format($daily ? 'M d' : 'M Y');
            $data[] = round((float) ($rows->get($key) ?? 0), 2);
        }

        return [
            'datasets' => [[
                'label' => "Paid revenue · {$currency}", 'data' => $data,
                'borderColor' => '#d4af37', 'backgroundColor' => 'rgba(212,175,55,.16)', 'fill' => true, 'tension' => 0.35,
            ]],
            'labels' => $labels,
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }
}
