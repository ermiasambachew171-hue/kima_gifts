<?php

namespace App\Filament\Widgets;

use App\Enums\PaymentStatus;
use App\Filament\Widgets\Concerns\CanViewFinancialReports;
use App\Models\Order;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class OrderProfitabilityTable extends TableWidget
{
    use CanViewFinancialReports;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table->query(Order::query()->where('payment_status', PaymentStatus::Paid->value))
            ->columns([
                TextColumn::make('order_number')->searchable()->sortable(),
                TextColumn::make('buyer_country')->sortable(),
                TextColumn::make('total_amount')->formatStateUsing(fn ($state, Order $record): string => $record->currency.' '.number_format((float) $state, 2))->sortable(),
                TextColumn::make('total_cost')->label('Actual cost')->state(fn (Order $record): float => $record->totalCost())
                    ->formatStateUsing(fn ($state, Order $record): string => $record->currency.' '.number_format((float) $state, 2)),
                TextColumn::make('net_profit')->state(fn (Order $record): float => $record->netProfit())
                    ->formatStateUsing(fn ($state, Order $record): string => $record->currency.' '.number_format((float) $state, 2))
                    ->color(fn ($state): string => (float) $state >= 0 ? 'success' : 'danger'),
                TextColumn::make('profit_margin')->state(fn (Order $record): float => $record->profitMargin())->suffix('%'),
            ])->filters([
                SelectFilter::make('currency')->options(['ETB' => 'ETB', 'USD' => 'USD'])->default('ETB'),
            ])->defaultSort('created_at', 'desc')->paginated([10, 25, 50]);
    }
}
