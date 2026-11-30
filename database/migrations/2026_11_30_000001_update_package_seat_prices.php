<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    protected $connection = 'central';

    /** Enterprise keeps what it had: € 9,50 and € 6,50. */
    private const PRICES = [
        'starter' => ['extra_field_cents' => 1500, 'extra_office_cents' => 4650],
        'team' => ['extra_field_cents' => 1450, 'extra_office_cents' => 3300],
        'business' => ['extra_field_cents' => 1350, 'extra_office_cents' => 2550],
    ];

    private const PREVIOUS = [
        'starter' => ['extra_field_cents' => 1200, 'extra_office_cents' => 800],
        'team' => ['extra_field_cents' => 1100, 'extra_office_cents' => 750],
        'business' => ['extra_field_cents' => 1000, 'extra_office_cents' => 700],
    ];

    public function up(): void
    {
        $this->apply(self::PRICES);
    }

    public function down(): void
    {
        $this->apply(self::PREVIOUS);
    }

    private function apply(array $prices): void
    {
        foreach ($prices as $key => $values) {
            DB::connection('central')->table('packages')
                ->where('key', $key)
                ->update($values + ['updated_at' => now()]);
        }
    }
};
