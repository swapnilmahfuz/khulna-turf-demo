<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** R37 / Phase 12: the public Store. A product shows on the website only when the Owner ticks it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('photo_path', 120)->nullable()->after('name');
            $table->boolean('show_on_site')->default(false)->after('is_active');
            $table->index(['show_on_site', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex(['show_on_site', 'is_active']);
            $table->dropColumn(['photo_path', 'show_on_site']);
        });
    }
};
