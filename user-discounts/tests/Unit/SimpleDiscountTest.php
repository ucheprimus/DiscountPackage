<?php

namespace Owner\UserDiscounts\Tests\Unit;

use Owner\UserDiscounts\Tests\TestCase;
use Owner\UserDiscounts\Models\Discount;

class SimpleDiscountTest extends TestCase
{
    /** @test */
    public function it_can_create_a_discount()
    {
        $discount = Discount::create([
            'code' => 'TEST10',
            'name' => 'Test Discount',
            'type' => 'percentage',
            'value' => 10.00,
            'max_uses_per_user' => 5,
            'active' => true,
        ]);

        $this->assertInstanceOf(Discount::class, $discount);
        $this->assertEquals('TEST10', $discount->code);
        $this->assertEquals('percentage', $discount->type);
        $this->assertEquals(10.00, $discount->value);
        $this->assertTrue($discount->active);
    }

    /** @test */
    public function it_can_retrieve_a_discount()
    {
        $discount = Discount::create([
            'code' => 'RETRIEVE',
            'name' => 'Retrieve Test',
            'type' => 'fixed',
            'value' => 50.00,
            'active' => true,
        ]);

        $retrieved = Discount::where('code', 'RETRIEVE')->first();
        
        $this->assertNotNull($retrieved);
        $this->assertEquals($discount->id, $retrieved->id);
        $this->assertEquals('fixed', $retrieved->type);
        $this->assertEquals(50.00, $retrieved->value);
    }

    /** @test */
    public function it_can_check_if_discount_is_expired()
    {
        $discount = Discount::create([
            'code' => 'EXPIRES',
            'name' => 'Expires Test',
            'type' => 'percentage',
            'value' => 10.00,
            'active' => true,
            'expires_at' => now()->subDay(), // Expired yesterday
        ]);

        $this->assertTrue($discount->isExpired());
        $this->assertFalse($discount->isActive());
    }

    /** @test */
    public function it_can_check_if_discount_is_active()
    {
        $discount = Discount::create([
            'code' => 'ACTIVE',
            'name' => 'Active Test',
            'type' => 'percentage',
            'value' => 10.00,
            'active' => true,
            'expires_at' => now()->addDay(), // Expires tomorrow
        ]);

        $this->assertFalse($discount->isExpired());
        $this->assertTrue($discount->isActive());
    }
}