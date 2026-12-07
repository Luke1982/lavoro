<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Support\ModuleSchemas;
use Illuminate\Console\Command;
use Throwable;

/**
 * tenants:migrate for the tables that belong to a module: every customer gets the
 * migrations of the modules they have, and nobody else's. Part of every deploy,
 * right after tenants:migrate.
 *
 * Fails as a whole when one customer fails, after trying the others: a deploy that
 * reports success while one customer's module tables stayed behind leaves that
 * customer's keuringen failing until someone reads the log.
 */
class MigrateModuleSchemas extends Command
{
    protected $signature = 'tenants:migrate-modules {--tenants=* : Only these tenant ids}';

    protected $description = 'Creates and updates the tables of the modules each tenant has';

    public function handle(): int
    {
        $failed = 0;

        $tenants = Tenant::on('central')
            ->when($this->option('tenants'), fn ($query, $ids) => $query->whereIn('id', $ids))
            ->orderBy('name')->get();

        foreach ($tenants as $tenant) {
            try {
                $modules = ModuleSchemas::install($tenant);

                if ($modules !== []) {
                    $this->line('  ' . $tenant->name . ': ' . implode(', ', $modules));
                }
            } catch (Throwable $e) {
                $failed++;
                $this->error('  ' . $tenant->name . ': ' . $e->getMessage());
            }
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
