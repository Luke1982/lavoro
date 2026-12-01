<?php

namespace App\Jobs;

use App\Domain\Planning\Clock;
use App\Jobs\AssistantReview\JudgeConversationJob;
use App\Jobs\AssistantReview\WriteReviewJob;
use App\Models\AssistantQuestion;
use App\Policies\AssistantPolicy;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Bus;

/**
 * What the assistant could not do last week, from the questions people really
 * asked at one customer.
 *
 * The probe asks questions somebody thought of, and none of them was the one a
 * planner asked about a contact person on a werkbon, which the assistant
 * answered by saying the system keeps no such thing. So every week the real
 * conversations go past the probe's own judge (AnswerSorter): one short job per
 * conversation, chained, so other work on the queue goes in between and none of
 * them outlasts the queue's retry window, then one that writes the list
 * (WriteReviewJob). Only last week's turns are judged; an older turn of a
 * conversation reopened since was judged in its own week.
 */
class ReviewAssistantAnswersJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    private const DEFAULT_MAX_CONVERSATIONS = 50;

    public function handle(): void
    {
        if (!AssistantPolicy::licensed()) {
            return;
        }

        $since = now()->subWeek();

        $threads = AssistantQuestion::query()
            ->where('created_at', '>=', $since)
            ->whereNotNull('conversation_id')
            ->selectRaw('conversation_id, user_id, max(id) as last_id')
            ->groupBy('conversation_id', 'user_id')
            ->orderByDesc('last_id')
            ->limit(self::maxConversations())
            ->get();

        if ($threads->isEmpty()) {
            return;
        }

        $week = Clock::today();

        Bus::chain([
            ...$threads->map(fn ($thread) => new JudgeConversationJob($week, $thread->conversation_id, (int) $thread->user_id, $since->toIso8601String()))->all(),
            new WriteReviewJob($week, $since->toIso8601String(), $threads->count()),
        ])->dispatch();
    }

    private static function maxConversations(): int
    {
        $value = filter_var(config('assistant.review_max_conversations'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return $value === false ? self::DEFAULT_MAX_CONVERSATIONS : $value;
    }
}
