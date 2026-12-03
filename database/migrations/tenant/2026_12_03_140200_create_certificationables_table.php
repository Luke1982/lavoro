<?php

use App\Models\Certification;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The products and product types whose keuringen ask for a certification.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('certificationables', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(Certification::class)->constrained()->cascadeOnDelete();
            $table->morphs('certificationable', 'certificationables_morph_index');
            $table->timestamps();
            $table->unique(['certification_id', 'certificationable_type', 'certificationable_id'], 'certificationables_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('certificationables');
    }
};
