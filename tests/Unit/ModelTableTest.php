<?php

namespace Tests\Unit;

use App\Models\CustomerFeedback;
use App\Models\TestimonialShowcase;
use PHPUnit\Framework\TestCase;

class ModelTableTest extends TestCase
{
    public function test_irregular_model_names_use_the_migrated_table_names(): void
    {
        $this->assertSame('customer_feedbacks', (new CustomerFeedback)->getTable());
        $this->assertSame('testimonials_showcases', (new TestimonialShowcase)->getTable());
    }
}
