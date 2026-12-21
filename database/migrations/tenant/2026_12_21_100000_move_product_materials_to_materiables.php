<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A material linked to a product is a row of materiables, as a material on a
 * werkbon is, and not a row of productables, which links a product to a record:
 * a part to its bundle, the parts a werkbon taak delivers. The product's two
 * lists move over, told apart by type: 'quote' for what comes along on a quote,
 * 'installation' for what it takes to install it. A row whose material no
 * longer exists is not carried over: no list showed it. productables gives up
 * the columns only those rows used, and counts whole pieces again.
 */
return new class extends Migration
{
    private const MATERIAL = 'App\\Models\\Material';

    private const PRODUCT = 'App\\Models\\Product';

    public function up(): void
    {
        Schema::table('materiables', function (Blueprint $table) {
            $table->string('type', 20)->nullable()->after('materiable_id');
            $table->json('unless_productable_ids')->nullable()->after('type');
            $table->string('prompt', 20)->nullable()->after('unforseen');
            $table->unsignedInteger('position')->default(0)->after('prompt');
        });

        DB::table('materiables')->insertUsing(
            ['material_id', 'materiable_type', 'materiable_id', 'type', 'unless_productable_ids', 'quantity', 'material_unit_id', 'prompt', 'position', 'created_at', 'updated_at'],
            DB::table('productables')
                ->where('productable_type', self::MATERIAL)
                ->whereIn('productable_id', DB::table('materials')->select('id'))
                ->selectRaw(
                    "productable_id, ?, product_id, coalesce(purpose, 'quote'), unless_productable_ids, quantity, material_unit_id, prompt, position, created_at, updated_at",
                    [self::PRODUCT],
                )
                ->orderBy('id'),
        );

        DB::table('productables')->where('productable_type', self::MATERIAL)->delete();

        Schema::table('productables', function (Blueprint $table) {
            $table->dropConstrainedForeignId('material_unit_id');
            $table->dropColumn(['purpose', 'unless_productable_ids', 'prompt', 'position']);
            $table->unsignedInteger('quantity')->default(1)->change();
        });
    }

    public function down(): void
    {
        Schema::table('productables', function (Blueprint $table) {
            $table->decimal('quantity', 10, 2)->default(1)->change();
            $table->string('purpose', 20)->nullable()->after('productable_id');
            $table->json('unless_productable_ids')->nullable()->after('purpose');
            $table->foreignId('material_unit_id')->nullable()->after('quantity')->constrained()->nullOnDelete();
            $table->string('prompt', 20)->nullable()->after('flex_quantity');
            $table->unsignedInteger('position')->default(0)->after('prompt');
        });

        DB::table('productables')->insertUsing(
            ['product_id', 'productable_type', 'productable_id', 'purpose', 'unless_productable_ids', 'quantity', 'material_unit_id', 'prompt', 'position', 'created_at', 'updated_at'],
            DB::table('materiables')
                ->where('materiable_type', self::PRODUCT)
                ->whereIn('materiable_id', DB::table('products')->select('id'))
                ->selectRaw(
                    'materiable_id, ?, material_id, type, unless_productable_ids, quantity, material_unit_id, prompt, position, created_at, updated_at',
                    [self::MATERIAL],
                )
                ->orderBy('id'),
        );

        DB::table('materiables')->where('materiable_type', self::PRODUCT)->delete();

        Schema::table('materiables', function (Blueprint $table) {
            $table->dropColumn(['type', 'unless_productable_ids', 'prompt', 'position']);
        });
    }
};
