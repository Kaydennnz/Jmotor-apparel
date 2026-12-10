<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'shift_start')) {
            Schema::table('users', function (Blueprint $table) {
                $table->time('shift_start')->nullable()->default('08:00:00')->after('must_change_password');
                $table->time('shift_end')->nullable()->default('17:00:00')->after('shift_start');
            });
        }

        if (! Schema::hasTable('staff_attendances')) {
            Schema::create('staff_attendances', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
                $table->date('work_date');
                $table->timestamp('time_in');
                $table->timestamp('time_out')->nullable();
                $table->enum('status', ['on_time', 'late'])->default('on_time');
                $table->timestamp('created_at')->useCurrent();

                $table->unique(['user_id', 'work_date'], 'uq_staff_attendance_day');
                $table->index(['work_date', 'time_out'], 'idx_attendance_date_out');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_attendances');

        if (Schema::hasColumn('users', 'shift_start')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn(['shift_start', 'shift_end']);
            });
        }
    }
};
