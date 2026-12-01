<?php

namespace App\Jobs\AssistantReview;

use App\Domain\Assistant\ConversationReport;
use App\Domain\Assistant\Evals\AnswerSorter;
use App\Domain\Assistant\Evals\EvalModel;
use App\Models\AssistantQuestion;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * One conversation of last week, read by the judge, its gaps added to the
 * week's tally (Cache, under WriteReviewJob::key()) for the job at the end of
 * the chain. Never retried and never failed: a judge that cannot read it would
 * be paid for again, and a failed job would stop the chain before the list.
 */
class JudgeConversationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 85;

    public function __construct(
        private readonly string $week,
        private readonly string $conversation,
        private readonly int $user_id,
        private readonly string $since,
    ) {}

    public function handle(ConversationReport $reports): void
    {
        $tally = WriteReviewJob::tally($this->week);
        $user = User::withTrashed()->find($this->user_id);
        $markdown = $user === null ? null : $reports->markdownFor($this->conversation, $user, with_photos: false);

        if ($markdown === null) {
            return;
        }

        $turns = AssistantQuestion::query()
            ->where('user_id', $user->id)
            ->where('conversation_id', $this->conversation)
            ->orderBy('id')
            ->get()
            ->values();

        $model = new EvalModel((string) config('assistant.review_model', 'eval_judge'));

        try {
            $verdicts = (new AnswerSorter($model))->sort($markdown . "\n\nGeef per beurt één resultaat, met als index het nummer na \"Beurt\".");
        } catch (Throwable $e) {
            $tally['unread']++;
            Log::warning('Kon een assistentgesprek niet laten beoordelen', ['exception' => $e]);
            Cache::put(WriteReviewJob::key($this->week), $tally, now()->addDays(2));

            return;
        }

        /** "Beurt 1" is index 1; a judge that counted from nought anyway is read as such. */
        $offset = array_key_exists(0, $verdicts) ? 0 : 1;
        $since = CarbonImmutable::parse($this->since);

        foreach ($verdicts as $index => $verdict) {
            $turn = $turns[$index - $offset] ?? null;

            if ($turn === null || $turn->created_at->lt($since)) {
                continue;
            }

            $tally['read']++;

            if (in_array($verdict['class'], AnswerSorter::GAPS, true)) {
                $tally['gaps'][$verdict['capability']][] = [
                    'question' => $turn->is_continuation ? '(doorgegaan na een klik)' : (string) $turn->question,
                    'class' => $verdict['class'],
                    'note' => $verdict['note'],
                    'when' => $turn->created_at->toIso8601String(),
                    'conversation' => $this->conversation,
                ];
            }
        }

        $tally['cost_micros'] += $model->cost_micros;
        Cache::put(WriteReviewJob::key($this->week), $tally, now()->addDays(2));
    }
}
