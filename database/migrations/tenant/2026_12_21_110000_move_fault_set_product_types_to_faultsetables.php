<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A fault set linked to a product type is a row of faultsetables, as a fault set
 * linked to a single product already is, and not a row of producttypeables, which
 * links a product type to what is defined per type (keurpunten, attributes). A
 * product type is judged by one set: should it have been linked to two, the
 * oldest set keeps it, as faultsetables allows one set per record. These links
 * were never dated, so they move without a date.
 */
return new class extends Migration
{
    private const FAULT_SET = 'App\\Models\\FaultSet';

    private const PRODUCT_TYPE = 'App\\Models\\ProductType';

    public function up(): void
    {
        DB::table('faultsetables')->insertUsing(
            ['fault_set_id', 'faultsetable_type', 'faultsetable_id', 'created_at', 'updated_at'],
            DB::table('producttypeables')
                ->where('producttypeable_type', self::FAULT_SET)
                ->whereIn('producttypeable_id', DB::table('fault_sets')->select('id'))
                ->groupBy('product_type_id')
                ->selectRaw('min(producttypeable_id), ?, product_type_id, null, null', [self::PRODUCT_TYPE])
                ->orderBy('product_type_id'),
        );

        DB::table('producttypeables')->where('producttypeable_type', self::FAULT_SET)->delete();
    }

    public function down(): void
    {
        DB::table('producttypeables')->insertUsing(
            ['product_type_id', 'producttypeable_type', 'producttypeable_id', 'created_at', 'updated_at'],
            DB::table('faultsetables')
                ->where('faultsetable_type', self::PRODUCT_TYPE)
                ->whereIn('faultsetable_id', DB::table('product_types')->select('id'))
                ->selectRaw('faultsetable_id, ?, fault_set_id, created_at, updated_at', [self::FAULT_SET])
                ->orderBy('id'),
        );

        DB::table('faultsetables')->where('faultsetable_type', self::PRODUCT_TYPE)->delete();
    }
};
