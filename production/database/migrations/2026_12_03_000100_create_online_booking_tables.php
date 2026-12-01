<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** R37 / Phase 10: online booking from the public site, paid through a payment gateway. */
return new class extends Migration
{
    private const METHODS_OLD = "'cash','bkash','nagad','card','bank_other'";

    private const METHODS_NEW = "'cash','bkash','nagad','card','bank_other','online'";

    public function up(): void
    {
        // the system user "Online" owns online bookings (it can never log in)
        Schema::table('users', fn (Blueprint $t) => $t->boolean('is_system')->default(false)->after('is_active'));
        DB::table('users')->insert([
            'name' => 'Online booking', 'login' => 'online@system.invalid', 'password' => Hash::make(Str::random(48)), 'role' => 'staff',
            'is_active' => false, 'is_system' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);

        // an online customer has no staff account: the hold of a payment in progress has no user
        DB::statement('ALTER TABLE slot_holds MODIFY user_id BIGINT UNSIGNED NULL');

        Schema::table('bookings', fn (Blueprint $t) => $t->enum('source', ['staff', 'online'])->default('staff')->after('status'));
        DB::statement('ALTER TABLE booking_payments MODIFY method ENUM('.self::METHODS_NEW.') NOT NULL');
        DB::statement('ALTER TABLE refunds MODIFY method ENUM('.self::METHODS_NEW.') NOT NULL');

        Schema::create('online_checkouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('turf_id')->constrained('turfs')->restrictOnDelete();
            $table->char('token', 40)->unique();                  // in the gateway return addresses
            $table->char('ticket_token', 40)->unique();           // the customer's secret ticket link
            $table->char('request_key', 36)->unique();            // becomes the booking's request key (idempotency)
            $table->string('tran_id', 40)->unique();              // our transaction id at the gateway
            $table->enum('status', ['pending', 'paid', 'failed', 'cancelled', 'expired', 'refund_due'])->default('pending');
            $table->date('slot_date');
            $table->unsignedTinyInteger('slot_no');
            $table->string('customer_name', 100);
            $table->char('customer_mobile', 11);
            $table->string('client_ip', 45);
            $table->unsignedInteger('total');                     // the price when the customer pressed Pay
            $table->unsignedInteger('amount');                    // what is paid now (advance .. total)
            $table->unsignedBigInteger('slot_hold_id')->nullable();
            $table->foreignId('booking_id')->nullable()->constrained('bookings')->restrictOnDelete();
            $table->string('gateway', 20);
            $table->string('gateway_session_key', 120)->nullable();
            $table->string('gateway_val_id', 80)->nullable();
            $table->string('gateway_bank_tran_id', 80)->nullable();
            $table->string('gateway_card_type', 60)->nullable();
            $table->dateTime('paid_at')->nullable();
            $table->dateTime('expires_at');
            $table->text('last_error')->nullable();
            $table->timestamps();
            $table->index(['status', 'expires_at']);
            $table->index(['customer_mobile', 'created_at']);
            $table->index(['client_ip', 'created_at']);
        });
        DB::statement('ALTER TABLE online_checkouts ADD CONSTRAINT online_checkouts_chk CHECK (amount > 0 AND amount <= total AND slot_no BETWEEN 1 AND 16)');

        Schema::create('online_refund_dues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('checkout_id')->nullable()->constrained('online_checkouts')->restrictOnDelete();
            $table->foreignId('booking_id')->nullable()->constrained('bookings')->restrictOnDelete();
            $table->unsignedInteger('amount');
            $table->enum('reason', ['late_slot_lost', 'amount_mismatch', 'void']);
            $table->string('gateway_ref', 100)->nullable();       // the transaction to refund in the gateway panel
            $table->string('customer_mobile', 11)->nullable();
            $table->enum('status', ['pending', 'done'])->default('pending');
            $table->foreignId('done_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('done_at')->nullable();
            $table->string('done_reference', 100)->nullable();
            $table->timestamps();
            $table->index('status');
        });
        DB::statement('ALTER TABLE online_refund_dues ADD CONSTRAINT online_refund_dues_chk CHECK (amount > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('online_refund_dues');
        Schema::dropIfExists('online_checkouts');
        DB::statement('ALTER TABLE refunds MODIFY method ENUM('.self::METHODS_OLD.') NOT NULL');
        DB::statement('ALTER TABLE booking_payments MODIFY method ENUM('.self::METHODS_OLD.') NOT NULL');
        Schema::table('bookings', fn (Blueprint $t) => $t->dropColumn('source'));
        DB::statement('ALTER TABLE slot_holds MODIFY user_id BIGINT UNSIGNED NOT NULL');
        DB::table('users')->where('is_system', true)->delete();
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('is_system'));
    }
};
