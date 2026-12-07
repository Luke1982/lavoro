<?php

namespace App\Http\Requests;

use App\Domain\ModuleFields\ModuleBlock;
use App\Domain\ModuleFields\ModuleBlocks;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Saves fields of a module block. The block says who may and what is valid; a
 * block of a module the customer does not have, or a record that is not there,
 * is not found.
 */
class ModuleFieldUpdateRequest extends FormRequest
{
    private ?ModuleBlock $block = null;

    private ?Model $record = null;

    public function block(): ModuleBlock
    {
        return $this->block ??= ModuleBlocks::find((string) $this->route('block')) ?? abort(404);
    }

    public function record(): Model
    {
        return $this->record ??= $this->block()->find((string) $this->route('record')) ?? abort(404);
    }

    protected function prepareForValidation(): void
    {
        $this->replace($this->block()->prepare($this->all()));
    }

    public function authorize(): bool
    {
        return $this->block()->canUpdate($this->user(), $this->record());
    }

    public function rules(): array
    {
        return $this->block()->rules($this->record());
    }

    public function messages(): array
    {
        return $this->block()->messages();
    }

    public function attributes(): array
    {
        return $this->block()->attributes();
    }
}
