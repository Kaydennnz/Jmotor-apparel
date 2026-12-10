<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'username')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('username', 50)->nullable()->unique('uq_users_username')->after('phone');
            });

            DB::table('users')
                ->where('phone', '09000000001')
                ->whereNull('username')
                ->update(['username' => 'admin']);

            DB::table('users')
                ->where('phone', '09000000002')
                ->whereNull('username')
                ->update(['username' => 'staff']);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'username')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropUnique('uq_users_username');
                $table->dropColumn('username');
            });
        }
    }
};
