<?php

namespace App\Http\Requests;

use App\Actions\ServiceOrders\CopyServiceOrderAction;
use App\Models\ServiceOrder;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class ServiceOrderCopyRequest extends FormRequest
{
    /**
     * Copying asks for the right to make werkbonnen; cancelling the open tasks on the
     * original as well asks for the right to cancel each of them.
     */
    public function authorize(): Response
    {
        $original = $this->original();

        if (!$this->user()->can('copy', $original)) {
            return Response::deny();
        }

        if (!$this->boolean('cancel_open_tasks')) {
            return Response::allow();
        }

        $copy = app(CopyServiceOrderAction::class);

        foreach ($copy->stillOpen($copy->tasksToCopy($original, $this->user())) as $task) {
            $answer = Gate::inspect('cancel', $task);

            if ($answer->denied()) {
                return Response::deny($answer->message() ?? 'Je mag de open taken op deze werkbon niet annuleren.');
            }
        }

        return Response::allow();
    }

    public function rules(): array
    {
        return [
            'cancel_open_tasks' => ['sometimes', 'boolean'],
            'plan' => ['sometimes', 'boolean'],
        ];
    }

    private function original(): ServiceOrder
    {
        return $this->route('serviceorder');
    }
}
