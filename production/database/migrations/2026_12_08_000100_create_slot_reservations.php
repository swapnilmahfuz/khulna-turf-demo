<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** "Reserved" slots (R48): staff or the Owner keep a slot for a loyal customer without any payment. The lock is still slot_occupancies (kind 'reserved'). */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE slot_occupancies MODIFY kind ENUM('hold','booking','block','reserved') NOT NULL");
        Schema::create('slot_reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('turf_id')->constrained('turfs')->restrictOnDelete();
            $table->date('slot_date');
            $table->unsignedTinyInteger('slot_no');
            $table->string('customer_name', 100);
            $table->string('customer_mobile', 11);
            $table->string('note', 200)->nullable();
            $table->enum('status', ['active', 'released', 'converted', 'expired'])->default('active');
            $table->string('request_key', 36)->unique();
            $table->foreignId('reserved_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('reserved_at');
            $table->foreignId('released_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('released_at')->nullable();
            $table->foreignId('booking_id')->nullable()->constrained('bookings')->restrictOnDelete();
            $table->timestamps();
            $table->index(['turf_id', 'slot_date', 'slot_no', 'status']);
            $table->index(['status', 'slot_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('slot_reservations');
        DB::table('slot_occupancies')->where('kind', 'reserved')->delete();
        DB::statement("ALTER TABLE slot_occupancies MODIFY kind ENUM('hold','booking','block') NOT NULL");
    }
};
