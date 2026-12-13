<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('product_reviews')) {
            return;
        }

        foreach (['product_id', 'variant_id', 'user_id'] as $column) {
            if (! Schema::hasColumn('product_reviews', $column)) {
                continue;
            }

            foreach (Schema::getForeignKeys('product_reviews') as $foreignKey) {
                if (! in_array($column, $foreignKey['columns'], true)) {
                    continue;
                }

                $foreignKeyName = $foreignKey['name'] ?? $foreignKey['columns'];
                Schema::table('product_reviews', function (Blueprint $table) use ($foreignKeyName): void {
                    $table->dropForeign($foreignKeyName);
                });
            }

            if ($column === 'product_id' && Schema::hasIndex('product_reviews', 'idx_reviews_product_created')) {
                Schema::table('product_reviews', function (Blueprint $table): void {
                    $table->dropIndex('idx_reviews_product_created');
                });
            }

            Schema::table('product_reviews', function (Blueprint $table) use ($column): void {
                $table->dropColumn($column);
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('product_reviews')) {
            return;
        }

        foreach ([
            'product_id' => 'products',
            'variant_id' => 'product_variants',
            'user_id' => 'users',
        ] as $column => $referencedTable) {
            if (! Schema::hasColumn('product_reviews', $column)) {
                Schema::table('product_reviews', function (Blueprint $table) use ($column, $referencedTable): void {
                    $table->foreignId($column)->nullable()->constrained($referencedTable)->cascadeOnDelete();
                });
            } elseif (! Schema::hasForeignKey('product_reviews', [$column])) {
                Schema::table('product_reviews', function (Blueprint $table) use ($column, $referencedTable): void {
                    $table->foreign($column)->references('id')->on($referencedTable)->cascadeOnDelete();
                });
            }
        }

        if (
            Schema::hasColumn('product_reviews', 'product_id')
            && Schema::hasColumn('product_reviews', 'created_at')
            && ! Schema::hasIndex('product_reviews', 'idx_reviews_product_created')
        ) {
            Schema::table('product_reviews', function (Blueprint $table): void {
                $table->index(['product_id', 'created_at'], 'idx_reviews_product_created');
            });
        }
    }
};
