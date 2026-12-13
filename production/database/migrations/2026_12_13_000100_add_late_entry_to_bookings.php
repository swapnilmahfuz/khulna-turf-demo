<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** "Paid later" (R71): a booking written after its slot had already ended, with the reason. Everything else about a booking is unchanged. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->boolean('late_entry')->default(false)->after('note');
            $table->string('late_reason', 200)->nullable()->after('late_entry');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn(['late_entry', 'late_reason']);
        });
    }
};
