<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The customers' accounts (M15.8). Not users of the admin: their own table,
 * their own login and cookie, nothing in common with the admin's.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_customers', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('email', 254)->unique();
            $table->string('name', 100);
            $table->string('phone', 40)->nullable();
            $table->string('password');
            $table->string('locale', 10);
            $table->timestamp('email_verified_at')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->timestamps();
            $table->index(['email_verified_at', 'created_at']);
        });

        Schema::create('shop_customer_addresses', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('customer_id')->constrained('shop_customers')->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('company', 150)->nullable();
            $table->string('tax_number', 30)->nullable();
            $table->char('country', 2);
            $table->string('zip', 12);
            $table->string('city', 80);
            $table->string('address', 200);
            $table->timestamps();
        });

        // Only hashes: a copy of the table logs nobody in.
        Schema::create('shop_customer_sessions', function (Blueprint $table): void {
            $table->char('id', 64)->primary();
            $table->foreignUlid('customer_id')->constrained('shop_customers')->cascadeOnDelete();
            $table->timestamp('expires_at')->index();
            $table->timestamp('created_at');
        });

        Schema::create('shop_customer_tokens', function (Blueprint $table): void {
            $table->char('id', 64)->primary();
            $table->foreignUlid('customer_id')->constrained('shop_customers')->cascadeOnDelete();
            $table->string('kind', 10);
            $table->timestamp('expires_at')->index();
        });

        Schema::table('shop_orders', function (Blueprint $table): void {
            $table->foreignUlid('customer_id')->nullable()->after('id')->constrained('shop_customers')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('shop_orders', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('customer_id');
        });
        Schema::dropIfExists('shop_customer_tokens');
        Schema::dropIfExists('shop_customer_sessions');
        Schema::dropIfExists('shop_customer_addresses');
        Schema::dropIfExists('shop_customers');
    }
};
