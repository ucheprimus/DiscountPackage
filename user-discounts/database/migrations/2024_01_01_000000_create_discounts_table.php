<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $tableName = config('user-discounts.tables.discounts', 'discounts');
        
        Schema::create($tableName, function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->enum('type', ['percentage', 'fixed'])->default('percentage');
            $table->decimal('value', 10, 2);
            $table->integer('max_uses_total')->nullable()->comment('Total maximum uses across all users');
            $table->integer('times_used_total')->default(0)->comment('Total times used across all users');
            $table->integer('max_uses_per_user')->default(1);
            $table->integer('stacking_order')->default(0)->comment('Lower numbers apply first');
            $table->boolean('active')->default(true);
                $table->integer('max_assignments_total')->nullable()->after('max_uses_total');

            $table->timestamp('starts_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->softDeletes();
            
            $table->index('active');
            $table->index('expires_at');
            $table->index(['active', 'expires_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $tableName = config('user-discounts.tables.discounts', 'discounts');
        Schema::dropIfExists($tableName);
    }
};