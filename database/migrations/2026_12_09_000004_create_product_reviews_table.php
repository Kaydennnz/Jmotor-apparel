<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('product_reviews')) {
            Schema::create('product_reviews', function (Blueprint $table) {
                $table->id();
                $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
                $table->foreignId('variant_id')->constrained('product_variants')->cascadeOnDelete();
                $table->foreignId('order_item_id')->unique('uq_product_reviews_order_item')->constrained('order_items')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->unsignedTinyInteger('rating');
                $table->json('tags')->nullable();
                $table->text('comment')->nullable();
                $table->string('image_path', 500)->nullable();
                $table->timestamps();

                $table->index(['product_id', 'created_at'], 'idx_reviews_product_created');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('product_reviews');
    }
};
