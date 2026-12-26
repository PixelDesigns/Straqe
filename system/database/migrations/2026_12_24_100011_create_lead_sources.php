<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Where a lead (a form sent, an order) came from: the campaign, the search engine … (D-123) */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lead_sources', function (Blueprint $table): void {
            $table->id();
            // "form" (a submission) or "order", and its id.
            $table->string('subject_type', 20);
            $table->string('subject_id', 26);
            // paid, organic, social, ai, email, referral, campaign or direct
            $table->string('channel', 20);
            $table->string('source', 100)->nullable();
            $table->string('medium', 100)->nullable();
            $table->string('campaign', 150)->nullable();
            $table->string('content', 150)->nullable();
            $table->string('term', 150)->nullable();
            // Google Ads' click id: what its offline conversions are imported by.
            $table->string('gclid', 200)->nullable();
            $table->string('landing_page', 500)->nullable();
            // Gross, in ten-thousandths, for an order.
            $table->unsignedBigInteger('value')->nullable();
            $table->char('currency', 3)->nullable();
            $table->timestamp('created_at')->index();

            $table->unique(['subject_type', 'subject_id']);
            $table->index(['channel', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lead_sources');
    }
};
