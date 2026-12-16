<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A material line stays on its werkbon (or task), and may also say what on that
 * werkbon it was used for: a storing booked from the storing's own screen. The
 * werkbon still owns the line for stock, invoicing and the administration.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('materiables', function (Blueprint $table) {
            $table->nullableMorphs('context');
        });

        Schema::table('freeform_materials', function (Blueprint $table) {
            $table->nullableMorphs('context');
        });
    }

    public function down(): void
    {
        Schema::table('materiables', function (Blueprint $table) {
            $table->dropMorphs('context');
        });

        Schema::table('freeform_materials', function (Blueprint $table) {
            $table->dropMorphs('context');
        });
    }
};
