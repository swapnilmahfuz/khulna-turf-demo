<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** R37 / Phase 11: Feed = Stories (24 hours) + News (15 days unless kept). Expired items and their picture files are deleted for good. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('news_posts', function (Blueprint $table) {
            $table->string('image_path', 120)->nullable()->after('image_url');   // an uploaded picture (relative to the upload folder)
            $table->boolean('keep')->default(false)->after('is_published');      // the Owner ticked "Keep": never deleted by the clock
            $table->dateTime('expires_at')->nullable()->after('published_at');   // NULL = never (old posts and kept posts)
            $table->index('expires_at');
        });
        Schema::create('feed_stories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('turf_id')->constrained('turfs')->restrictOnDelete();
            $table->string('image_path', 120);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('expires_at');
            $table->timestamps();
            $table->index('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feed_stories');
        Schema::table('news_posts', function (Blueprint $table) {
            $table->dropIndex(['expires_at']);
            $table->dropColumn(['image_path', 'keep', 'expires_at']);
        });
    }
};
