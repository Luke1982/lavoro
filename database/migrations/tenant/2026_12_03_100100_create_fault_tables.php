<?php

use App\Models\FaultGroup;
use App\Models\FaultSet;
use App\Models\ServiceCheck;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Sets of maximum faults for numeric keurpunten, each for one or more product
     * types (through producttypeables, as keurpunten are), drawn on a canvas under
     * Keurpunten: groups that give every keurpunt inside them the same fault, the
     * keurpunten themselves (where they lie, which group holds them, their own
     * fault for when they stand alone), comparisons between two loose keurpunten
     * or two groups, and the rules that make up each fault.
     */
    public function up(): void
    {
        Schema::create('fault_sets', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('fault_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(FaultSet::class)->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('combine', 20)->default('strictest');
            $table->integer('x')->default(0);
            $table->integer('y')->default(0);
            $table->unsignedInteger('width')->default(360);
            $table->unsignedInteger('height')->default(200);
            $table->unsignedTinyInteger('tint')->default(0);
            $table->timestamps();
        });

        Schema::create('fault_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(FaultSet::class)->constrained()->cascadeOnDelete();
            $table->foreignIdFor(ServiceCheck::class)->constrained()->cascadeOnDelete();
            $table->foreignIdFor(FaultGroup::class)->nullable()->constrained()->nullOnDelete();
            $table->string('combine', 20)->default('strictest');
            $table->integer('x')->default(0);
            $table->integer('y')->default(0);
            $table->timestamps();

            $table->unique(['fault_set_id', 'service_check_id']);
        });

        Schema::create('fault_comparisons', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(FaultSet::class)->constrained()->cascadeOnDelete();
            $table->morphs('first');
            $table->morphs('second');
            $table->string('combine', 20)->default('strictest');
            $table->timestamps();
        });

        Schema::create('fault_rules', function (Blueprint $table) {
            $table->id();
            $table->morphs('ruleable');
            $table->string('kind', 20);
            $table->decimal('value', 16, 4);
            $table->unsignedInteger('order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fault_rules');
        Schema::dropIfExists('fault_comparisons');
        Schema::dropIfExists('fault_checks');
        Schema::dropIfExists('fault_groups');
        DB::table('producttypeables')->where('producttypeable_type', FaultSet::class)->delete();
        Schema::dropIfExists('fault_sets');
    }
};
