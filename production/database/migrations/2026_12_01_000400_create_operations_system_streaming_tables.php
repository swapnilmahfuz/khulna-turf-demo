<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // §8 Operations
        Schema::create('streaming_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('turf_id')->unique()->constrained('turfs')->restrictOnDelete();
            $table->boolean('camera_live')->default(false);
            $table->boolean('public_live_enabled')->default(false);
            $table->unsignedSmallInteger('watch_grace_minutes')->default(10);
            $table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
        Schema::create('news_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('turf_id')->constrained('turfs')->restrictOnDelete();
            $table->string('title', 100);
            $table->string('body', 2000);
            $table->string('image_url', 300)->nullable();         // https only (validated in the service)
            $table->boolean('is_published')->default(true);       // never hard-deleted: hide instead (R24)
            $table->dateTime('published_at');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['turf_id', 'is_published', 'published_at']);
        });
        Schema::create('scoreboard_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('turf_id')->constrained('turfs')->restrictOnDelete();
            $table->string('team_a', 60);
            $table->string('team_b', 60);
            $table->unsignedSmallInteger('score_a')->default(0);
            $table->unsignedSmallInteger('score_b')->default(0);
            $table->enum('timer_status', ['stopped', 'running', 'paused'])->default('stopped');
            $table->dateTime('timer_started_at')->nullable();
            $table->unsignedInteger('elapsed_seconds')->default(0);
            $table->char('display_token', 32)->unique();
            $table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->boolean('is_current')->default(true);
            $table->timestamps();
        });

        // §9 System
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('action', 80);
            $table->string('subject_type', 80)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['subject_type', 'subject_id']);
            $table->index(['user_id', 'created_at']);
            $table->index(['action', 'created_at']);
        });
        Schema::create('system_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('turf_id')->nullable()->constrained('turfs')->restrictOnDelete();
            $table->string('key', 80);
            $table->json('value');
            $table->timestamps();
            $table->unique(['turf_id', 'key']);
        });

        // Append-only audit log: the database itself refuses UPDATE and DELETE on audit_logs.
        // (Needs the TRIGGER privilege. If a host does not give it, the model guard still blocks changes and we log a warning.)
        try {
            DB::unprepared("CREATE TRIGGER audit_logs_no_update BEFORE UPDATE ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_logs is append-only'");
            DB::unprepared("CREATE TRIGGER audit_logs_no_delete BEFORE DELETE ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_logs is append-only'");
        } catch (Throwable $e) {
            Log::warning('Could not create the audit_logs append-only triggers: '.$e->getMessage());
        }

        // docs/12 §7 streaming
        Schema::create('stream_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('turf_id')->constrained('turfs')->restrictOnDelete();
            $table->string('name', 80);
            $table->char('token_hash', 64);                       // sha-256 of the device token; the token itself is never stored
            $table->dateTime('last_seen_at')->nullable();
            $table->json('status')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique('token_hash');
        });
        Schema::create('stream_device_commands', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_id')->constrained('stream_devices')->restrictOnDelete();
            $table->enum('command', ['start_feed', 'stop_feed']);
            $table->enum('status', ['pending', 'acked', 'done', 'failed'])->default('pending');
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('acked_at')->nullable();
            $table->timestamps();
            $table->index(['device_id', 'status']);
        });
        Schema::create('youtube_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('turf_id')->unique()->constrained('turfs')->restrictOnDelete();
            $table->string('channel_id', 80);
            $table->string('channel_title', 150);
            $table->text('refresh_token');                        // stored encrypted (Crypt) by the service
            $table->string('stream_id', 120)->nullable();
            $table->foreignId('connected_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
        Schema::create('stream_broadcasts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('turf_id')->constrained('turfs')->restrictOnDelete();
            $table->enum('type', ['booking', 'public']);
            $table->foreignId('booking_id')->nullable()->constrained('bookings')->restrictOnDelete();
            $table->date('slot_date');
            $table->unsignedTinyInteger('slot_no')->nullable();
            $table->string('youtube_broadcast_id', 80)->nullable();
            $table->enum('privacy', ['unlisted', 'private']);
            $table->enum('state', ['created', 'live', 'ended', 'failed'])->default('created');
            $table->dateTime('opens_at');
            $table->dateTime('closes_at');
            $table->text('last_error')->nullable();
            $table->timestamps();
            $table->index(['turf_id', 'slot_date', 'slot_no']);
        });
        Schema::create('watch_credentials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->unique()->constrained('bookings')->restrictOnDelete();
            $table->string('watch_id', 20)->unique();
            $table->text('password_encrypted');
            $table->dateTime('valid_from');
            $table->dateTime('valid_until');
            $table->dateTime('revoked_at')->nullable();
            $table->dateTime('issued_at');
            $table->timestamps();
        });
        Schema::create('watch_logins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('watch_credential_id')->nullable()->constrained('watch_credentials')->restrictOnDelete();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->boolean('success');
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        foreach (['watch_logins', 'watch_credentials', 'stream_broadcasts', 'youtube_connections', 'stream_device_commands', 'stream_devices'] as $t) {
            Schema::dropIfExists($t);
        }
        DB::unprepared('DROP TRIGGER IF EXISTS audit_logs_no_update');
        DB::unprepared('DROP TRIGGER IF EXISTS audit_logs_no_delete');
        foreach (['system_settings', 'audit_logs', 'scoreboard_sessions', 'news_posts', 'streaming_settings'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
