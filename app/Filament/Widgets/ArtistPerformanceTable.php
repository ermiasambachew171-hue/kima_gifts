<?php

namespace App\Filament\Widgets;

use App\Enums\PaymentStatus;
use App\Filament\Widgets\Concerns\CanViewFinancialReports;
use App\Models\Artist;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

class ArtistPerformanceTable extends TableWidget
{
    use CanViewFinancialReports;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        $currency = $this->tableFilters['currency']['value'] ?? 'ETB';
        $paid = fn (Builder $query): Builder => $query
            ->where('payment_status', PaymentStatus::Paid->value)->where('currency', $currency);

        return $table->query(
            Artist::query()
                ->withCount(['orders as bookings_count' => $paid])
                ->withSum(['orders as participation_cost' => $paid], 'cost_artist_payout')
                ->withSum(['orders as revenue_generated' => $paid], 'total_amount')
                ->withAvg(['showcases as average_rating' => fn (Builder $query): Builder => $query->where('is_approved', true)], 'rating')
        )->columns([
            TextColumn::make('name')->searchable()->sortable(),
            TextColumn::make('role_type')->badge(),
            TextColumn::make('bookings_count')->numeric()->sortable(),
            TextColumn::make('participation_cost')->formatStateUsing(fn ($state): string => $currency.' '.number_format((float) $state, 2)),
            TextColumn::make('revenue_generated')->formatStateUsing(fn ($state): string => $currency.' '.number_format((float) $state, 2)),
            TextColumn::make('average_rating')->formatStateUsing(fn ($state): string => $state ? number_format((float) $state, 2).' ★' : '—'),
        ])->filters([
            SelectFilter::make('currency')->options(['ETB' => 'ETB', 'USD' => 'USD'])->default('ETB')
                ->query(fn (Builder $query): Builder => $query),
        ])->paginated(false);
    }
}
