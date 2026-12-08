<?php

namespace App\Domain\Signals\Rme;

use App\Domain\Signals\BaseSignal;
use App\Models\Rme\RmeBatch;
use App\Support\Counted;
use Illuminate\Database\Eloquent\Model;

/**
 * Something happened to one file for RME: it was made, it went, RME answered it.
 * Told on the file itself, which the RME page opens with its history; what became
 * of each keuring in it is told on that keuring (RmeSubmissionSignal).
 *
 * Raised after the file was saved: the status it had before is read from the save,
 * so each fact also says where the file went from and to.
 */
abstract class RmeBatchSignal extends BaseSignal
{
    use ReadsStatusBefore;

    private ?string $from;

    public function __construct(public RmeBatch $batch)
    {
        parent::__construct();

        $this->from = self::statusBefore($batch);
    }

    /** What happened, as the timeline finishes the sentence after the file's name. */
    abstract protected function happened(): string;

    public function subject(): Model
    {
        return $this->batch;
    }

    public function activityCategory(): string
    {
        return 'status';
    }

    public function activityMetadata(): ?array
    {
        return ['subject_label' => $this->batch->historyLabel()];
    }

    public function activityDescription(): ?string
    {
        return 'Bestand ' . $this->batch->filename
            . ' (' . Counted::of((int) $this->batch->record_count, 'keuring', 'keuringen') . ') ' . $this->happened();
    }

    public function changes(): array
    {
        $to = $this->batch->status;

        if ($this->from === $to) {
            return [];
        }

        return [[
            'field' => 'rme_status',
            'label' => 'RME',
            'old_value' => $this->from,
            'new_value' => $to,
            'old_label' => RmeBatch::LABELS[$this->from] ?? null,
            'new_label' => RmeBatch::LABELS[$to] ?? null,
        ]];
    }
}
