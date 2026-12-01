<?php

namespace App\Jobs\AssistantReview;

use App\Domain\Assistant\ConversationReport;
use App\Domain\Assistant\Evals\Euro;
use App\Domain\Planning\Clock;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * The end of the week's review: what the judge found the assistant could not
 * do, grouped by what it would have needed, kept with the reported
 * conversations (same disk, same retention) and mailed where those go
 * (assistant.reports_mail_to). The questions are people's own words with the
 * customers they named, so who asked is left out: it adds nothing to what the
 * assistant should learn.
 */
class WriteReviewJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public function __construct(
        private readonly string $week,
        private readonly string $since,
        private readonly int $conversations,
    ) {}

    public static function key(string $week): string
    {
        return 'assistant-review.' . $week;
    }

    /** @return array{read: int, unread: int, cost_micros: int, gaps: array<string, array<int, array<string, string>>>} */
    public static function tally(string $week): array
    {
        return Cache::get(self::key($week), ['read' => 0, 'unread' => 0, 'cost_micros' => 0, 'gaps' => []]);
    }

    public function handle(ConversationReport $reports): void
    {
        $tally = self::tally($this->week);
        Cache::forget(self::key($this->week));

        $customer = tenancy()->tenant?->name ?? 'een klant';
        $name = 'week_' . $this->week . '_' . (tenancy()->tenant?->getTenantKey() ?? 'central') . '.md';
        $markdown = $this->markdown($tally, $customer);

        $reports->put($name, $markdown, 'weekly');

        $to = config('assistant.reports_mail_to');

        if (blank($to)) {
            return;
        }

        try {
            Mail::raw('In de bijlage: wat de assistent vorige week niet kon bij ' . $customer . '.', fn ($mail) => $mail
                ->to($to)
                ->subject('Assistent: wat vorige week niet lukte bij ' . $customer)
                ->attachData($markdown, $name, ['mime' => 'text/markdown']));
        } catch (Throwable $e) {
            Log::warning('Kon het weekoverzicht van de assistent niet mailen', ['exception' => $e]);
        }
    }

    /** @param  array{read: int, unread: int, cost_micros: int, gaps: array<string, array<int, array<string, string>>>}  $tally */
    private function markdown(array $tally, string $customer): string
    {
        $gaps = $tally['gaps'];
        uasort($gaps, fn (array $a, array $b) => count($b) <=> count($a));

        $lines = [
            '# Wat de assistent niet kon — ' . $customer,
            '',
            Clock::toLocal($this->since)->format('d-m-Y') . ' t/m ' . Clock::toLocal($this->week)->format('d-m-Y') . ': '
                . $tally['read'] . ' antwoorden in ' . $this->conversations . ' gesprekken gelezen, '
                . array_sum(array_map('count', $gaps)) . ' niet goed beantwoord'
                . ($tally['unread'] > 0 ? ', ' . $tally['unread'] . ' gesprekken konden niet gelezen worden' : '')
                . '. Beoordelen kostte ' . Euro::micros($tally['cost_micros'], 2) . '.',
            '',
        ];

        if ($gaps === []) {
            return implode("\n", [...$lines, 'Niets gevonden dat de assistent niet kon.']) . "\n";
        }

        $lines[] = '## Wat ontbrak';

        foreach ($gaps as $capability => $examples) {
            $lines[] = '';
            $lines[] = '### ' . $capability . ' (' . count($examples) . ')';
            $lines[] = '';

            foreach ($examples as $example) {
                $lines[] = '- "' . $example['question'] . '" — ' . $example['class']
                    . ($example['note'] === '' ? '' : ': ' . $example['note'])
                    . ' (' . Clock::toLocal($example['when'])->format('d-m H:i') . ', gesprek ' . $example['conversation'] . ')';
            }
        }

        return implode("\n", $lines) . "\n";
    }
}
