<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Three separate account tables (one per audience), each with its own login portal:
 *  - admins:    platform staff (super_admin, manager). 2FA mandatory. /admin/login
 *  - users:     organizer-side accounts (organizer owner/manager, seller, gate staff). /organizer/login, /gate, /sales
 *  - customers: ticket buyers. /login (password, one-time code, Google)
 * A bug or a leaked session on one side can never grant rights on another: there is no shared
 * row that carries both a customer login and an admin role.
 */
return new class extends Migration
{
    private function accountColumns(Blueprint $table): void
    {
        $table->ulid('id')->primary();
        $table->string('name');
        $table->string('email')->nullable()->unique();
        $table->string('phone', 20)->nullable()->unique();
        $table->string('password')->nullable();
        $table->string('locale', 5)->default('en');
        $table->text('two_factor_secret')->nullable();
        $table->timestamp('two_factor_confirmed_at')->nullable();
        $table->boolean('is_active')->default(true);
        $table->timestamp('disabled_after')->nullable();
        $table->timestamp('last_login_at')->nullable();
        $table->string('last_login_ip', 45)->nullable();
        $table->rememberToken();
        $table->timestamps();
    }

    private function resetTable(string $name): void
    {
        Schema::create($name, function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function up(): void
    {
        Schema::create('admins', function (Blueprint $table) {
            $this->accountColumns($table);
            $table->enum('role', ['super_admin', 'manager'])->default('manager')->index();
            $table->ulid('created_by')->nullable();
        });

        Schema::create('users', function (Blueprint $table) {
            $this->accountColumns($table);
        });

        Schema::create('customers', function (Blueprint $table) {
            $this->accountColumns($table);
            $table->timestamp('email_verified_at')->nullable();
            $table->timestamp('phone_verified_at')->nullable();
            $table->string('google_id', 64)->nullable()->unique();
            $table->string('avatar_url', 500)->nullable();
            $table->boolean('marketing_opt_in')->default(false);
        });

        $this->resetTable('password_reset_tokens');          // users (organizer side)
        $this->resetTable('customer_password_reset_tokens');
        $this->resetTable('admin_password_reset_tokens');

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->ulid('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        foreach (['sessions', 'admin_password_reset_tokens', 'customer_password_reset_tokens', 'password_reset_tokens', 'customers', 'users', 'admins'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
