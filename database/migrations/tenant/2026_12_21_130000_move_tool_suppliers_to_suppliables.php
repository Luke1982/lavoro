<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The supplier a tool was bought from is a row of suppliables, as the supplier
 * of a product or a material is, and not a column of the tool. The link was
 * never dated, so it moves without a date. Going back, a tool keeps the
 * supplier it was linked to first.
 */
return new class extends Migration
{
    private const TOOL = 'App\\Models\\Tool';

    public function up(): void
    {
        DB::table('suppliables')->insertUsing(
            ['supplier_id', 'suppliable_type', 'suppliable_id', 'created_at', 'updated_at'],
            DB::table('tools')
                ->whereNotNull('supplier_id')
                ->selectRaw('supplier_id, ?, id, null, null', [self::TOOL])
                ->orderBy('id'),
        );

        Schema::table('tools', function (Blueprint $table) {
            $table->dropConstrainedForeignId('supplier_id');
        });
    }

    public function down(): void
    {
        Schema::table('tools', function (Blueprint $table) {
            $table->foreignId('supplier_id')->nullable()->after('code')->constrained()->nullOnDelete();
        });

        DB::table('tools')->update([
            'supplier_id' => DB::table('suppliables')
                ->select('supplier_id')
                ->where('suppliable_type', self::TOOL)
                ->whereColumn('suppliable_id', 'tools.id')
                ->orderBy('id')
                ->limit(1),
        ]);

        DB::table('suppliables')->where('suppliable_type', self::TOOL)->delete();
    }
};
