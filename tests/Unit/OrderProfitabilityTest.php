<?php

namespace Tests\Unit;

use App\Models\Order;
use PHPUnit\Framework\TestCase;

class OrderProfitabilityTest extends TestCase
{
    public function test_net_profit_and_margin_use_all_actual_costs(): void
    {
        $order = new Order([
            'total_amount' => 1000,
            'cost_gift_procurement' => 400,
            'cost_artist_payout' => 150,
            'cost_logistics' => 100,
            'cost_packaging_other' => 100,
        ]);

        $this->assertSame(750.0, $order->totalCost());
        $this->assertSame(250.0, $order->netProfit());
        $this->assertSame(25.0, $order->profitMargin());
    }

    public function test_zero_value_order_has_zero_margin(): void
    {
        $order = new Order(['total_amount' => 0]);

        $this->assertSame(0.0, $order->profitMargin());
    }
}
