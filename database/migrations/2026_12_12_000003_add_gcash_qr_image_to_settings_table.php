<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('settings', 'gcash_qr_image')) {
            Schema::table('settings', function (Blueprint $table) {
                $table->string('gcash_qr_image', 500)->nullable()->after('gcash_number');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('settings', 'gcash_qr_image')) {
            Schema::table('settings', function (Blueprint $table) {
                $table->dropColumn('gcash_qr_image');
            });
        }
    }
};
