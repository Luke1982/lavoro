<?php

namespace App\Domain\ModuleFields;

use Illuminate\Contracts\Support\Arrayable;

/**
 * One field of a module block, as the page draws it: what it is called, how it is
 * edited and what it holds now. The page knows nothing of the module behind it.
 *
 * @implements Arrayable<string, mixed>
 */
final class ModuleField implements Arrayable
{
    /** @param  array<int, array{id: string|int, name: string}>  $options */
    private function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly string $type,
        public readonly mixed $value,
        private array $options = [],
        private string $placeholder = 'Nog niet ingesteld',
        private ?string $help = null,
        private bool $nullable = true,
    ) {}

    public static function text(string $key, string $label, ?string $value): self
    {
        return new self($key, $label, 'text', $value);
    }

    public static function date(string $key, string $label, ?string $value): self
    {
        return new self($key, $label, 'date', $value);
    }

    public static function boolean(string $key, string $label, bool $value): self
    {
        return new self($key, $label, 'boolean', $value, nullable: false);
    }

    /** @param  array<int, array{id: string|int, name: string}>  $options */
    public static function select(string $key, string $label, string|int|null $value, array $options): self
    {
        return new self($key, $label, 'select', $value, $options);
    }

    public function placeholder(string $placeholder): self
    {
        $this->placeholder = $placeholder;

        return $this;
    }

    public function help(string $help): self
    {
        $this->help = $help;

        return $this;
    }

    public function required(): self
    {
        $this->nullable = false;

        return $this;
    }

    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'label' => $this->label,
            'type' => $this->type,
            'value' => $this->value,
            'options' => $this->options,
            'placeholder' => $this->placeholder,
            'help' => $this->help,
            'nullable' => $this->nullable,
        ];
    }
}
