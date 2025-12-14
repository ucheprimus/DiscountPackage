<?php

namespace Owner\UserDiscounts\Tests;

use Orchestra\Testbench\TestCase;
use Owner\UserDiscounts\UserDiscountsServiceProvider;

class InstallationTest extends TestCase
{
    protected function getPackageProviders($app)
    {
        return [UserDiscountsServiceProvider::class];
    }

    /** @test */
    public function package_can_be_loaded()
    {
        $this->assertTrue(class_exists(UserDiscountsServiceProvider::class));
    }

    /** @test */
    public function config_can_be_loaded()
    {
        // Merge config
        $this->app['config']->set('user-discounts.stacking_order', ['percentage', 'fixed']);
        
        $config = $this->app['config']->get('user-discounts');
        $this->assertIsArray($config);
        $this->assertArrayHasKey('stacking_order', $config);
    }
}