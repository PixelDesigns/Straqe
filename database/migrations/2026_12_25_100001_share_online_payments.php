<?php

declare(strict_types=1);

use App\Core\Settings\Settings;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The online payments of the shop become everybody's (D-147): the forms and the bookings are paid with them too. */
return new class extends Migration
{
    private const array SETTINGS = ['gateways', 'barion_key', 'simplepay_key', 'stripe_key', 'stripe_webhook'];

    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            // What is paid: "order", "form" … and its id. No foreign key: Payments::forget().
            $table->string('subject_type', 20);
            $table->ulid('subject_id');
            $table->string('gateway', 20);
            // Ours, sent to the provider; and theirs.
            $table->string('ref', 40)->unique();
            $table->string('provider_id', 190)->nullable();
            $table->string('transaction_id', 190)->nullable();
            $table->text('url')->nullable();
            $table->boolean('is_test');
            $table->string('status', 16)->default('started');
            $table->unsignedBigInteger('amount');
            $table->char('currency', 3);
            $table->unsignedBigInteger('refunded')->default(0);
            $table->string('error', 200)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();
            $table->index(['subject_type', 'subject_id']);
            $table->index(['gateway', 'provider_id']);
            $table->index(['status', 'checked_at']);
        });

        $columns = ['id', 'gateway', 'ref', 'provider_id', 'transaction_id', 'url', 'is_test', 'status', 'amount', 'currency', 'refunded', 'error', 'expires_at', 'checked_at', 'created_at', 'updated_at'];
        DB::table('payments')->insertUsing([...$columns, 'subject_type', 'subject_id'], DB::table('shop_payments')->select([...$columns, DB::raw("'order'"), 'order_id']));
        Schema::drop('shop_payments');
        $this->rename('shop', 'payments');
    }

    public function down(): void
    {
        Schema::create('shop_payments', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('order_id')->constrained('shop_orders')->cascadeOnDelete();
            $table->string('gateway', 20);
            $table->string('ref', 40)->unique();
            $table->string('provider_id', 190)->nullable();
            $table->string('transaction_id', 190)->nullable();
            $table->text('url')->nullable();
            $table->boolean('is_test');
            $table->string('status', 16)->default('started');
            $table->unsignedBigInteger('amount');
            $table->char('currency', 3);
            $table->unsignedBigInteger('refunded')->default(0);
            $table->string('error', 200)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();
            $table->index(['gateway', 'provider_id']);
            $table->index(['status', 'checked_at']);
        });
        Schema::dropIfExists('payments');
        $this->rename('payments', 'shop');
    }

    private function rename(string $from, string $to): void
    {
        foreach (self::SETTINGS as $key) {
            DB::table('settings')->where('key', "{$from}.{$key}")->update(['key' => "{$to}.{$key}"]);
        }

        app(Settings::class)->flush();
    }
};
