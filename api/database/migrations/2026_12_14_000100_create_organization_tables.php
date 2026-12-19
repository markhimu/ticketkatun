<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cities', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 80)->unique();
            $table->string('name_bn');
            $table->string('name_en');
            $table->text('intro_bn')->nullable();
            $table->text('intro_en')->nullable();
            $table->json('faq')->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('organizations', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('name');
            $table->string('slug', 120)->unique();
            $table->string('legal_name')->nullable();
            $table->string('trade_license_no', 80)->nullable();
            $table->string('trade_license_path')->nullable();
            $table->char('owner_nid_last4', 4)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('email')->nullable();
            $table->string('address')->nullable();
            $table->foreignId('city_id')->nullable()->constrained('cities')->nullOnDelete();
            $table->string('logo_path')->nullable();
            $table->text('about')->nullable();
            $table->string('website')->nullable();
            $table->string('facebook_url')->nullable();
            $table->enum('status', ['pending', 'approved', 'suspended'])->default('pending')->index();
            $table->boolean('is_trusted')->default(false);
            $table->foreignUlid('approved_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->string('settlement_bank_name')->nullable();
            $table->string('settlement_account_name')->nullable();
            $table->text('settlement_account_no')->nullable();
            $table->text('settlement_bkash_no')->nullable();
            $table->json('settings')->nullable();
            $table->timestamps();
        });

        Schema::create('organization_members', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('user_id')->constrained()->cascadeOnDelete();
            $table->enum('role', ['owner', 'manager', 'seller', 'gate_staff']);
            $table->string('display_phone', 20)->nullable();
            $table->boolean('is_active')->default(true);
            // Organizer owner (users) or platform admin (admins): plain ULID, resolved by App\Support\Actor.
            $table->ulid('created_by')->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'user_id']);
            $table->index(['user_id', 'is_active']);
        });

        Schema::create('scanner_devices', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('organization_member_id')->constrained()->cascadeOnDelete();
            $table->string('device_name', 80);
            $table->char('device_fingerprint_hash', 64);
            $table->enum('platform', ['pwa', 'android', 'ios'])->default('pwa');
            $table->timestamp('registered_at');
            $table->timestamp('last_seen_at')->nullable();
            $table->string('last_ip', 45)->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->ulid('revoked_by')->nullable();
            $table->timestamps();
            $table->index(['organization_member_id', 'revoked_at']);
        });

        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->ulidMorphs('tokenable');
            $table->foreignUlid('device_id')->nullable()->constrained('scanner_devices')->cascadeOnDelete();
            $table->text('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            // web = browser session (held server-side by the Nuxt BFF), device = gate/seller app, impersonation = admin "log in as".
            $table->string('kind', 20)->default('customer')->index();
            $table->foreignUlid('impersonator_id')->nullable()->constrained('admins')->cascadeOnDelete();
            $table->timestamp('password_confirmed_at')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('personal_access_tokens');
        Schema::dropIfExists('scanner_devices');
        Schema::dropIfExists('organization_members');
        Schema::dropIfExists('organizations');
        Schema::dropIfExists('cities');
    }
};
