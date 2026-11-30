<?php

namespace App\Http\Controllers;

use App\Enums\EventTrigger;
use App\Http\Requests\EventSendStandardEmailRequest;
use App\Http\Requests\EventStandardEmailReadRequest;
use App\Models\Event;
use App\Models\StandardEmail;
use App\Services\StandardEmailRenderer;
use App\Services\StandardEmailSender;
use Illuminate\Support\Facades\Auth;

class EventStandardEmailController extends Controller
{
    public function index(EventStandardEmailReadRequest $request, Event $event)
    {
        $standard_emails = StandardEmail::query()
            ->with(['triggers' => fn ($query) => $query->where('trigger', EventTrigger::manual->name)])
            ->orderBy('name')
            ->get(['id', 'name', 'subject']);

        return response()->json($standard_emails->map(fn (StandardEmail $standard_email) => [
            'id' => $standard_email->id,
            'name' => $standard_email->name,
            'subject' => $standard_email->subject,
            'manual_trigger_type' => $standard_email->triggers->first()?->trigger_type,
        ]));
    }

    public function preview(EventStandardEmailReadRequest $request, Event $event, StandardEmail $standard_email)
    {
        return response()->json([
            'standard_email_id' => $standard_email->id,
            ...StandardEmailRenderer::compose($standard_email, $event),
        ]);
    }

    public function send(EventSendStandardEmailRequest $request, Event $event)
    {
        $data = $request->validated();
        $standard_email = StandardEmail::with('standardAttachments')->findOrFail($data['standard_email_id']);

        StandardEmailSender::send(
            $event,
            $standard_email,
            $data['to'],
            $data['subject'],
            $data['body'],
            $data['trigger'] ?? null,
        );

        return response()->json(['message' => 'E-mail verzonden aan ' . $data['to']]);
    }

    public function history(EventStandardEmailReadRequest $request, Event $event)
    {
        $activities = $event->activities()
            ->visibleTo(Auth::user())
            ->where('category', 'email')
            ->orderByDesc('created_at')
            ->get();

        return response()->json($activities->map(fn ($activity) => [
            'id' => $activity->id,
            'description' => $activity->description,
            'created_at' => $activity->created_at,
            'standard_email_id' => $activity->metadata['standard_email_id'] ?? null,
            'to' => $activity->metadata['to'] ?? null,
        ]));
    }
}
