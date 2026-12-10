<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('phone', 20)->nullable()->unique('uq_users_phone');
            $table->string('username', 50)->nullable()->unique('uq_users_username');
            $table->string('email', 255)->nullable()->unique('uq_users_email');
            $table->string('google_id', 255)->nullable()->unique('uq_users_google_id');
            $table->string('password_hash', 255)->nullable();
            $table->string('display_name', 100);
            $table->enum('role', ['customer', 'staff', 'admin'])->default('customer');
            $table->boolean('phone_verified')->default(false);
            $table->boolean('is_active')->default(true);
            $table->boolean('must_change_password')->default(false);
            $table->time('shift_start')->nullable()->default('08:00:00');
            $table->time('shift_end')->nullable()->default('17:00:00');
            $table->rememberToken();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('users');
    }
};
