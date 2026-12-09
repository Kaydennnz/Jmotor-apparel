<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE orders MODIFY COLUMN status ENUM('pending','confirmed','packed','shipped','out_for_delivery','delivered','cancelled') NOT NULL DEFAULT 'pending'");
            DB::statement("ALTER TABLE order_status_logs MODIFY COLUMN old_status ENUM('pending','confirmed','packed','shipped','out_for_delivery','delivered','cancelled') NULL");
            DB::statement("ALTER TABLE order_status_logs MODIFY COLUMN new_status ENUM('pending','confirmed','packed','shipped','out_for_delivery','delivered','cancelled') NOT NULL");

            DB::table('orders')->where('status', 'packed')->update(['status' => 'confirmed']);
            DB::table('order_status_logs')->where('old_status', 'packed')->update(['old_status' => 'confirmed']);
            DB::table('order_status_logs')->where('new_status', 'packed')->update(['new_status' => 'confirmed']);

            DB::statement("ALTER TABLE orders MODIFY COLUMN status ENUM('pending','confirmed','shipped','out_for_delivery','delivered','cancelled') NOT NULL DEFAULT 'pending'");
            DB::statement("ALTER TABLE order_status_logs MODIFY COLUMN old_status ENUM('pending','confirmed','shipped','out_for_delivery','delivered','cancelled') NULL");
            DB::statement("ALTER TABLE order_status_logs MODIFY COLUMN new_status ENUM('pending','confirmed','shipped','out_for_delivery','delivered','cancelled') NOT NULL");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE orders MODIFY COLUMN status ENUM('pending','confirmed','packed','shipped','out_for_delivery','delivered','cancelled') NOT NULL DEFAULT 'pending'");
            DB::statement("ALTER TABLE order_status_logs MODIFY COLUMN old_status ENUM('pending','confirmed','packed','shipped','out_for_delivery','delivered','cancelled') NULL");
            DB::statement("ALTER TABLE order_status_logs MODIFY COLUMN new_status ENUM('pending','confirmed','packed','shipped','out_for_delivery','delivered','cancelled') NOT NULL");

            DB::table('orders')->where('status', 'out_for_delivery')->update(['status' => 'shipped']);
            DB::table('order_status_logs')->where('old_status', 'out_for_delivery')->update(['old_status' => 'shipped']);
            DB::table('order_status_logs')->where('new_status', 'out_for_delivery')->update(['new_status' => 'shipped']);

            DB::statement("ALTER TABLE orders MODIFY COLUMN status ENUM('pending','confirmed','packed','shipped','delivered','cancelled') NOT NULL DEFAULT 'pending'");
            DB::statement("ALTER TABLE order_status_logs MODIFY COLUMN old_status ENUM('pending','confirmed','packed','shipped','delivered','cancelled') NULL");
            DB::statement("ALTER TABLE order_status_logs MODIFY COLUMN new_status ENUM('pending','confirmed','packed','shipped','delivered','cancelled') NOT NULL");
        }
    }
};
