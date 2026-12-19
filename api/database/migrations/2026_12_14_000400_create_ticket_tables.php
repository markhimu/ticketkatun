<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ticket_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ticket_type_id')->nullable()->constrained()->nullOnDelete();
            $table->enum('channel', ['online', 'offline']);
            $table->unsignedInteger('serial_from');
            $table->unsignedInteger('serial_to');
            $table->unsignedInteger('count');
            $table->string('layout', 12)->default('2_per_a4');
            $table->enum('status', ['queued', 'generating', 'ready', 'failed'])->default('queued');
            $table->json('files')->nullable();
            $table->string('zip_path')->nullable();
            $table->string('error', 500)->nullable();
            $table->ulid('created_by')->nullable();
            $table->unsignedInteger('downloaded_count')->default(0);
            $table->timestamp('last_downloaded_at')->nullable();
            $table->timestamps();
        });

        Schema::create('tickets', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ticket_type_id')->constrained();
            $table->unsignedInteger('serial');
            $table->enum('channel', ['online', 'offline']);
            $table->enum('status', ['available', 'reserved', 'inactive', 'active', 'used', 'void', 'suspended']);
            $table->unsignedSmallInteger('token_version')->default(1);
            $table->foreignUlid('order_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('sold_at')->nullable();
            $table->foreignUlid('sold_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('sale_method', ['online', 'cash', 'bkash', 'nagad', 'card', 'other'])->nullable();
            $table->unsignedBigInteger('sale_amount_paisa')->nullable();
            $table->string('holder_name')->nullable();
            $table->text('holder_phone')->nullable();
            $table->char('holder_phone_hash', 64)->nullable();
            $table->string('holder_phone_masked', 16)->nullable();
            $table->string('holder_email_masked', 120)->nullable(); // printed on the ticket; the full address stays on the order
            $table->timestamp('activated_at')->nullable();
            $table->ulid('activated_by')->nullable();
            $table->timestamp('used_at', 3)->nullable();
            $table->foreignId('used_gate_id')->nullable()->constrained('gates')->nullOnDelete();
            $table->ulid('used_by_user_id')->nullable();
            $table->foreignUlid('used_device_id')->nullable()->constrained('scanner_devices')->nullOnDelete();
            $table->string('void_reason', 255)->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->ulid('voided_by')->nullable();
            // Suspend (reversible block) and watch (gate warning) from the ticket board.
            $table->string('suspended_from', 10)->nullable();
            $table->string('suspend_reason', 255)->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->ulid('suspended_by')->nullable();
            $table->string('watch_note', 255)->nullable();
            $table->timestamp('watched_at')->nullable();
            $table->ulid('watched_by')->nullable();
            // Issue details for offline tickets issued from the panel.
            $table->string('issue_note', 500)->nullable();
            $table->enum('payment_status', ['paid', 'unpaid', 'complimentary'])->nullable();
            $table->foreignId('batch_id')->nullable()->constrained('ticket_batches')->nullOnDelete();
            $table->dateTime('reserved_until')->nullable();
            $table->timestamps();
            $table->unique(['event_id', 'serial']);
            $table->index(['event_id', 'status']);
            $table->index(['event_id', 'channel', 'status']);
            $table->index(['event_id', 'ticket_type_id', 'channel', 'status', 'serial'], 'tickets_reserve_idx');
            $table->index('holder_phone_hash');
        });

        Schema::create('scan_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('event_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignUlid('ticket_id')->nullable()->index();
            $table->foreignId('gate_id')->nullable();
            $table->foreignUlid('user_id')->nullable();
            $table->foreignUlid('device_id')->nullable();
            $table->enum('method', ['qr', 'manual'])->default('qr');
            $table->enum('kind', ['checkin', 'sell'])->default('checkin');
            $table->char('scanned_payload_hash', 64)->nullable();
            $table->enum('result', ['valid_pending', 'approved', 'already_used', 'inactive', 'void', 'suspended', 'wrong_event', 'wrong_gate', 'invalid_signature', 'stale_token', 'not_found', 'malformed', 'rate_limited', 'activated', 'not_allowed', 'not_inactive']);
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at', 3)->useCurrent();
            $table->index(['event_id', 'created_at']);
            $table->index(['device_id', 'created_at']);
        });

        Schema::create('scan_sessions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('user_id')->constrained();
            $table->foreignUlid('device_id')->nullable()->constrained('scanner_devices')->nullOnDelete();
            $table->foreignId('gate_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('expires_at', 3);
            $table->timestamp('consumed_at', 3)->nullable();
            $table->timestamps();
        });

        Schema::create('checkin_overrides', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('ticket_id')->constrained()->cascadeOnDelete();
            $table->string('from_status', 12);
            $table->string('to_status', 12);
            $table->string('reason', 500);
            $table->ulid('performed_by');
            $table->timestamp('created_at')->useCurrent();
            $table->index(['ticket_id']);
        });

        Schema::create('verify_views', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('ticket_id')->constrained()->cascadeOnDelete();
            $table->char('ip_hash', 64);
            $table->char('user_agent_hash', 64);
            $table->timestamp('created_at')->useCurrent();
            $table->index(['ticket_id', 'created_at']);
            $table->index('created_at');
        });

        Schema::create('fraud_flags', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('event_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignUlid('ticket_id')->nullable();
            $table->string('type', 40);
            $table->string('message', 255);
            $table->json('context')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['event_id', 'resolved_at']);
        });
    }

    public function down(): void
    {
        foreach (['fraud_flags', 'verify_views', 'checkin_overrides', 'scan_sessions', 'scan_logs', 'tickets', 'ticket_batches'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
