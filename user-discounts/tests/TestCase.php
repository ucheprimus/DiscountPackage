<?php

namespace Owner\UserDiscounts\Tests;

use Orchestra\Testbench\TestCase as Orchestra;
use Owner\UserDiscounts\UserDiscountsServiceProvider;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;

// Create a test User model
class TestUser extends \Illuminate\Foundation\Auth\User
{
    protected $fillable = ['name', 'email', 'password'];
    protected $table = 'users';
}

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app)
    {
        return [
            UserDiscountsServiceProvider::class,
        ];
    }
    
    protected function getPackageAliases($app)
    {
        return [
            'Discount' => \Owner\UserDiscounts\Facades\Discount::class,
        ];
    }
    
    protected function defineEnvironment($app)
    {
        // Setup default database to use sqlite :memory:
        $app['config']->set('database.default', 'testbench');
        $app['config']->set('database.connections.testbench', [
            'driver'   => 'sqlite',
            'database' => ':memory:',
            'prefix'   => '',
        ]);
        
        // Set up auth config to use our TestUser model
        $app['config']->set('auth.providers.users.model', TestUser::class);
        
        // Load package config if it exists
        if (file_exists(__DIR__.'/../config/userdiscounts.php')) {
            $app['config']->set('userdiscounts', require __DIR__.'/../config/userdiscounts.php');
        }
    }


    protected function defineDatabaseMigrations()
{
    // Create a simple users table for testing
    if (!Schema::hasTable('users')) {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->timestamps();
        });
    }
    
    // Load package migrations
    $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');
    
    // Manually check and add missing column if needed
    $discountsTable = config('userdiscounts.tables.discounts', 'discounts');
    if (Schema::hasTable($discountsTable) && !Schema::hasColumn($discountsTable, 'times_used_total')) {
        Schema::table($discountsTable, function (Blueprint $table) {
            $table->integer('times_used_total')->default(0)->after('max_uses_total');
        });
    }
}
    
    protected function tearDown(): void
    {
        parent::tearDown();
    }
    
    // Helper to create a test user
    protected function createUser($attributes = [])
    {
        $defaults = [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => bcrypt('password'),
        ];
        
        $attributes = array_merge($defaults, $attributes);
        
        // Use the User class from config
        $userClass = config('auth.providers.users.model');
        
        return $userClass::create($attributes);
    }
}