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
        // Add missing columns to discounts table
        Schema::table(config('user-discounts.tables.discounts', 'discounts'), function (Blueprint $table) {
            if (!Schema::hasColumn(config('user-discounts.tables.discounts', 'discounts'), 'used_count_total')) {
                $table->integer('used_count_total')->default(0)->after('max_uses_total');
            }
            if (!Schema::hasColumn(config('user-discounts.tables.discounts', 'discounts'), 'min_purchase_amount')) {
                $table->decimal('min_purchase_amount', 10, 2)->nullable()->after('metadata');
            }
            if (!Schema::hasColumn(config('user-discounts.tables.discounts', 'discounts'), 'applicable_categories')) {
                $table->json('applicable_categories')->nullable()->after('min_purchase_amount');
            }
        });

        // Add missing columns to user_discounts table
        Schema::table(config('user-discounts.tables.user_discounts', 'user_discounts'), function (Blueprint $table) {
            if (!Schema::hasColumn(config('user-discounts.tables.user_discounts', 'user_discounts'), 'remaining_uses')) {
                $table->integer('remaining_uses')->nullable()->after('max_uses');
            }
            if (!Schema::hasColumn(config('user-discounts.tables.user_discounts', 'user_discounts'), 'revoke_reason')) {
                $table->string('revoke_reason')->nullable()->after('revoked_at');
            }
            if (!Schema::hasColumn(config('user-discounts.tables.user_discounts', 'user_discounts'), 'expires_at')) {
                $table->timestamp('expires_at')->nullable()->after('revoked_at');
            }
        });

        // Add missing columns to discount_audits table
        Schema::table(config('user-discounts.tables.discount_audits', 'discount_audits'), function (Blueprint $table) {
            if (!Schema::hasColumn(config('user-discounts.tables.discount_audits', 'discount_audits'), 'transaction_id')) {
                $table->string('transaction_id')->nullable()->after('auditable_type');
            }
            if (!Schema::hasColumn(config('user-discounts.tables.discount_audits', 'discount_audits'), 'notes')) {
                $table->text('notes')->nullable()->after('metadata');
            }
            if (!Schema::hasColumn(config('user-discounts.tables.discount_audits', 'discount_audits'), 'ip_address')) {
                $table->string('ip_address', 45)->nullable()->after('notes');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table(config('user-discounts.tables.discounts', 'discounts'), function (Blueprint $table) {
            $table->dropColumn(['used_count_total', 'min_purchase_amount', 'applicable_categories']);
        });

        Schema::table(config('user-discounts.tables.user_discounts', 'user_discounts'), function (Blueprint $table) {
            $table->dropColumn(['remaining_uses', 'revoke_reason', 'expires_at']);
        });

        Schema::table(config('user-discounts.tables.discount_audits', 'discount_audits'), function (Blueprint $table) {
            $table->dropColumn(['transaction_id', 'notes', 'ip_address']);
        });
    }
};