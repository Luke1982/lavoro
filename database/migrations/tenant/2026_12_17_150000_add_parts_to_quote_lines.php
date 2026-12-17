<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A line under a product on a quote can be one of its parts, required or optional,
 * and a required part can be in the product's price: named, without a price of its own.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quote_lines', function (Blueprint $table) {
            $table->string('part', 10)->nullable()->after('item_id');
            $table->boolean('in_product_price')->default(false)->after('is_provisional');
        });
    }

    public function down(): void
    {
        Schema::table('quote_lines', function (Blueprint $table) {
            $table->dropColumn(['part', 'in_product_price']);
        });
    }
};
