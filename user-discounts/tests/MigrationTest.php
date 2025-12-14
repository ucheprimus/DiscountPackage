<?php

namespace Owner\UserDiscounts\Tests;

use Orchestra\Testbench\TestCase;
use Illuminate\Support\Facades\Schema;
use Owner\UserDiscounts\UserDiscountsServiceProvider;

class MigrationTest extends TestCase
{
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
    public function migrations_run_successfully()
    {
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');
        
        $this->assertTrue(Schema::hasTable('discounts'));
        $this->assertTrue(Schema::hasTable('user_discounts'));
        $this->assertTrue(Schema::hasTable('discount_audits'));
    }
}