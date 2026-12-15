<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The answer a save from a phone got, for when the phone asks again because the
 * first answer never arrived: a save that made something answers with its new
 * id, which the phone needs for the saves that wait on it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offline_saves', function (Blueprint $table) {
            $table->text('answer')->nullable()->after('finished_at');
        });
    }

    public function down(): void
    {
        Schema::table('offline_saves', function (Blueprint $table) {
            $table->dropColumn('answer');
        });
    }
};
