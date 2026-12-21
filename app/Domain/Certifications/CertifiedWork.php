<?php

namespace App\Domain\Certifications;

use App\Models\Asset;
use App\Models\Certification;
use App\Models\GeneralSetting;
use App\Models\Product;
use App\Models\ProductType;
use App\Models\ServiceJob;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Which certifications a keuring asks of whoever performs it, and whether the
 * company holds people to that. A machine asks for what its product asks for,
 * what its product type asks for, and what every type above that one asks for.
 * A bundle is performed as one, so each part asks for what any machine in the
 * bundle asks for.
 */
final class CertifiedWork
{
    public const SETTING = 'certifications_restrict_servicejobs';

    public static function restricts(): bool
    {
        return GeneralSetting::get(self::SETTING, '0') === '1';
    }

    public static function restrict(bool $restrict): void
    {
        GeneralSetting::set(self::SETTING, $restrict ? '1' : '0');
    }

    public static function allows(User $user, ServiceJob $service_job): bool
    {
        return !self::restricts() || self::missing($user, $service_job)->isEmpty();
    }

    /**
     * What the keuring asks for that this person does not hold, or held until a
     * day that has passed.
     *
     * @return Collection<int, Certification>
     */
    public static function missing(User $user, ServiceJob $service_job): Collection
    {
        $required = self::required($service_job);

        if ($required->isEmpty()) {
            return $required;
        }

        $held = $user->certifications()
            ->where(fn ($query) => $query->whereNull('certificationables.valid_until')
                ->orWhere('certificationables.valid_until', '>=', today()->toDateString()))
            ->pluck('certifications.id');

        return $required->whereNotIn('id', $held)->values();
    }

    /** @return Collection<int, Certification> */
    public static function required(ServiceJob $service_job): Collection
    {
        $bundle_id = $service_job->parent_service_job_id ?? $service_job->id;
        $asset_ids = ServiceJob::whereKey($bundle_id)->orWhere('parent_service_job_id', $bundle_id)->pluck('asset_id')->filter();
        $product_ids = Asset::whereIn('id', $asset_ids)->pluck('product_id')->filter()->unique();

        if ($product_ids->isEmpty()) {
            return collect();
        }

        $parents = ProductType::parentIds();
        $type_ids = Product::whereIn('id', $product_ids)->pluck('product_type_id')
            ->flatMap(fn (?int $type_id) => ProductType::chainUpFrom($type_id, $parents))
            ->unique();

        return Certification::whereHas('products', fn ($query) => $query->whereIn('products.id', $product_ids))
            ->orWhereHas('productTypes', fn ($query) => $query->whereIn('product_types.id', $type_ids))
            ->orderBy('name')
            ->get();
    }
}
