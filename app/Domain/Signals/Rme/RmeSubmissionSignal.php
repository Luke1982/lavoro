<?php

namespace App\Domain\Signals\Rme;

use App\Domain\Signals\BaseSignal;
use App\Models\Rme\RmeSubmission;
use Illuminate\Database\Eloquent\Model;

/**
 * Something happened on one keuring's way to RME. Told on the keuring itself (the
 * RME page opens its history), on the machine, where someone looks for "is this one
 * in RME", and on its customer and werkbon, where someone asks why the garage's
 * meetmiddel is not in the register.
 *
 * Raised after the submission was saved: the status it had before is read from the
 * save, so each fact also says where the keuring went from and to.
 */
abstract class RmeSubmissionSignal extends BaseSignal
{
    use ReadsStatusBefore;

    private ?string $from;

    public function __construct(public RmeSubmission $submission)
    {
        parent::__construct();

        $this->from = self::statusBefore($submission);
    }

    /** What happened, as the timeline finishes the sentence: 'verstuurd naar RME'. */
    abstract protected function happened(): string;

    /** The status it ends in; null when the keuring leaves the queue. */
    protected function to(): ?string
    {
        return $this->submission->status;
    }

    public function subject(): Model
    {
        return $this->submission->asset ?? $this->submission;
    }

    public function activityCategory(): string
    {
        return 'status';
    }

    public function activityContext(): array
    {
        return array_values(array_filter([
            $this->submission->exists ? $this->submission : null,
            $this->submission->asset?->resolvedCustomer(),
            $this->submission->serviceJob?->serviceOrder,
        ]));
    }

    public function activityMetadata(): ?array
    {
        $label = $this->submission->asset?->historyLabel();

        return $label === null ? null : ['subject_label' => $label];
    }

    public function activityDescription(): ?string
    {
        return ($this->submission->process?->label() ?? 'Keuring') . ' ' . $this->happened();
    }

    public function changes(): array
    {
        if ($this->from === $this->to()) {
            return [];
        }

        return [[
            'field' => 'rme_status',
            'label' => 'RME',
            'old_value' => $this->from,
            'new_value' => $this->to(),
            'old_label' => RmeSubmission::LABELS[$this->from] ?? null,
            'new_label' => RmeSubmission::LABELS[$this->to()] ?? null,
        ]];
    }
}
