<?php

namespace App\Http\Requests;

use App\Models\ServiceOrderTaskInstance;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ServiceOrderTaskInstanceToggleRequest extends FormRequest
{
    public function authorize(): Response
    {
        $task = $this->task();

        $with_machines = $this->reopens() && $task->assets()->exists();

        return Gate::inspect($with_machines ? 'reopenWithMachines' : 'toggle', $task);
    }

    /**
     * Which of the machines this taak registered go again; none when left out. Only
     * when a completed taak is reopened: that is the step reopenWithMachines guards.
     */
    public function rules(): array
    {
        return [
            'is_complete' => ['required', 'boolean'],
            'delete_asset_ids' => [Rule::prohibitedIf(fn () => !$this->reopens()), 'array'],
            'delete_asset_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('assets', 'id')->where('service_order_task_instance_id', $this->task()->id),
            ],
        ];
    }

    private function reopens(): bool
    {
        return $this->task()->is_complete && !$this->boolean('is_complete');
    }

    private function task(): ServiceOrderTaskInstance
    {
        return $this->route('serviceordertaskinstance');
    }
}
