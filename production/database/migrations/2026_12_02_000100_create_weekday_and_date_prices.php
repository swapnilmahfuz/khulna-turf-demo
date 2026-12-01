<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** R37: prices per weekday x slot, exception prices for one date, and the HOT label of a slot. Price rows are append-only history. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('weekday_slot_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('turf_id')->constrained('turfs')->restrictOnDelete();
            $table->unsignedTinyInteger('weekday');               // ISO: 1 = Monday ... 7 = Sunday
            $table->unsignedTinyInteger('slot_no');
            $table->unsignedInteger('price');                     // whole taka
            $table->dateTime('effective_from');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['turf_id', 'weekday', 'slot_no', 'effective_from'], 'weekday_prices_lookup');
        });
        Schema::create('date_slot_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('turf_id')->constrained('turfs')->restrictOnDelete();
            $table->date('price_date');
            $table->unsignedTinyInteger('slot_no');
            $table->unsignedInteger('price')->nullable();         // NULL = this exception was removed (the newest row wins)
            $table->string('reason', 150)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['turf_id', 'price_date', 'slot_no', 'id'], 'date_prices_lookup');
        });
        Schema::table('slot_definitions', function (Blueprint $table) {
            $table->boolean('is_hot')->default(false)->after('crosses_midnight');
        });
        DB::statement('ALTER TABLE weekday_slot_prices ADD CONSTRAINT weekday_prices_chk CHECK (weekday BETWEEN 1 AND 7 AND slot_no BETWEEN 1 AND 16 AND price > 0)');
        DB::statement('ALTER TABLE date_slot_prices ADD CONSTRAINT date_prices_chk CHECK (slot_no BETWEEN 1 AND 16 AND (price IS NULL OR price > 0))');
    }

    public function down(): void
    {
        Schema::table('slot_definitions', fn (Blueprint $t) => $t->dropColumn('is_hot'));
        Schema::dropIfExists('date_slot_prices');
        Schema::dropIfExists('weekday_slot_prices');
    }
};
