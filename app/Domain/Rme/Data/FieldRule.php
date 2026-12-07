<?php

namespace App\Domain\Rme\Data;

use Closure;

/**
 * What one way of reaching RME asks of one field of an RmeRecord: whether it must
 * be there, how long it may be, which characters it may hold, how it is written,
 * and where it goes (a position in a WEBREB line, a path in an API message).
 *
 * The value is worked out once, by value(), and both the check before sending
 * (RecordCheck) and the writer use it: what was checked is what is sent.
 */
final class FieldRule
{
    private bool $required = true;

    private ?int $max = null;

    private ?string $pattern = null;

    private ?string $pattern_message = null;

    private ?Closure $read = null;

    private ?Closure $write = null;

    private ?string $path = null;

    private bool $integer = false;

    private function __construct(public readonly string $field) {}

    public static function for(string $field, ?int $max = null): self
    {
        $rule = new self($field);
        $rule->max = $max;

        return $rule;
    }

    public function optional(): self
    {
        $this->required = false;

        return $this;
    }

    /** The written value as a whole must match; $message names what is wrong with it. */
    public function allowing(string $pattern, string $message): self
    {
        $this->pattern = $pattern;
        $this->pattern_message = $message;

        return $this;
    }

    /** @param  Closure(RmeRecord): (string|int|null)  $read */
    public function reading(Closure $read): self
    {
        $this->read = $read;

        return $this;
    }

    /** @param  Closure(string): string  $write */
    public function writing(Closure $write): self
    {
        $this->write = $write;

        return $this;
    }

    public function at(string $path): self
    {
        $this->path = $path;

        return $this;
    }

    public function asInteger(): self
    {
        $this->integer = true;

        return $this;
    }

    public function value(RmeRecord $record): string
    {
        $raw = $this->read ? ($this->read)($record) : $record->{$this->field};
        $value = trim((string) $raw);

        return $this->write && $value !== '' ? ($this->write)($value) : $value;
    }

    /** As it goes into a structured message: an integer where the other side wants one, nothing when empty. */
    public function typedValue(RmeRecord $record): string|int|null
    {
        $value = $this->value($record);

        return match (true) {
            $value === '' => null,
            $this->integer => (int) $value,
            default => $value,
        };
    }

    public function max(): ?int
    {
        return $this->max;
    }

    public function path(): ?string
    {
        return $this->path;
    }

    /** Why the value cannot go, or null when it can. */
    public function problem(RmeRecord $record): ?string
    {
        $value = $this->value($record);
        $label = RecordFields::label($this->field);

        return match (true) {
            $value === '' => $this->required ? RecordFields::missing($this->field) : null,
            $this->max !== null && mb_strlen($value) > $this->max => $label . ' "' . $value . '" is langer dan de '
                . $this->max . ' tekens die RME toestaat.',
            $this->pattern !== null && !preg_match($this->pattern, $value) => $label . ' "' . $value . '" '
                . $this->pattern_message,
            default => null,
        };
    }
}
