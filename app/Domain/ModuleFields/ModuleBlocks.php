<?php

namespace App\Domain\ModuleFields;

use App\Domain\Rme\Blocks\RmeAssetBlock;
use App\Domain\Rme\Blocks\RmeCustomerBlock;
use App\Domain\Rme\Blocks\RmeProductBlock;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Every block a module adds to a record's page. A new branch module lists its
 * blocks here; the pages pick them up from the moduleBlocks prop.
 */
final class ModuleBlocks
{
    /** @var array<int, class-string<ModuleBlock>> */
    private const BLOCKS = [
        RmeCustomerBlock::class,
        RmeProductBlock::class,
        RmeAssetBlock::class,
    ];

    /**
     * The blocks for this record that the customer has and the user may see, ready
     * for the page.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function for(Model $record, User $user): array
    {
        return collect(self::active())
            ->filter(fn (ModuleBlock $block) => is_a($record, $block->model()))
            ->filter(fn (ModuleBlock $block) => $block->appliesTo($record) && $block->canView($user, $record))
            ->map(fn (ModuleBlock $block) => $block->toArray($record, $user))
            ->values()
            ->all();
    }

    /** A block by its key, only when the customer has its module. */
    public static function find(string $key): ?ModuleBlock
    {
        foreach (self::active() as $block) {
            if ($block->key() === $key) {
                return $block;
            }
        }

        return null;
    }

    /** @return array<int, ModuleBlock> */
    private static function active(): array
    {
        if (!tenancy()->initialized) {
            return [];
        }

        return array_values(array_filter(
            array_map(fn (string $class) => app($class), self::BLOCKS),
            fn (ModuleBlock $block) => tenancy()->tenant->hasModule($block->module()),
        ));
    }
}
