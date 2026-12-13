<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_reviews', function (Blueprint $table) {
            if (Schema::hasIndex('product_reviews', 'idx_reviews_product_created')) {
                $table->dropIndex('idx_reviews_product_created');
            }
            if (Schema::hasColumn('product_reviews', 'product_id')) {
                $table->dropForeign(['product_id']);
                $table->dropColumn('product_id');
            }
            if (Schema::hasColumn('product_reviews', 'variant_id')) {
                $table->dropForeign(['variant_id']);
                $table->dropColumn('variant_id');
            }
            if (Schema::hasColumn('product_reviews', 'user_id')) {
                $table->dropForeign(['user_id']);
                $table->dropColumn('user_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('product_reviews', function (Blueprint $table) {
            if (! Schema::hasColumn('product_reviews', 'product_id')) {
                $table->foreignId('product_id')->nullable()->constrained('products')->cascadeOnDelete();
            }
            if (! Schema::hasColumn('product_reviews', 'variant_id')) {
                $table->foreignId('variant_id')->nullable()->constrained('product_variants')->cascadeOnDelete();
            }
            if (! Schema::hasColumn('product_reviews', 'user_id')) {
                $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            }
        });
    }
};
