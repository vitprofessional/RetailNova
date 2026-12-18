<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Per-line discount on a sale item. totalSale stays the amount actually charged for the line
// (qty × price − discountAmount), so profit, subtotal and reports keep working from totalSale.
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('invoice_items', 'discountAmount')) {
            Schema::table('invoice_items', function (Blueprint $table) {
                $table->decimal('discountAmount', 14, 2)->default(0)->after('salePrice');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('invoice_items', 'discountAmount')) {
            Schema::table('invoice_items', function (Blueprint $table) {
                $table->dropColumn('discountAmount');
            });
        }
    }
};
