<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('key', 60)->unique();
            $table->string('label', 150);
            $table->timestamps();
        });

        Schema::create('role_permissions', function (Blueprint $table) {
            $table->id();
            $table->enum('role', ['owner', 'staff', 'pos_operator']);
            $table->foreignId('permission_id')->constrained('permissions')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['role', 'permission_id']);
        });

        Schema::create('user_permissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('permission_id')->constrained('permissions')->restrictOnDelete();
            $table->boolean('allow');
            $table->timestamps();
            $table->unique(['user_id', 'permission_id']);
        });

        Schema::create('turfs', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('code', 20)->unique();
            $table->string('timezone', 40)->default('Asia/Dhaka');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('turf_id')->constrained('turfs')->restrictOnDelete();
            $table->string('name', 100);
            $table->char('mobile', 11);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['turf_id', 'mobile']);
        });

        Schema::create('slot_definitions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('turf_id')->constrained('turfs')->restrictOnDelete();
            $table->unsignedTinyInteger('slot_no');               // 1..16
            $table->time('start_time');
            $table->time('end_time');                             // slot 16 ends at 24:00:00 (same date)
            $table->boolean('crosses_midnight')->default(false);
            $table->timestamps();
            $table->unique(['turf_id', 'slot_no']);
        });

        Schema::create('slot_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('turf_id')->constrained('turfs')->restrictOnDelete();
            $table->enum('day_type', ['weekday', 'weekend']);
            $table->unsignedTinyInteger('slot_no');
            $table->unsignedInteger('price');                     // whole taka; rows are never edited, a change inserts a new row
            $table->dateTime('effective_from');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['turf_id', 'day_type', 'slot_no', 'effective_from'], 'slot_prices_lookup');
        });

        DB::statement('ALTER TABLE slot_definitions ADD CONSTRAINT slot_definitions_no_chk CHECK (slot_no BETWEEN 1 AND 16)');
        DB::statement('ALTER TABLE slot_prices ADD CONSTRAINT slot_prices_no_chk CHECK (slot_no BETWEEN 1 AND 16 AND price > 0)');
    }

    public function down(): void
    {
        foreach (['slot_prices', 'slot_definitions', 'customers', 'turfs', 'user_permissions', 'role_permissions', 'permissions'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
