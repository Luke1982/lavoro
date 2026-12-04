<?php

namespace App\Http\Requests;

use App\Domain\Letterhead\Letterhead;
use App\Domain\Letterhead\LetterheadKind;
use Illuminate\Foundation\Http\FormRequest;

class LetterheadUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('manage', Letterhead::class);
    }

    public function rules(): array
    {
        return Letterhead::rules('layout', $this->kind());
    }

    public function attributes(): array
    {
        return Letterhead::attributes('layout', $this->kind());
    }

    public function messages(): array
    {
        return Letterhead::messages('layout', $this->kind());
    }

    private function kind(): LetterheadKind
    {
        return $this->route('kind');
    }
}
