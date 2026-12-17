<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** R77: the gateway page of an open payment is kept, so a customer who pressed Back can continue the SAME payment (no second hold, no second payment). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('online_checkouts', function (Blueprint $t) {
            $t->text('redirect_url')->nullable()->after('gateway_session_key');
        });
    }

    public function down(): void
    {
        Schema::table('online_checkouts', function (Blueprint $t) {
            $t->dropColumn('redirect_url');
        });
    }
};
