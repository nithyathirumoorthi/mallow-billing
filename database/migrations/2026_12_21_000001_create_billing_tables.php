<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('merchants', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('api_token_hash', 64)->unique();
            $table->string('timezone', 64)->default('UTC');
            $table->timestamps();
        });

        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('merchant_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('billing_cycle', 16);
            $table->decimal('base_price', 12, 4);
            $table->unsignedBigInteger('included_usage_units');
            $table->decimal('overage_rate', 12, 6);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['merchant_id', 'name']);
            $table->index(['merchant_id', 'is_active']);
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('merchant_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('email');
            $table->timestamps();

            $table->unique(['merchant_id', 'email']);
            $table->index('merchant_id');
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('merchant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained()->restrictOnDelete();
            $table->string('status', 16);
            $table->date('started_on');
            $table->date('cancelled_on')->nullable();
            $table->timestamps();

            $table->index(['merchant_id', 'status']);
            $table->index(['customer_id', 'status']);
            $table->index(['plan_id', 'status']);
        });

        Schema::create('subscription_plan_segments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscription_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained()->restrictOnDelete();
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->string('plan_name');
            $table->string('billing_cycle', 16);
            $table->decimal('base_price', 12, 4);
            $table->unsignedBigInteger('included_usage_units');
            $table->decimal('overage_rate', 12, 6);
            $table->timestamps();

            $table->index(['subscription_id', 'starts_on']);
            $table->index(['plan_id', 'starts_on']);
        });

        Schema::create('usage_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('merchant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subscription_id')->constrained()->cascadeOnDelete();
            $table->string('idempotency_key', 128);
            $table->unsignedInteger('quantity')->default(1);
            $table->timestamp('occurred_at');
            $table->date('usage_date');
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['merchant_id', 'idempotency_key']);
            $table->index(['customer_id', 'usage_date']);
            $table->index(['merchant_id', 'usage_date']);
            $table->index(['usage_date', 'customer_id']);
            $table->index(['subscription_id', 'usage_date']);
        });

        Schema::create('daily_usage_aggregates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('merchant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->date('usage_date');
            $table->unsignedBigInteger('units')->default(0);
            $table->unsignedInteger('event_count')->default(0);
            $table->timestamps();

            $table->unique(['customer_id', 'usage_date']);
            $table->index(['merchant_id', 'usage_date']);
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('merchant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subscription_id')->constrained()->cascadeOnDelete();
            $table->date('period_start');
            $table->date('period_end');
            $table->date('cycle_start');
            $table->date('cycle_end');
            $table->string('status', 16);
            $table->char('currency', 3);
            $table->decimal('base_amount', 14, 4);
            $table->decimal('overage_amount', 14, 4);
            $table->decimal('total_amount', 14, 4);
            $table->unsignedBigInteger('usage_units');
            $table->decimal('included_units', 16, 4);
            $table->decimal('overage_units', 16, 4);
            $table->timestamp('issued_at');
            $table->timestamps();

            $table->unique(['subscription_id', 'cycle_start']);
            $table->index(['merchant_id', 'cycle_start']);
            $table->index(['customer_id', 'cycle_start']);
        });

        Schema::create('invoice_line_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->string('type', 16);
            $table->string('description');
            $table->decimal('quantity', 16, 4);
            $table->decimal('unit_amount', 14, 6);
            $table->decimal('amount', 14, 4);
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['invoice_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_line_items');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('daily_usage_aggregates');
        Schema::dropIfExists('usage_events');
        Schema::dropIfExists('subscription_plan_segments');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('customers');
        Schema::dropIfExists('plans');
        Schema::dropIfExists('merchants');
    }
};
