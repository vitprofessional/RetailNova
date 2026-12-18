<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Money paid to a supplier later against what is owed ("Pay supplier").
 * Each payment settles the oldest unpaid purchases first; every share is kept as an
 * allocation (to a purchase invoice, or to an older purchase line without an invoice).
 */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('supplier_payments')) {
            Schema::create('supplier_payments', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('businessId')->index();
                $table->unsignedBigInteger('supplier_id')->index();
                $table->decimal('amount', 14, 2);
                $table->string('payment_method', 20)->default('cash');
                $table->date('paid_at');
                $table->string('note', 500)->nullable();
                $table->unsignedBigInteger('paid_by')->nullable()->index();
                $table->timestamps();
            });
        }
        if (!Schema::hasTable('supplier_payment_allocations')) {
            Schema::create('supplier_payment_allocations', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('supplier_payment_id')->index();
                $table->unsignedBigInteger('purchase_invoice_id')->nullable()->index();
                $table->unsignedBigInteger('purchase_product_id')->nullable()->index();
                $table->decimal('amount', 14, 2);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_payment_allocations');
        Schema::dropIfExists('supplier_payments');
    }
};
