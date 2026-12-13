<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('addresses', function (Blueprint $table) {
            $table->string('delivery_note', 255)->nullable();
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->string('delivery_note', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('delivery_note');
        });

        Schema::table('addresses', function (Blueprint $table) {
            $table->dropColumn('delivery_note');
        });
    }
};
