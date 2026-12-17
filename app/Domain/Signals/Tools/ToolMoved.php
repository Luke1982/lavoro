<?php

namespace App\Domain\Signals\Tools;

use App\Domain\Signals\BaseSignal;
use App\Models\Tool;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Model;

/**
 * A tool was loaded into a vehicle, unloaded from one, or moved from one
 * vehicle to another, from whichever screen. On the tool and on both vehicles.
 * Holds the vehicles themselves, so their names survive when one of them is
 * deleted later.
 */
class ToolMoved extends BaseSignal
{
    public function __construct(public Tool $tool, public ?Vehicle $from, public ?Vehicle $to)
    {
        parent::__construct();
    }

    public static function key(): string
    {
        return 'tool.moved';
    }

    public static function label(): string
    {
        return 'Gereedschap in- of uitgeladen';
    }

    public static function coveredFields(): array
    {
        return ['vehicle_id'];
    }

    public function subject(): Model
    {
        return $this->tool;
    }

    public function activityCategory(): string
    {
        return 'updated';
    }

    public function activityDescription(): ?string
    {
        $tool = 'Gereedschap "' . $this->tool->name . '"';

        return match (true) {
            $this->from === null => $tool . ' ingeladen in ' . $this->to?->name,
            $this->to === null => $tool . ' uitgeladen uit ' . $this->from->name,
            default => $tool . ' verplaatst van ' . $this->from->name . ' naar ' . $this->to->name,
        };
    }

    public function changes(): array
    {
        return [[
            'field' => 'vehicle_id',
            'label' => 'Voertuig',
            'old_value' => $this->from?->id === null ? null : (string) $this->from->id,
            'new_value' => $this->to?->id === null ? null : (string) $this->to->id,
            'old_label' => $this->from?->name,
            'new_label' => $this->to?->name,
        ]];
    }

    /** @return array<int, Vehicle> */
    public function activityContext(): array
    {
        return array_values(array_filter([$this->from, $this->to]));
    }

    /** Whoever may read tools reads where they went, as with the rest of a tool's history. */
    public function requiredPermission(): ?string
    {
        return 'tool.read';
    }
}
