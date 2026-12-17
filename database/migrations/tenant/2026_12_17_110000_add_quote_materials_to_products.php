<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Where a product's materials on quotes come from: a list of its own, the
 * materials needed to install it, or those with some added, changed or left
 * out. Every product keeps the list of its own it has now.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('quote_materials', 20)->default('own')->after('bundle');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('quote_materials');
        });
    }
};
