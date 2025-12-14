<?php

namespace Owner\UserDiscounts\Tests;

use Orchestra\Testbench\TestCase;
use Owner\UserDiscounts\Models\Discount;
use Owner\UserDiscounts\Models\UserDiscount;
use Owner\UserDiscounts\Models\DiscountAudit;
use Owner\UserDiscounts\UserDiscountsServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;

class ModelTest extends TestCase
{
    use RefreshDatabase;

    protected function getPackageProviders($app)
    {
        return [UserDiscountsServiceProvider::class];
    }

    protected function getEnvironmentSetUp($app)
    {
        $app['config']->set('database.default', 'testbench');
        $app['config']->set('database.connections.testbench', [
            'driver'   => 'sqlite',
            'database' => ':memory:',
            'prefix'   => '',
        ]);
    }

    /** @test */
    public function discount_model_can_be_created()
    {
        $discount = Discount::create([
            'code' => 'TEST10',
            'name' => 'Test Discount',
            'type' => 'percentage',
            'value' => 10.00,
            'active' => true,
        ]);

        $this->assertInstanceOf(Discount::class, $discount);
        $this->assertEquals('TEST10', $discount->code);
        $this->assertEquals('percentage', $discount->type);
    }
}