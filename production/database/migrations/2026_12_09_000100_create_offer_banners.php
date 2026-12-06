<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Offer / tournament banners the Owner uploads for the public slot page (R54). Up to 5 are kept; each can be hidden or end on a date. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offer_banners', function (Blueprint $table) {
            $table->id();
            $table->string('image_path', 200);
            $table->string('title', 60)->nullable();
            $table->string('link_url', 200)->nullable();
            $table->date('ends_on')->nullable();           // shown through this day (Dhaka); empty = until the Owner hides it
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['is_active', 'ends_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offer_banners');
    }
};
