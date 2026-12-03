<?php

namespace App\Domain\Signals\Users;

use App\Models\Certification;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Someone was certified for something, the date it runs out moved, or it was
 * taken away. Lands on the person and on the certification.
 */
class UserCertificationChanged extends UserSignal
{
    public function __construct(
        User $user,
        public Certification $certification,
        public bool $was_held,
        public ?string $previous_valid_until,
        public bool $is_held,
        public ?string $valid_until,
    ) {
        parent::__construct($user);
    }

    public static function granted(User $user, Certification $certification, ?string $valid_until): self
    {
        return new self($user, $certification, false, null, true, $valid_until);
    }

    public static function renewed(User $user, Certification $certification, ?string $previous_valid_until, ?string $valid_until): self
    {
        return new self($user, $certification, true, $previous_valid_until, true, $valid_until);
    }

    public static function revoked(User $user, Certification $certification, ?string $previous_valid_until): self
    {
        return new self($user, $certification, true, $previous_valid_until, false, null);
    }

    public static function key(): string
    {
        return 'user.certification_changed';
    }

    public static function label(): string
    {
        return 'Certificering gewijzigd';
    }

    public function activityCategory(): string
    {
        return 'updated';
    }

    protected function describe(): ?string
    {
        $certification = '"' . $this->certification->name . '"';

        return match (true) {
            !$this->is_held => 'Certificering ' . $certification . ' van ' . $this->user->name . ' ingetrokken',
            !$this->was_held => $this->user->name . ' is gecertificeerd voor ' . $certification
                . ', ' . lcfirst(self::validity($this->valid_until)),
            default => 'Certificering ' . $certification . ' van ' . $this->user->name
                . ' ' . lcfirst(self::validity($this->valid_until)),
        };
    }

    /**
     * The value is the sentence itself: a date alone cannot tell "held without an
     * end date" from "not held", and the trail drops a change whose two values match.
     */
    protected function describeChanges(): array
    {
        $before = $this->was_held ? self::validity($this->previous_valid_until) : null;
        $after = $this->is_held ? self::validity($this->valid_until) : null;

        return [[
            'field' => 'certification_' . $this->certification->id,
            'label' => 'Certificering ' . $this->certification->name,
            'old_value' => $before,
            'new_value' => $after,
            'old_label' => $before,
            'new_label' => $after,
        ]];
    }

    /** @return array<int, Certification> */
    public function activityContext(): array
    {
        return [$this->certification];
    }

    /** A certification is held for good, or up to and including a day. */
    private static function validity(?string $valid_until): string
    {
        return $valid_until === null
            ? 'Zonder einddatum'
            : 'Geldig tot ' . Carbon::parse($valid_until)->format('d-m-Y');
    }
}
