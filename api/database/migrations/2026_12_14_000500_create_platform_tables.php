<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('actor_user_id')->nullable();
            $table->string('actor_type', 10)->nullable(); // admin | user | customer (App\Support\Actor)
            $table->string('actor_role', 30)->nullable();
            // Set when an admin acted through "log in as": actor_user_id is the account, this is the human.
            $table->foreignUlid('impersonator_id')->nullable()->index();
            $table->foreignUlid('organization_id')->nullable();
            $table->string('action', 60);
            $table->string('subject_type', 60)->nullable();
            $table->string('subject_id', 40)->nullable();
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['subject_type', 'subject_id']);
            $table->index(['organization_id', 'created_at']);
            $table->index(['action', 'created_at']);
        });

        Schema::create('pages', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 80)->unique();
            $table->string('title_bn');
            $table->string('title_en');
            $table->longText('body_bn')->nullable();
            $table->longText('body_en')->nullable();
            $table->string('seo_description', 300)->nullable();
            $table->boolean('is_published')->default(true);
            $table->timestamps();
        });

        Schema::create('posts', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 160)->unique();
            $table->string('title_bn');
            $table->string('title_en');
            $table->string('excerpt_bn', 500)->nullable();
            $table->string('excerpt_en', 500)->nullable();
            $table->longText('body_bn')->nullable();
            $table->longText('body_en')->nullable();
            $table->string('cover')->nullable();
            $table->string('category', 60)->nullable();
            $table->json('tags')->nullable();
            $table->string('seo_title')->nullable();
            $table->string('seo_description', 300)->nullable();
            $table->timestamp('published_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('faqs', function (Blueprint $table) {
            $table->id();
            $table->string('question_bn');
            $table->string('question_en');
            $table->text('answer_bn');
            $table->text('answer_en');
            $table->string('group', 40)->default('general');
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->string('key', 80)->primary();
            $table->json('value')->nullable();
            $table->timestamps();
        });

        Schema::create('notifications_outbox', function (Blueprint $table) {
            $table->id();
            $table->enum('channel', ['sms', 'email']);
            $table->text('to');
            $table->string('template', 60);
            $table->json('data')->nullable();
            $table->string('locale', 5)->default('bn');
            $table->enum('status', ['queued', 'sent', 'failed'])->default('queued');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('last_error', 500)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'attempts']);
        });

        Schema::create('events_analytics', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('event_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->unsignedInteger('views')->default(0);
            $table->unsignedInteger('checkout_starts')->default(0);
            $table->unsignedInteger('orders')->default(0);
            $table->timestamps();
            $table->unique(['event_id', 'date']);
        });

        Schema::create('queue_tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('event_id')->constrained()->cascadeOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->timestamp('admitted_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->index(['event_id', 'id']);
        });

        Schema::create('login_codes', function (Blueprint $table) {
            $table->id();
            $table->enum('channel', ['email', 'sms']);
            $table->char('identifier_hash', 64)->index();
            $table->string('code_hash', 255);
            $table->string('purpose', 20)->default('login');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamps();
        });

        Schema::create('login_attempts', function (Blueprint $table) {
            $table->id();
            $table->char('identifier_hash', 64);
            $table->string('ip', 45);
            $table->boolean('success');
            $table->timestamp('created_at')->useCurrent();
            $table->index(['identifier_hash', 'created_at']);
            $table->index(['ip', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach (['login_codes', 'login_attempts', 'queue_tickets', 'events_analytics', 'notifications_outbox', 'settings', 'faqs', 'posts', 'pages', 'audit_logs'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
