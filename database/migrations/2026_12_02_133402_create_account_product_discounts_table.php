<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A discount for one product of one account (Maintenance > Account Product Discounts): up to three
 * percentages, each taken off what the one before left. A product of the account without one takes
 * the account's discount on its order lines; a row with no percentage means no discount for that product.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('account_product_discounts')) {
            return;
        }

        Schema::create('account_product_discounts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('account_id');
            $table->unsignedBigInteger('product_id');
            $table->decimal('discount_1', 5, 2)->nullable();
            $table->decimal('discount_2', 5, 2)->nullable();
            $table->decimal('discount_3', 5, 2)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['account_id', 'product_id']);

            $table->foreign('account_id')
                ->references('id')->on('accounts')
                ->onDelete('cascade');

            $table->foreign('product_id')
                ->references('id')->on('products')
                ->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('account_product_discounts');
    }
};
