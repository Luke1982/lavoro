<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The Excel files the assistant offers under an answer, kept as what to put
     * in them rather than as files: per worksheet which records (the same
     * conditions as a filter link), which columns, in what order, and whether it
     * is split into a tab per value. The file is made when somebody downloads it,
     * with that person's rights, so it never holds more than they may read at
     * that moment.
     *
     * The download buttons of a turn are kept with the turn, so a conversation
     * opened again from Gesprekken still has them.
     */
    public function up(): void
    {
        Schema::create('assistant_spreadsheets', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->json('sheets');
            $table->timestamps();

            $table->index('created_at');
        });

        Schema::table('assistant_questions', function (Blueprint $table) {
            $table->json('downloads')->nullable()->after('choices');
        });
    }

    public function down(): void
    {
        Schema::table('assistant_questions', function (Blueprint $table) {
            $table->dropColumn('downloads');
        });

        Schema::dropIfExists('assistant_spreadsheets');
    }
};
