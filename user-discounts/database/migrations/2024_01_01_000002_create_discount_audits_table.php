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
        $tableName = config('user-discounts.tables.discount_audits', 'discount_audits');
        
        Schema::create($tableName, function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->onDelete('set null');
            $table->foreignId('discount_id')->nullable()->constrained(
                config('user-discounts.tables.discounts', 'discounts')
            )->onDelete('set null');
            $table->enum('action', ['assigned', 'revoked', 'applied', 'expired']);
            $table->morphs('auditable'); // Can be Order, Cart, etc.
            $table->decimal('discount_amount', 10, 2)->nullable();
            $table->decimal('order_total_before', 10, 2)->nullable();
            $table->decimal('order_total_after', 10, 2)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
            
            $table->index(['user_id', 'action']);
            $table->index(['discount_id', 'created_at']);
            $table->index('created_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $tableName = config('user-discounts.tables.discount_audits', 'discount_audits');
        Schema::dropIfExists($tableName);
    }
};