<?php

namespace App\Domain\Assistant\Actions;

/**
 * What a route answered: done, with the screen's own message when it gave one,
 * or refused, with the form's own Dutch messages per field. A rehearsal adds
 * what would have happened, and whether it called another service, whose real
 * answer it could not have had.
 */
final class Outcome
{
    /**
     * @param  array<string, array<int, string>>  $errors
     * @param  array<int, string>  $effects
     */
    private function __construct(
        public readonly bool $done,
        public readonly ?string $message,
        public readonly array $errors = [],
        public readonly array $effects = [],
        public readonly bool $contacted = false,
    ) {}

    public static function done(?string $message): self
    {
        return new self(true, $message);
    }

    /** @param  array<string, array<int, string>>  $errors */
    public static function refused(string $message, array $errors = []): self
    {
        return new self(false, $message, $errors);
    }

    /** @param  array<int, string>  $effects */
    public function with(array $effects, bool $contacted = false): self
    {
        return new self($this->done, $this->message, $this->errors, $effects, $contacted);
    }

    /**
     * Whether the person may be asked to confirm: it went through, or it only
     * failed on an answer from another service that the rehearsal made up. The
     * form's own refusal always stands.
     */
    public function confirmable(): bool
    {
        return $this->done || ($this->contacted && $this->errors === []);
    }

    /** The refusal in one sentence: the form's messages, or its summary. */
    public function complaint(): string
    {
        $messages = array_merge(...array_values(array_map(fn ($list) => (array) $list, $this->errors)));

        return $messages === [] ? (string) $this->message : implode(' ', $messages);
    }
}
