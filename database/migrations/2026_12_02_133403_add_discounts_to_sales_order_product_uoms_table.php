<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The discount each order line got: where it came from (the product's own discount for the account,
 * or the account's discount) and its percentages, so an order still shows what it was given after the
 * discounts are changed.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasColumn('sales_order_product_uoms', 'discount_source')) {
            return;
        }

        Schema::table('sales_order_product_uoms', function (Blueprint $table) {
            $table->string('discount_source', 10)->nullable()->after('uom_total_less_disc');
            $table->decimal('discount_1', 5, 2)->nullable()->after('discount_source');
            $table->decimal('discount_2', 5, 2)->nullable()->after('discount_1');
            $table->decimal('discount_3', 5, 2)->nullable()->after('discount_2');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('sales_order_product_uoms', function (Blueprint $table) {
            $table->dropColumn(['discount_source', 'discount_1', 'discount_2', 'discount_3']);
        });
    }
};
