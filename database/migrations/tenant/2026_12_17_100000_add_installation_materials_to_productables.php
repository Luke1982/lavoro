<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A product's materials come in two lists in the one table of what belongs with
 * it: the ones offered with it on a quote, and the ones needed to install it,
 * which are booked on the werkbon taak that delivers it. A material to install
 * may be left out when one or more of the product's optional parts come along:
 * a wall bracket is not needed when the floor stand or the ceiling mount is
 * delivered. Those parts are kept as the ids of their rows in this same table.
 *
 * An optional bundle part used to arrive with every taak for the bundle; it
 * now arrives only when it is ticked on the taak. The taken that exist keep
 * what they delivered: each is given a row for every optional part, as if
 * ticked.
 */
return new class extends Migration
{
    private const MATERIAL = 'App\\Models\\Material';

    private const PRODUCT = 'App\\Models\\Product';

    private const TASK = 'App\\Models\\ServiceOrderTaskInstance';

    public function up(): void
    {
        Schema::table('productables', function (Blueprint $table) {
            $table->string('purpose', 20)->nullable()->after('productable_id');
            $table->json('unless_productable_ids')->nullable()->after('purpose');
        });

        DB::table('productables')->where('productable_type', self::MATERIAL)->update(['purpose' => 'quote']);

        $now = now();

        DB::table('productables')->insertUsing(
            ['product_id', 'productable_type', 'productable_id', 'quantity', 'created_at', 'updated_at'],
            DB::table('service_order_task_instances as tasks')
                ->join('products', 'products.id', '=', 'tasks.product_id')
                ->join('productables as parts', 'parts.product_id', '=', 'tasks.product_id')
                ->where('products.bundle', true)
                ->where('parts.productable_type', self::PRODUCT)
                ->where('parts.is_required', false)
                ->where('parts.flex_quantity', false)
                ->whereNotExists(fn ($chosen) => $chosen->from('productables as chosen')
                    ->where('chosen.productable_type', self::TASK)
                    ->whereColumn('chosen.productable_id', 'tasks.id')
                    ->whereColumn('chosen.product_id', 'parts.productable_id'))
                ->selectRaw('parts.productable_id, ?, tasks.id, parts.quantity, ?, ?', [self::TASK, $now, $now])
                ->orderBy('tasks.id'),
        );
    }

    public function down(): void
    {
        DB::table('productables')
            ->where('productable_type', self::MATERIAL)
            ->where('purpose', 'installation')
            ->delete();

        Schema::table('productables', function (Blueprint $table) {
            $table->dropColumn(['purpose', 'unless_productable_ids']);
        });
    }
};
