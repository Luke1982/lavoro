<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A certification linked to the person who holds it is a row of
 * certificationables, as a certification linked to the products and product
 * types that ask for it already is, and not a userables row of type
 * 'certified'. Until when it is held moves with it, and userables gives up the
 * column only those rows used.
 */
return new class extends Migration
{
    private const CERTIFICATION = 'App\\Models\\Certification';

    private const USER = 'App\\Models\\User';

    private const TYPE = 'certified';

    public function up(): void
    {
        Schema::table('certificationables', function (Blueprint $table) {
            $table->date('valid_until')->nullable()->after('certificationable_id');
        });

        $held = DB::table('userables')
            ->where('userable_type', self::CERTIFICATION)
            ->where('type', self::TYPE);

        DB::table('certificationables')->insertUsing(
            ['certification_id', 'certificationable_type', 'certificationable_id', 'valid_until', 'created_at', 'updated_at'],
            (clone $held)
                ->whereIn('userable_id', DB::table('certifications')->select('id'))
                ->selectRaw('userable_id, ?, user_id, valid_until, created_at, updated_at', [self::USER])
                ->orderBy('id'),
        );

        (clone $held)->delete();

        Schema::table('userables', function (Blueprint $table) {
            $table->dropColumn('valid_until');
        });
    }

    public function down(): void
    {
        Schema::table('userables', function (Blueprint $table) {
            $table->date('valid_until')->nullable()->after('breaktime');
        });

        DB::table('userables')->insertUsing(
            ['user_id', 'userable_type', 'userable_id', 'type', 'valid_until', 'created_at', 'updated_at'],
            DB::table('certificationables')
                ->where('certificationable_type', self::USER)
                ->whereIn('certificationable_id', DB::table('users')->select('id'))
                ->selectRaw('certificationable_id, ?, certification_id, ?, valid_until, created_at, updated_at', [self::CERTIFICATION, self::TYPE])
                ->orderBy('id'),
        );

        DB::table('certificationables')->where('certificationable_type', self::USER)->delete();

        Schema::table('certificationables', function (Blueprint $table) {
            $table->dropColumn('valid_until');
        });
    }
};
