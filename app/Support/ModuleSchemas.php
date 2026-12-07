<?php

namespace App\Support;

use App\Exceptions\Refusal;
use App\Models\Tenant;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * Tables a customer only has while they have the module.
 *
 * database/migrations/tenant/ runs for every customer. A module whose tables are
 * no business of anyone without it keeps them in database/migrations/modules/<key>/,
 * and they are created in the customer's own database when the module is switched
 * on. Switching it off leaves them: what a customer sent to the RDW is their record,
 * and switching the module back on finds it again.
 *
 * Run from every place a module is switched on (the panel, tenant:modules, a new
 * customer) and from the deploy (tenants:migrate-modules), which brings forward the
 * migrations a module gains later. The doctor reports a customer whose tables are
 * behind.
 */
final class ModuleSchemas
{
    /** Per module, the folder of its own migrations. */
    public const PATHS = [
        'rme' => 'database/migrations/modules/rme',
    ];

    /**
     * Brings the tables of every module the customer has up to date.
     *
     * Artisan::call returns the exit code instead of throwing, and nobody saw it the
     * last time a step relied on that; a failure here is said out loud.
     *
     * @return array<int, string> the modules whose tables were brought up to date
     */
    public static function install(Tenant $tenant): array
    {
        $modules = self::modulesWithTablesOf($tenant);

        if ($modules === []) {
            return [];
        }

        Tenancy::within($tenant, function () use ($modules) {
            foreach ($modules as $module) {
                $exit_code = Artisan::call('migrate', [
                    '--database' => 'tenant',
                    '--path' => self::PATHS[$module],
                    '--force' => true,
                ]);

                if ($exit_code !== 0) {
                    throw new Refusal('De tabellen van de module ' . $module . ' konden niet worden aangemaakt: '
                        . trim(Artisan::output()));
                }
            }
        });

        return $modules;
    }

    /**
     * The module migrations this customer has not run yet. Asked in the customer's
     * own context, as the doctor does.
     *
     * @return array<int, string>
     */
    public static function pending(Tenant $tenant): array
    {
        $ran = DB::connection('tenant')->table('migrations')->pluck('migration')->all();
        $pending = [];

        foreach (self::modulesWithTablesOf($tenant) as $module) {
            foreach (glob(base_path(self::PATHS[$module]) . '/*.php') as $file) {
                $name = basename($file, '.php');

                if (!in_array($name, $ran, true)) {
                    $pending[] = $module . '/' . $name;
                }
            }
        }

        return $pending;
    }

    /** @return array<int, string> */
    private static function modulesWithTablesOf(Tenant $tenant): array
    {
        return array_values(array_intersect(array_keys(self::PATHS), $tenant->modules ?? []));
    }
}
