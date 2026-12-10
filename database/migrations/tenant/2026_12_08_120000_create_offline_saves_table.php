<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every save a phone made without internet and sent later, by the id the phone
 * gave it. A phone that loses the connection while the answer is under way
 * cannot tell whether the save arrived, so it sends it again; this table is
 * how the second one is recognised and not carried out twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offline_saves', function (Blueprint $table) {
            $table->id();
            $table->uuid('save_id')->unique();
            $table->foreignIdFor(User::class)->nullable()->constrained()->nullOnDelete();
            $table->string('method', 10);
            $table->string('path');
            $table->timestamp('performed_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offline_saves');
    }
};
