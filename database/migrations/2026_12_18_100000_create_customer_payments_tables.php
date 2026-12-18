<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Money a customer pays later against what they owe ("Receive payment").
 * Each payment is spread over the customer's unpaid sales, oldest first, and
 * every share is kept as an allocation so the sale's paid amount stays explainable.
 */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('customer_payments')) {
            Schema::create('customer_payments', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('businessId')->index();
                $table->unsignedBigInteger('customer_id')->index();
                $table->decimal('amount', 14, 2);
                $table->string('payment_method', 20)->default('cash');
                $table->date('paid_at');
                $table->string('note', 500)->nullable();
                $table->unsignedBigInteger('received_by')->nullable()->index();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('customer_payment_allocations')) {
            Schema::create('customer_payment_allocations', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('customer_payment_id')->index();
                $table->unsignedBigInteger('sale_product_id')->index();
                $table->decimal('amount', 14, 2);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_payment_allocations');
        Schema::dropIfExists('customer_payments');
    }
};
