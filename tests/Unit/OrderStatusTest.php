<?php

namespace Tests\Unit;

use App\Enums\OrderStatus;
use PHPUnit\Framework\TestCase;

class OrderStatusTest extends TestCase
{
    public function test_tracking_contains_seven_ordered_stages(): void
    {
        $stages = OrderStatus::trackingStages();

        $this->assertCount(7, $stages);
        $this->assertSame(OrderStatus::OrderReceived, $stages[0]);
        $this->assertSame(OrderStatus::Completed, $stages[6]);

        foreach ($stages as $index => $stage) {
            $this->assertSame($stages[$index + 1] ?? null, $stage->next());
        }
    }

    public function test_cancelled_order_has_no_next_stage(): void
    {
        $this->assertNull(OrderStatus::Cancelled->next());
        $this->assertNull(OrderStatus::Completed->next());
    }
}
