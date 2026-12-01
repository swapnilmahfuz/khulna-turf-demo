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
        // docs/05 §5 SMS: at most 2 per booking, enforced by the UNIQUE event_key (booking.confirmed:{id} / booking.fully_paid:{id})
        Schema::create('sms_outbox', function (Blueprint $table) {
            $table->id();
            $table->string('event_key', 60)->unique();
            $table->foreignId('booking_id')->constrained('bookings')->restrictOnDelete();
            $table->string('to_mobile', 11);
            $table->string('body', 480);
            $table->enum('status', ['pending', 'sending', 'sent', 'retry', 'failed'])->default('pending');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->dateTime('next_attempt_at')->nullable();
            $table->dateTime('locked_until')->nullable();
            $table->string('provider', 40)->nullable();
            $table->string('provider_message_id', 100)->nullable();
            $table->text('last_error')->nullable();
            $table->dateTime('sent_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'next_attempt_at']);
        });

        // §6 Retail
        Schema::create('product_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('turf_id')->constrained('turfs')->restrictOnDelete();
            $table->string('name', 80);
            $table->timestamps();
            $table->unique(['turf_id', 'name']);
        });
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('turf_id')->constrained('turfs')->restrictOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('product_categories')->restrictOnDelete();
            $table->string('sku', 40);
            $table->string('name', 120);
            $table->unsignedInteger('price');
            $table->unsignedInteger('stock_qty')->default(0);     // UNSIGNED: stock can never go negative
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['turf_id', 'sku']);
        });
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->integer('change');
            $table->unsignedInteger('balance_after');
            $table->enum('reason', ['sale', 'adjustment', 'restock', 'void_sale']);
            $table->string('reference_type', 40)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('note', 255)->nullable();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });
        Schema::create('retail_sales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('turf_id')->constrained('turfs')->restrictOnDelete();
            $table->string('code', 20)->unique();                 // RS-000045
            $table->char('request_key', 36)->unique();
            $table->unsignedInteger('subtotal');
            $table->unsignedInteger('total');
            $table->enum('status', ['completed', 'voided'])->default('completed');
            $table->foreignId('sold_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('sold_at');
            $table->timestamps();
            $table->index('sold_at');
        });
        Schema::create('retail_sale_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('retail_sale_id')->constrained('retail_sales')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->string('name_snapshot', 120);
            $table->string('sku_snapshot', 40);
            $table->unsignedInteger('unit_price');
            $table->unsignedInteger('qty');
            $table->unsignedInteger('line_total');
            $table->timestamps();
        });
        Schema::create('retail_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('retail_sale_id')->constrained('retail_sales')->restrictOnDelete();
            $table->unsignedInteger('amount');
            $table->enum('method', self::METHODS);
            $table->string('reference', 100)->nullable();
            $table->dateTime('received_at');
            $table->timestamps();
            $table->index('received_at');
        });
        DB::statement('ALTER TABLE retail_sale_items ADD CONSTRAINT retail_sale_items_qty_chk CHECK (qty > 0)');
        DB::statement('ALTER TABLE retail_payments ADD CONSTRAINT retail_payments_amount_chk CHECK (amount > 0)');

        // §7 Expenses and cash (no cash sessions, R23)
        Schema::create('expense_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('turf_id')->constrained('turfs')->restrictOnDelete();
            $table->string('name', 80);
            $table->timestamps();
            $table->unique(['turf_id', 'name']);
        });
        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('turf_id')->constrained('turfs')->restrictOnDelete();
            $table->foreignId('category_id')->constrained('expense_categories')->restrictOnDelete();
            $table->string('description', 255);
            $table->unsignedInteger('amount');
            $table->enum('method', self::METHODS);
            $table->dateTime('spent_at');
            $table->string('reference', 100)->nullable();
            $table->foreignId('entered_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index('spent_at');
        });
        DB::statement('ALTER TABLE expenses ADD CONSTRAINT expenses_amount_chk CHECK (amount > 0)');

        Schema::create('cash_openings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('turf_id')->constrained('turfs')->restrictOnDelete();
            $table->date('cash_date');
            $table->unsignedInteger('amount');
            $table->foreignId('set_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('set_at');
            $table->timestamps();
            $table->unique(['turf_id', 'cash_date']);
        });
        Schema::create('cash_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('turf_id')->constrained('turfs')->restrictOnDelete();
            $table->date('cash_date');
            $table->enum('type', ['removed', 'added']);
            $table->unsignedInteger('amount');
            $table->string('reason', 255);
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['turf_id', 'cash_date']);
        });
        DB::statement('ALTER TABLE cash_movements ADD CONSTRAINT cash_movements_amount_chk CHECK (amount > 0)');

        Schema::create('cash_reconciliations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('turf_id')->constrained('turfs')->restrictOnDelete();
            $table->date('cash_date');                            // many rows per date; the newest is the current one
            $table->integer('expected_cash');                    // signed: a day with big cash refunds and little cash in can expect less than 0
            $table->unsignedInteger('counted_cash');
            $table->json('denominations');
            $table->unsignedInteger('others')->default(0);
            $table->integer('difference');
            $table->enum('verdict', ['match', 'tolerance', 'mismatch']);
            $table->enum('direction', ['none', 'short', 'over']);
            $table->json('breakdown');
            $table->string('note', 255)->nullable();
            $table->foreignId('performed_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('performed_at');
            $table->timestamps();
            $table->index(['turf_id', 'cash_date']);
        });
        Schema::create('daily_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('turf_id')->constrained('turfs')->restrictOnDelete();
            $table->date('report_date');                          // one row per date, overwritten each time it is generated (R23)
            $table->json('snapshot');
            $table->foreignId('generated_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('generated_at');
            $table->unsignedInteger('times_generated')->default(1);
            $table->timestamps();
            $table->unique(['turf_id', 'report_date']);
        });
    }

    public function down(): void
    {
        foreach (['daily_reports', 'cash_reconciliations', 'cash_movements', 'cash_openings', 'expenses', 'expense_categories',
            'retail_payments', 'retail_sale_items', 'retail_sales', 'stock_movements', 'products', 'product_categories', 'sms_outbox'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
