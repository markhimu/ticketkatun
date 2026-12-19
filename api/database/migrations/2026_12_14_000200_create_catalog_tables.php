<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 80)->unique();
            $table->string('name_bn');
            $table->string('name_en');
            $table->string('icon', 40)->nullable();
            $table->text('intro_bn')->nullable();
            $table->text('intro_en')->nullable();
            $table->json('faq')->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('venues', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 120)->unique();
            $table->string('name');
            $table->string('address')->nullable();
            $table->foreignId('city_id')->nullable()->constrained('cities')->nullOnDelete();
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->unsignedInteger('capacity')->nullable();
            $table->string('map_url', 500)->nullable();
            $table->text('about')->nullable();
            $table->json('images')->nullable();
            $table->timestamps();
        });

        Schema::create('events', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('venue_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('city_id')->nullable()->constrained()->nullOnDelete();
            $table->string('slug', 160)->unique();
            $table->string('title_bn');
            $table->string('title_en');
            $table->string('summary_bn', 500)->nullable();
            $table->string('summary_en', 500)->nullable();
            $table->longText('description_bn')->nullable();
            $table->longText('description_en')->nullable();
            $table->json('lineup')->nullable();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at')->nullable();
            $table->dateTime('doors_open_at')->nullable();
            // Online ticket sales window for the whole event (organizer/admin); null end = until the event starts.
            $table->dateTime('sales_start_at')->nullable();
            $table->dateTime('sales_end_at')->nullable();
            $table->string('timezone', 40)->default('Asia/Dhaka');
            $table->unsignedInteger('capacity');
            $table->enum('status', ['draft', 'pending_review', 'published', 'sales_paused', 'completed', 'cancelled', 'postponed'])->default('draft');
            $table->enum('visibility', ['public', 'unlisted'])->default('public');
            $table->boolean('is_featured')->default(false);
            $table->boolean('queue_enabled')->default(false);
            $table->string('cover_image')->nullable();
            $table->json('gallery')->nullable();
            $table->unsignedTinyInteger('age_limit')->nullable();
            $table->text('terms_bn')->nullable();
            $table->text('terms_en')->nullable();
            $table->json('faq')->nullable();
            $table->string('seo_title')->nullable();
            $table->string('seo_description', 300)->nullable();
            $table->string('og_image')->nullable();
            $table->json('settings')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->string('cancelled_reason', 500)->nullable();
            $table->unsignedInteger('next_serial')->default(1001); // every event's ticket numbers start at 1001
            $table->timestamp('tickets_generated_at')->nullable();
            $table->softDeletes();
            $table->timestamps();
            $table->index(['status', 'visibility', 'starts_at']);
            $table->index(['category_id', 'starts_at']);
            $table->index(['city_id', 'starts_at']);
            $table->index(['organization_id', 'starts_at']);
        });

        Schema::create('event_slug_history', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('event_id')->constrained()->cascadeOnDelete();
            $table->string('old_slug', 160)->unique();
            $table->timestamps();
        });

        Schema::create('ticket_types', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('event_id')->constrained()->cascadeOnDelete();
            $table->string('name_bn');
            $table->string('name_en');
            $table->string('description', 500)->nullable();
            $table->unsignedBigInteger('price_paisa');
            $table->unsignedInteger('quantity');
            $table->unsignedSmallInteger('min_per_order')->default(1);
            $table->unsignedSmallInteger('max_per_order')->default(10);
            $table->dateTime('sales_start_at')->nullable();
            $table->dateTime('sales_end_at')->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('is_hidden')->default(false);
            $table->string('color', 9)->nullable();
            $table->timestamps();
            $table->index(['event_id', 'sort']);
        });

        Schema::create('allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_type_id')->constrained()->cascadeOnDelete();
            $table->enum('channel', ['online', 'offline']);
            $table->unsignedInteger('quantity');
            $table->timestamps();
            $table->unique(['ticket_type_id', 'channel']);
        });

        Schema::create('gates', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('event_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->json('allowed_ticket_type_ids')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('event_staff', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('organization_member_id')->constrained()->cascadeOnDelete();
            $table->enum('role', ['seller', 'gate_staff']);
            $table->foreignId('gate_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['event_id', 'organization_member_id', 'role', 'gate_id'], 'event_staff_unique');
        });

        Schema::create('seller_ranges', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('organization_member_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ticket_type_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unsignedInteger('serial_from');
            $table->unsignedInteger('serial_to');
            $table->timestamps();
            $table->index(['event_id', 'serial_from', 'serial_to']);
        });

        Schema::create('promo_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('event_id')->constrained()->cascadeOnDelete();
            $table->string('code', 40);
            $table->enum('type', ['percent', 'flat']);
            $table->unsignedBigInteger('value');
            $table->unsignedInteger('max_uses')->nullable();
            $table->unsignedInteger('used_count')->default(0);
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['event_id', 'code']);
        });
    }

    public function down(): void
    {
        foreach (['promo_codes', 'seller_ranges', 'event_staff', 'gates', 'allocations', 'ticket_types', 'event_slug_history', 'events', 'venues', 'categories'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
