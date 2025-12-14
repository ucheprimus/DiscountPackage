<?php

require __DIR__ . '/vendor/autoload.php';

use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Events\Dispatcher;
use Owner\UserDiscounts\Models\Discount;

// Set up a simple config
$config = [
    'user-discounts' => [
        'tables' => [
            'discounts' => 'discounts',
            'user_discounts' => 'user_discounts',
            'discount_audits' => 'discount_audits',
        ],
        'user_model' => 'App\\Models\\User',
    ]
];

// Create a simple database connection
$capsule = new Capsule;

$capsule->addConnection([
    'driver' => 'sqlite',
    'database' => ':memory:',
    'prefix' => '',
]);

$capsule->setEventDispatcher(new Dispatcher(new Container));
$capsule->setAsGlobal();
$capsule->bootEloquent();

// Run migrations manually
echo "Creating tables...\n";

Capsule::schema()->dropAllTables();

// Create discounts table
Capsule::schema()->create('discounts', function ($table) {
    $table->id();
    $table->string('code')->unique();
    $table->string('name');
    $table->enum('type', ['percentage', 'fixed'])->default('percentage');
    $table->decimal('value', 10, 2);
    $table->integer('max_uses_total')->nullable();
    $table->integer('max_uses_per_user')->default(1);
    $table->integer('stacking_order')->default(0);
    $table->boolean('active')->default(true);
    $table->timestamp('starts_at')->nullable();
    $table->timestamp('expires_at')->nullable();
    $table->json('metadata')->nullable();
    $table->timestamps();
    $table->softDeletes();
});

// Create user_discounts table
Capsule::schema()->create('user_discounts', function ($table) {
    $table->id();
    $table->foreignId('user_id');
    $table->foreignId('discount_id');
    $table->integer('times_used')->default(0);
    $table->integer('max_uses')->nullable();
    $table->timestamp('assigned_at')->useCurrent();
    $table->timestamp('revoked_at')->nullable();
    $table->timestamps();
    
    $table->unique(['user_id', 'discount_id']);
});

// Create discount_audits table
Capsule::schema()->create('discount_audits', function ($table) {
    $table->id();
    $table->foreignId('user_id')->nullable();
    $table->foreignId('discount_id')->nullable();
    $table->enum('action', ['assigned', 'revoked', 'applied', 'expired']);
    $table->morphs('auditable');
    $table->decimal('discount_amount', 10, 2)->nullable();
    $table->decimal('order_total_before', 10, 2)->nullable();
    $table->decimal('order_total_after', 10, 2)->nullable();
    $table->json('metadata')->nullable();
    $table->timestamps();
});

echo "Tables created successfully!\n\n";

// Set config for models (simulate Laravel config)
Discount::resolveConnection()->setTable('discounts');

// Test 1: Create a discount
echo "Test 1: Creating discount...\n";
try {
    $discount = Discount::create([
        'code' => 'TEST10',
        'name' => 'Test Discount',
        'type' => 'percentage',
        'value' => 10.00,
        'max_uses_per_user' => 5,
        'active' => true,
    ]);

    echo "✓ Discount created: ID={$discount->id}, Code={$discount->code}\n";
} catch (Exception $e) {
    echo "✗ Error creating discount: " . $e->getMessage() . "\n";
}

// Test 2: Retrieve discount
echo "\nTest 2: Retrieving discount...\n";
try {
    $retrieved = Discount::where('code', 'TEST10')->first();
    if ($retrieved) {
        echo "✓ Discount retrieved: Type={$retrieved->type}, Value={$retrieved->value}\n";
    } else {
        echo "✗ Failed to retrieve discount\n";
    }
} catch (Exception $e) {
    echo "✗ Error retrieving discount: " . $e->getMessage() . "\n";
}

// Test 3: Check active status
echo "\nTest 3: Checking discount status...\n";
try {
    if ($retrieved) {
        echo "✓ Is active: " . ($retrieved->isActive() ? 'Yes' : 'No') . "\n";
        echo "✓ Is expired: " . ($retrieved->isExpired() ? 'Yes' : 'No') . "\n";
    }
} catch (Exception $e) {
    echo "✗ Error checking status: " . $e->getMessage() . "\n";
}

// Test 4: Create expired discount
echo "\nTest 4: Creating expired discount...\n";
try {
    $expiredDiscount = Discount::create([
        'code' => 'EXPIRED20',
        'name' => 'Expired Discount',
        'type' => 'percentage',
        'value' => 20.00,
        'active' => true,
        'expires_at' => date('Y-m-d H:i:s', strtotime('-1 day')),
    ]);

    echo "✓ Expired discount created\n";
    echo "✓ Is expired: " . ($expiredDiscount->isExpired() ? 'Yes' : 'No') . "\n";
    echo "✓ Is active: " . ($expiredDiscount->isActive() ? 'Yes' : 'No') . "\n";
} catch (Exception $e) {
    echo "✗ Error creating expired discount: " . $e->getMessage() . "\n";
}

// Test 5: Count discounts
echo "\nTest 5: Counting discounts...\n";
try {
    $count = Discount::count();
    echo "✓ Total discounts: {$count}\n";
} catch (Exception $e) {
    echo "✗ Error counting discounts: " . $e->getMessage() . "\n";
}

echo "\n✅ All tests completed!\n";