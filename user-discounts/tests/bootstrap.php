<?php

use Orchestra\Testbench\Concerns\CreatesApplication;

require_once __DIR__ . '/../vendor/autoload.php';

// Create application for testing
$app = require_once __DIR__ . '/../vendor/orchestra/testbench-core/laravel/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();