<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What someone can be certified for (NEN 3140, ISO 9001, VCA). Who holds one is a
 * userables row of type 'certified', with the date it runs out on that row.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('certifications', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::table('userables', function (Blueprint $table) {
            $table->date('valid_until')->nullable()->after('breaktime');
        });
    }

    public function down(): void
    {
        Schema::table('userables', function (Blueprint $table) {
            $table->dropColumn('valid_until');
        });

        Schema::dropIfExists('certifications');
    }
};
