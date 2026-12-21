<?php

namespace App\Models\Traits;

use App\Actions\Suppliers\SupplierLinkAction;
use App\Models\Supplier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphToMany;

/**
 * Something bought from suppliers: a product, a material or a tool, linked to
 * each supplier by a row of suppliables with the supplier's article number and
 * whether it is the preferred one. Deleted, it is taken off its suppliers one
 * by one, so each of them says so: the database knows nothing of a morph pivot
 * and would leave the rows behind.
 *
 * @mixin Model
 *
 * @method static void deleting(callable $callback)
 */
trait HasSuppliers
{
    /**
     * The suppliers it was bought from at the moment it was deleted, read just
     * before its links to them were taken off.
     *
     * @var array<int, Supplier>
     */
    private array $suppliers_before_delete = [];

    public static function bootHasSuppliers(): void
    {
        static::deleting(function (self $record): void {
            $links = app(SupplierLinkAction::class);
            $record->suppliers_before_delete = $record->suppliers()->get()->all();

            foreach ($record->suppliers_before_delete as $supplier) {
                $links->unlink($record, $supplier);
            }
        });
    }

    public function suppliers(): MorphToMany
    {
        return $this->morphToMany(Supplier::class, 'suppliable')
            ->withPivot('article_number', 'is_preferred')
            ->withTimestamps();
    }

    /**
     * Who it was bought from when it was deleted, empty for a record that was
     * not: its deletion also lands on their timelines.
     *
     * @return array<int, Supplier>
     */
    public function suppliersBeforeDelete(): array
    {
        return $this->suppliers_before_delete;
    }
}
