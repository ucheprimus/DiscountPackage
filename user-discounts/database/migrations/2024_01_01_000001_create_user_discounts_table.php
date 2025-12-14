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
        $tableName = config('user-discounts.tables.user_discounts', 'user_discounts');
        
        Schema::create($tableName, function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->foreignId('discount_id')->constrained(
                config('user-discounts.tables.discounts', 'discounts')
            )->onDelete('cascade');
            $table->integer('times_used')->default(0);
            $table->integer('max_uses')->nullable()->comment('User-specific override');
            $table->timestamp('assigned_at')->useCurrent();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            
            $table->unique(['user_id', 'discount_id']);
            $table->index(['user_id', 'revoked_at']);
            $table->index('times_used');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $tableName = config('user-discounts.tables.user_discounts', 'user_discounts');
        Schema::dropIfExists($tableName);
    }
};