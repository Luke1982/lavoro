<?php

namespace App\Http\Requests\Dashboard;

use App\Domain\Dashboard\DashboardWidgets;
use App\Models\DashboardLayout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The whole layout at once, as the grid holds it after a drag, a resize, a tile
 * taken off or one put on. Only tiles this person may see are accepted: the
 * library offers no others, and a layout sent by hand gets no further.
 */
class DashboardLayoutUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', DashboardLayout::class);
    }

    public function rules(): array
    {
        $widgets = app(DashboardWidgets::class);

        return [
            'tiles' => ['present', 'array', 'max:' . count(DashboardWidgets::WIDGETS)],
            'tiles.*.key' => ['required', 'string', 'distinct', Rule::in($widgets->availableKeys($this->user()))],
            'tiles.*.x' => ['required', 'integer', 'min:0', 'max:' . (DashboardWidgets::COLUMNS - 1)],
            'tiles.*.y' => ['required', 'integer', 'min:0', 'max:' . DashboardWidgets::MAX_ROW],
            'tiles.*.w' => ['required', 'integer', 'min:1', 'max:' . DashboardWidgets::COLUMNS],
            'tiles.*.h' => ['required', 'integer', 'min:1', 'max:' . DashboardWidgets::MAX_HEIGHT],
        ];
    }

    public function messages(): array
    {
        return [
            'tiles.*.key.in' => 'Deze tegel mag je niet op je dashboard zetten.',
            'tiles.*.key.distinct' => 'Deze tegel staat al op je dashboard.',
        ];
    }

    /**
     * A tile has to fit inside the grid and be at least as large as it can be
     * drawn: the grid stops a drag at both, so only a hand-made request trips this.
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                foreach ($this->input('tiles', []) as $index => $tile) {
                    $widget = DashboardWidgets::WIDGETS[$tile['key'] ?? ''] ?? null;

                    if (!$widget || !is_numeric($tile['x'] ?? null) || !is_numeric($tile['w'] ?? null) || !is_numeric($tile['h'] ?? null)) {
                        continue;
                    }

                    if ((int) $tile['x'] + (int) $tile['w'] > DashboardWidgets::COLUMNS) {
                        $validator->errors()->add('tiles.' . $index . '.w', 'Deze tegel steekt buiten het dashboard.');
                    }

                    if ((int) $tile['w'] < $widget['min'][0] || (int) $tile['h'] < $widget['min'][1]) {
                        $validator->errors()->add('tiles.' . $index . '.w', 'Deze tegel is kleiner dan hij getekend kan worden.');
                    }
                }
            },
        ];
    }

    /** @return array<int, array{key: string, x: int, y: int, w: int, h: int}> */
    public function tiles(): array
    {
        return array_map(fn (array $tile) => [
            'key' => (string) $tile['key'],
            'x' => (int) $tile['x'],
            'y' => (int) $tile['y'],
            'w' => (int) $tile['w'],
            'h' => (int) $tile['h'],
        ], $this->validated('tiles'));
    }
}
