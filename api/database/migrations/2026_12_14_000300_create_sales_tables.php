<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('code', 16)->unique(); // 6 chars A-Z/2-9, see OrderCode
            $table->foreignUlid('event_id')->constrained();
            $table->string('buyer_name');
            $table->text('buyer_phone');
            $table->char('buyer_phone_hash', 64)->index();
            $table->string('buyer_phone_masked', 16);
            $table->text('buyer_email')->nullable();
            $table->char('buyer_email_hash', 64)->nullable()->index();
            $table->foreignUlid('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->enum('status', ['pending', 'paid', 'failed', 'expired', 'cancelled', 'refunded', 'partially_refunded', 'needs_review'])->default('pending');
            $table->unsignedBigInteger('subtotal_paisa');
            $table->unsignedBigInteger('buyer_fee_paisa')->default(0);
            $table->unsignedBigInteger('discount_paisa')->default(0);
            $table->unsignedBigInteger('total_paisa');
            $table->unsignedBigInteger('platform_fee_paisa')->default(0);
            $table->unsignedBigInteger('gateway_fee_paisa')->default(0);
            $table->bigInteger('organizer_net_paisa')->default(0);
            $table->foreignId('promo_code_id')->nullable()->constrained()->nullOnDelete();
            $table->enum('gateway', ['sslcommerz', 'bkash', 'manual', 'complimentary'])->nullable();
            $table->text('admin_note')->nullable();
            $table->unsignedSmallInteger('payment_attempt')->default(0);
            $table->dateTime('reserved_until')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->string('review_reason', 255)->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->string('locale', 5)->default('bn');
            $table->timestamps();
            $table->index(['event_id', 'status']);
            $table->index(['status', 'reserved_until']);
            $table->index(['event_id', 'buyer_phone_hash']);
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ticket_type_id')->constrained();
            $table->unsignedSmallInteger('quantity');
            $table->unsignedBigInteger('unit_price_paisa');
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('order_id')->constrained()->cascadeOnDelete();
            $table->enum('gateway', ['sslcommerz', 'bkash', 'manual', 'complimentary']);
            $table->string('tran_id', 64)->index();
            $table->string('gateway_txn_id', 100)->nullable()->index();
            $table->string('val_id', 100)->nullable();
            $table->unsignedBigInteger('amount_paisa');
            $table->char('currency', 3)->default('BDT');
            $table->enum('status', ['initiated', 'validated', 'failed', 'refunded'])->default('initiated');
            $table->json('raw_response')->nullable();
            $table->timestamp('validated_at')->nullable();
            $table->timestamps();
        });

        Schema::create('payment_events', function (Blueprint $table) {
            $table->id();
            $table->string('gateway', 20);
            $table->string('event_type', 40);
            $table->json('payload')->nullable();
            $table->boolean('signature_valid')->default(false);
            $table->timestamp('processed_at')->nullable();
            $table->string('idempotency_key', 191)->unique();
            $table->timestamps();
        });

        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('order_id')->constrained()->cascadeOnDelete();
            $table->json('ticket_ids');
            $table->unsignedBigInteger('amount_paisa');
            $table->string('reason', 500);
            $table->enum('status', ['requested', 'approved', 'processed', 'rejected', 'failed'])->default('requested');
            $table->ulid('requested_by')->nullable();
            $table->foreignUlid('approved_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->string('gateway_refund_ref', 120)->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('commission_rules', function (Blueprint $table) {
            $table->id();
            $table->enum('scope', ['global', 'organization', 'event']);
            $table->string('scope_id', 26)->nullable();
            $table->enum('applies_to', ['online', 'offline', 'all'])->default('all');
            $table->enum('type', ['percent', 'flat_per_ticket', 'flat_per_event']);
            $table->unsignedBigInteger('value');
            $table->enum('payer', ['buyer', 'organizer', 'split'])->default('buyer');
            $table->unsignedTinyInteger('split_buyer_percent')->nullable();
            $table->enum('basis', ['generated', 'activated'])->default('activated');
            $table->unsignedBigInteger('min_fee_paisa')->nullable();
            $table->unsignedBigInteger('max_fee_paisa')->nullable();
            $table->boolean('platform_absorbs_gateway_fee')->default(false);
            $table->dateTime('valid_from')->nullable();
            $table->dateTime('valid_to')->nullable();
            $table->foreignUlid('created_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamps();
            $table->index(['scope', 'scope_id']);
        });

        Schema::create('settlements', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('event_id')->constrained();
            $table->foreignUlid('organization_id')->constrained();
            $table->dateTime('period_from');
            $table->dateTime('period_to');
            $table->unsignedBigInteger('gross_online_paisa');
            $table->unsignedBigInteger('platform_fee_paisa');
            $table->unsignedBigInteger('gateway_fee_paisa');
            $table->unsignedBigInteger('refunds_paisa');
            $table->unsignedBigInteger('offline_fee_invoiced_paisa');
            $table->bigInteger('net_payable_paisa');
            $table->enum('status', ['draft', 'approved', 'paid'])->default('draft');
            $table->timestamp('paid_at')->nullable();
            $table->string('payout_reference', 120)->nullable();
            $table->foreignUlid('approved_by')->nullable()->constrained('admins')->nullOnDelete();
            // Organizer pressed "Request settlement" (owner of the organization).
            $table->timestamp('requested_at')->nullable();
            $table->ulid('requested_by')->nullable();
            $table->timestamps();
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('organization_id')->constrained();
            $table->foreignUlid('event_id')->nullable()->constrained();
            $table->unsignedBigInteger('amount_paisa');
            $table->json('lines');
            $table->enum('status', ['draft', 'issued', 'paid', 'void'])->default('issued');
            $table->date('due_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['invoices', 'settlements', 'commission_rules', 'refunds', 'payment_events', 'payments', 'order_items', 'orders'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
