<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Paying inside a form (D-148): what a send costs, and whether it is paid. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('form_submissions', function (Blueprint $table): void {
            // Of the visitor's secret page, where it can be paid.
            $table->char('pay_token', 40)->nullable()->unique();
            $table->string('pay_gateway', 20)->nullable();
            $table->unsignedBigInteger('pay_amount')->nullable();
            $table->char('pay_currency', 3)->nullable();
            // pending, paid or refunded; null: nothing to pay.
            $table->string('pay_status', 16)->nullable();
            $table->timestamp('paid_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('form_submissions', fn (Blueprint $table) => $table->dropColumn(['pay_token', 'pay_gateway', 'pay_amount', 'pay_currency', 'pay_status', 'paid_at']));
    }
};
