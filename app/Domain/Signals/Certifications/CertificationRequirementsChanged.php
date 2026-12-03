<?php

namespace App\Domain\Signals\Certifications;

use App\Domain\Signals\BaseSignal;
use App\Domain\Signals\Users\NameListChange;
use App\Models\Certification;
use App\Models\Product;
use Illuminate\Database\Eloquent\Model;

/**
 * Product types or products started or stopped asking for a certification on
 * their keuringen. Also lands on the products, which keep a timeline of their own.
 */
class CertificationRequirementsChanged extends BaseSignal
{
    public function __construct(
        public Certification $certification,
        public NameListChange $product_types,
        public NameListChange $products,
    ) {
        parent::__construct();
    }

    public static function key(): string
    {
        return 'certification.requirements_changed';
    }

    public static function label(): string
    {
        return 'Vereist voor gewijzigd';
    }

    public function subject(): Model
    {
        return $this->certification;
    }

    public function activityCategory(): string
    {
        return 'updated';
    }

    public function activityDescription(): ?string
    {
        $parts = array_filter([
            $this->product_types->isEmpty() ? null : 'producttypes ' . $this->product_types->sentence(),
            $this->products->isEmpty() ? null : 'producten ' . $this->products->sentence(),
        ]);

        return 'Certificering "' . $this->certification->name . '" vereist voor: ' . implode('; ', $parts);
    }

    public function changes(): array
    {
        return array_values(array_filter([
            $this->product_types->isEmpty() ? null : $this->product_types->change('product_types', 'Vereist voor producttypes'),
            $this->products->isEmpty() ? null : $this->products->change('products', 'Vereist voor producten'),
        ]));
    }

    /** @return array<int, Product> */
    public function activityContext(): array
    {
        $ids = [...$this->products->addedIds(), ...$this->products->removedIds()];

        return $ids === [] ? [] : Product::whereKey($ids)->get()->all();
    }
}
