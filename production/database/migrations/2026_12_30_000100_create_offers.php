<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** R80: Offers (a discount on the match dates of a period). The booking keeps the list price, the offer amount and the total, so the books show what the offer cost. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('turf_id')->constrained();
            $t->string('name', 80);
            $t->date('starts_on');
            $t->date('ends_on');
            $t->boolean('all_slots')->default(true);
            $t->unsignedInteger('amount')->default(0);          // taka off per slot when all_slots; 0 when each slot has its own amount
            $t->boolean('is_active')->default(true);
            $t->timestamp('removed_at')->nullable();             // an offer is never deleted: removing it only stops it
            $t->foreignId('created_by')->constrained('users');
            $t->timestamps();
            $t->index(['turf_id', 'starts_on', 'ends_on']);
        });
        Schema::create('offer_slots', function (Blueprint $t) {
            $t->id();
            $t->foreignId('offer_id')->constrained('offers');
            $t->unsignedTinyInteger('slot_no');
            $t->unsignedInteger('amount');
            $t->timestamps();
            $t->unique(['offer_id', 'slot_no']);
        });
        DB::statement('ALTER TABLE offers ADD CONSTRAINT offers_chk CHECK (ends_on >= starts_on AND amount <= 1000000)');
        DB::statement('ALTER TABLE offer_slots ADD CONSTRAINT offer_slots_chk CHECK (slot_no BETWEEN 1 AND 16 AND amount > 0 AND amount <= 1000000)');
        Schema::table('bookings', function (Blueprint $t) {
            $t->unsignedInteger('offer_amount')->default(0)->after('discount_amount');
            $t->string('offer_name', 80)->nullable()->after('offer_amount');
        });
        Schema::table('online_checkouts', function (Blueprint $t) {
            $t->unsignedInteger('offer_amount')->default(0)->after('total');
            $t->string('offer_name', 80)->nullable()->after('offer_amount');
        });
    }

    public function down(): void
    {
        Schema::table('online_checkouts', fn (Blueprint $t) => $t->dropColumn(['offer_amount', 'offer_name']));
        Schema::table('bookings', fn (Blueprint $t) => $t->dropColumn(['offer_amount', 'offer_name']));
        Schema::dropIfExists('offer_slots');
        Schema::dropIfExists('offers');
    }
};
