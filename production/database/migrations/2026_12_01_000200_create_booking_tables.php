<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const METHODS = ['cash', 'bkash', 'nagad', 'card', 'bank_other'];

    public function up(): void
    {
        // docs/05 §4 first (slot_occupancies points at it)
        Schema::create('maintenance_blocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('turf_id')->constrained('turfs')->restrictOnDelete();
            $table->date('slot_date');
            $table->string('reason', 255);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('released_at')->nullable();
            $table->timestamps();
            $table->index(['turf_id', 'slot_date']);
        });

        Schema::create('maintenance_slots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('maintenance_block_id')->constrained('maintenance_blocks')->restrictOnDelete();
            $table->unsignedTinyInteger('slot_no');
            $table->enum('state', ['blocked', 'conflict', 'released']);
            $table->unsignedBigInteger('conflict_booking_id')->nullable();
            $table->foreignId('released_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('released_at')->nullable();
            $table->timestamps();
            $table->unique(['maintenance_block_id', 'slot_no']);
        });

        Schema::create('slot_holds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('turf_id')->constrained('turfs')->restrictOnDelete();
            $table->date('slot_date');
            $table->unsignedTinyInteger('slot_no');
            $table->foreignId('user_id')->unique()->constrained('users')->restrictOnDelete();   // one hold per user
            $table->dateTime('expires_at');
            $table->char('token', 36);
            $table->timestamps();
        });

        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('turf_id')->constrained('turfs')->restrictOnDelete();
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->string('code', 20)->unique();                 // KT-2612086 = 8 Dec 2026, slot 6 (R62); older bookings KT-000123
            $table->char('verify_token', 32)->unique();
            $table->char('request_key', 36)->unique();            // idempotency
            $table->date('slot_date');
            $table->unsignedTinyInteger('slot_no');
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('customer_name_snapshot', 100);
            $table->char('customer_mobile_snapshot', 11);
            $table->enum('day_type', ['weekday', 'weekend']);
            $table->unsignedInteger('base_price');
            $table->enum('discount_type', ['none', 'fixed', 'percent'])->default('none');
            $table->unsignedInteger('discount_value')->default(0);
            $table->unsignedInteger('discount_amount')->default(0);
            $table->unsignedInteger('total');
            $table->unsignedInteger('paid_total')->default(0);
            $table->unsignedInteger('refunded_total')->default(0);
            $table->enum('status', ['confirmed', 'voided'])->default('confirmed');
            $table->dateTime('entry_authorized_at')->nullable();
            $table->foreignId('entry_authorized_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('receipt_print_count')->default(0);
            $table->timestamps();
            $table->index(['turf_id', 'slot_date', 'slot_no']);   // not unique: voided bookings stay
        });
        DB::statement('ALTER TABLE bookings ADD CONSTRAINT bookings_total_chk CHECK (total > 0)');
        DB::statement('ALTER TABLE bookings ADD CONSTRAINT bookings_paid_chk CHECK (CAST(paid_total AS SIGNED) - CAST(refunded_total AS SIGNED) BETWEEN 0 AND CAST(total AS SIGNED))');
        DB::statement('ALTER TABLE bookings ADD CONSTRAINT bookings_slot_chk CHECK (slot_no BETWEEN 1 AND 16)');

        Schema::table('maintenance_slots', function (Blueprint $table) {
            $table->foreign('conflict_booking_id')->references('id')->on('bookings')->restrictOnDelete();
        });

        // the lock: a row exists only while a slot is held, booked or blocked (docs/04 §4.1)
        Schema::create('slot_occupancies', function (Blueprint $table) {
            $table->foreignId('turf_id')->constrained('turfs')->restrictOnDelete();
            $table->date('slot_date');
            $table->unsignedTinyInteger('slot_no');
            $table->enum('kind', ['hold', 'booking', 'block']);
            $table->foreignId('slot_hold_id')->nullable()->constrained('slot_holds')->restrictOnDelete();
            $table->foreignId('booking_id')->nullable()->constrained('bookings')->restrictOnDelete();
            $table->foreignId('maintenance_slot_id')->nullable()->constrained('maintenance_slots')->restrictOnDelete();
            $table->dateTime('expires_at')->nullable();           // holds only
            $table->timestamps();
            $table->primary(['turf_id', 'slot_date', 'slot_no']);
        });
        DB::statement('ALTER TABLE slot_occupancies ADD CONSTRAINT slot_occupancies_no_chk CHECK (slot_no BETWEEN 1 AND 16)');

        Schema::create('booking_status_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained('bookings')->restrictOnDelete();
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->string('reason', 255)->nullable();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('booking_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained('bookings')->restrictOnDelete();
            $table->unsignedInteger('amount');
            $table->enum('method', self::METHODS);
            $table->string('reference', 100)->nullable();
            $table->enum('kind', ['advance', 'additional']);
            $table->foreignId('received_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('received_at');
            $table->char('request_key', 36)->unique();
            $table->timestamps();
            $table->index('received_at');
            $table->index(['method', 'received_at']);
        });
        DB::statement('ALTER TABLE booking_payments ADD CONSTRAINT booking_payments_amount_chk CHECK (amount > 0)');

        Schema::create('booking_voids', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->unique()->constrained('bookings')->restrictOnDelete();
            $table->string('reason', 255);
            $table->foreignId('initiated_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('pin_verified_at');
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->enum('source_type', ['booking']);             // retail refunds are not in release 1 (O13)
            $table->unsignedBigInteger('source_id');
            $table->unsignedInteger('amount');
            $table->enum('method', self::METHODS);
            $table->string('reference', 100)->nullable();         // required for non-cash (checked in the service)
            $table->string('reason', 255);
            $table->foreignId('processed_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('refunded_at');
            $table->char('request_key', 36)->unique();
            $table->timestamps();
            $table->unique(['source_type', 'source_id']);         // at most one refund per booking (R18)
        });
        DB::statement('ALTER TABLE refunds ADD CONSTRAINT refunds_amount_chk CHECK (amount > 0)');
    }

    public function down(): void
    {
        foreach (['refunds', 'booking_voids', 'booking_payments', 'booking_status_history', 'slot_occupancies'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('maintenance_slots', fn (Blueprint $t) => $t->dropForeign(['conflict_booking_id']));
        foreach (['bookings', 'slot_holds', 'maintenance_slots', 'maintenance_blocks'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
