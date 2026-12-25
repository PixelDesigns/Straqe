<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_locations', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('name', 160);
            $table->string('address', 300)->default('');
            $table->json('hours')->nullable();
            $table->boolean('enabled')->default(true);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });
        Schema::create('booking_staff', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('name', 160);
            $table->string('role', 160)->default('');
            $table->string('email', 190)->default('');
            $table->json('hours')->nullable();
            $table->json('locations')->nullable();
            $table->boolean('enabled')->default(true);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });
        Schema::create('booking_days_off', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('staff_id')->nullable()->constrained('booking_staff')->cascadeOnDelete();
            $table->foreignUlid('location_id')->nullable()->constrained('booking_locations')->cascadeOnDelete();
            $table->date('first');
            $table->date('last')->index();
            $table->string('name', 160)->default('');
            $table->timestamps();
        });
        Schema::create('booking_services', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->json('names');
            $table->json('texts')->nullable();
            $table->string('kind', 16);
            $table->unsignedInteger('minutes')->default(60);
            $table->unsignedSmallInteger('units_min')->default(1);
            $table->unsignedSmallInteger('units_max')->default(1);
            $table->unsignedSmallInteger('step')->nullable();
            $table->unsignedSmallInteger('buffer_before')->default(0);
            $table->unsignedSmallInteger('buffer_after')->default(0);
            $table->unsignedBigInteger('price')->nullable();
            $table->string('payment', 16)->default('none');
            $table->unsignedBigInteger('deposit')->nullable();
            $table->unsignedSmallInteger('notice_hours')->default(2);
            $table->unsignedSmallInteger('horizon_days')->default(60);
            $table->boolean('approval')->default(false);
            $table->boolean('holds')->default(true);
            $table->unsignedSmallInteger('capacity')->default(1);
            $table->unsignedSmallInteger('weeks_max')->default(1);
            $table->json('hours')->nullable();
            $table->json('staff')->nullable();
            $table->json('locations')->nullable();
            $table->string('color', 7)->default('');
            $table->boolean('enabled')->default(true);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });
        Schema::create('booking_sessions', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('service_id')->constrained('booking_services')->cascadeOnDelete();
            $table->foreignUlid('staff_id')->nullable()->constrained('booking_staff')->nullOnDelete();
            $table->foreignUlid('location_id')->nullable()->constrained('booking_locations')->nullOnDelete();
            $table->dateTime('starts_at')->index();
            $table->dateTime('ends_at');
            $table->unsignedSmallInteger('capacity');
            $table->boolean('cancelled')->default(false);
            $table->timestamps();
        });
        Schema::create('bookings', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('service_id')->nullable()->constrained('booking_services')->nullOnDelete();
            $table->foreignUlid('staff_id')->nullable()->constrained('booking_staff')->nullOnDelete();
            $table->foreignUlid('location_id')->nullable()->constrained('booking_locations')->nullOnDelete();
            $table->foreignUlid('session_id')->nullable()->constrained('booking_sessions')->nullOnDelete();
            // The dates booked in one go; the first one carries the payment.
            $table->ulid('series_id')->nullable()->index();
            $table->string('service_name', 160);
            $table->string('kind', 16);
            $table->string('status', 16)->index();
            $table->dateTime('starts_at')->nullable()->index();
            $table->dateTime('ends_at')->nullable();
            // The time taken with the breaks around it.
            $table->dateTime('blocks_from')->nullable();
            $table->dateTime('blocks_to')->nullable()->index();
            $table->boolean('holds')->default(false);
            $table->unsignedSmallInteger('units')->default(1);
            $table->unsignedSmallInteger('people')->default(1);
            $table->unsignedSmallInteger('queue_number')->nullable();
            $table->date('wanted_day')->nullable();
            $table->string('wanted_part', 16)->nullable();
            $table->string('name', 160);
            $table->string('email', 190)->index();
            $table->string('phone', 60)->default('');
            $table->text('note')->nullable();
            $table->text('admin_note')->nullable();
            $table->string('locale', 12);
            $table->unsignedBigInteger('price')->nullable();
            $table->unsignedBigInteger('due')->default(0);
            $table->unsignedBigInteger('paid')->default(0);
            $table->string('currency', 3)->nullable();
            $table->string('gateway', 16)->nullable();
            $table->dateTime('expires_at')->nullable()->index();
            $table->dateTime('reminded_at')->nullable();
            $table->timestamps();
        });
        Schema::create('booking_waits', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('service_id')->constrained('booking_services')->cascadeOnDelete();
            $table->foreignUlid('staff_id')->nullable()->constrained('booking_staff')->cascadeOnDelete();
            $table->foreignUlid('location_id')->nullable()->constrained('booking_locations')->cascadeOnDelete();
            $table->date('day')->index();
            $table->string('name', 160);
            $table->string('email', 190)->index();
            $table->string('locale', 12);
            $table->dateTime('told_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['booking_waits', 'bookings', 'booking_sessions', 'booking_services', 'booking_days_off', 'booking_staff', 'booking_locations'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
