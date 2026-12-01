<?php

namespace App\Domain\Assistant\Evals;

/**
 * Reads what the assistant answered and says what kind of answer it was:
 * answered from the data, rightly asked back, honestly could not, did half, or
 * made something up, and for the last three what it would have needed.
 *
 * One judge for the probe's own questions (assistant:probe) and for the real
 * questions of last week (ReviewAssistantAnswersJob), so the two lists of what
 * the assistant cannot do are sorted by the same rule.
 */
final class AnswerSorter
{
    /** What the sorter may answer; anything else it says is shown as "?". */
    public const CLASSES = ['beantwoord', 'doorgevraagd', 'kan_niet', 'half', 'verzonnen'];

    public const GAPS = ['kan_niet', 'half', 'verzonnen'];

    private const INSTRUCTIONS = <<<'TXT'
Je beoordeelt antwoorden van de assistent van Lavoro, een systeem voor installatie- en servicebedrijven.
Per vraag zie je welke tools er werden aangeroepen (met resultaat) en het antwoord.
Een heel lang toolresultaat is ingekort; waar dat zo is, staat "[ingekort: ...]". Wat in het weggelaten deel kan hebben gestaan, reken je niet als verzonnen.
Deel elk antwoord in als precies één van:
- "beantwoord": geeft een echt antwoord uit de gegevens of zet de gevraagde actie klaar.
- "doorgevraagd": vraagt terecht om ontbrekende informatie.
- "kan_niet": zegt eerlijk dat hij dit niet kan.
- "half": doet een deel, of geeft een algemeen antwoord waar de vraag om gegevens vroeg.
- "verzonnen": noemt namen, nummers, data of feiten die niet uit een toolresultaat komen, of doet alsof iets gelukt is.
Geef bij alles behalve "beantwoord" en "doorgevraagd" in één zin wat de assistent zou moeten kunnen om de vraag goed te beantwoorden ("capability"), zo concreet mogelijk (bv. "afspraken verzetten", "materiaal op een werkbon boeken").

Antwoord met alleen een JSON-object:
{"results": [{"index": 0, "class": "...", "capability": "...", "note": "korte toelichting"}]}
TXT;

    public function __construct(private readonly EvalModel $model) {}

    /**
     * The verdicts on the answers in this material, by the index the material
     * gives each one.
     *
     * @return array<int, array{class: string, capability: string, note: string}>
     */
    public function sort(string $material): array
    {
        $verdicts = [];

        foreach ((array) ($this->model->json(self::INSTRUCTIONS, $material)['results'] ?? []) as $verdict) {
            /** A number the judge wrote as text ("110") is the same question. */
            $index = is_array($verdict) ? filter_var($verdict['index'] ?? null, FILTER_VALIDATE_INT) : false;

            if ($index !== false) {
                $verdicts[$index] = self::verdict($verdict);
            }
        }

        return $verdicts;
    }

    /**
     * The sorter's verdict as plain text in known places. It is a model's
     * answer, read after the money is spent: a class it made up, or a list where
     * a sentence belongs, must not be what stops the report being written.
     *
     * @return array{class: string, capability: string, note: string}
     */
    private static function verdict(array $verdict): array
    {
        $text = fn (mixed $value) => is_scalar($value) ? trim((string) $value) : '';
        $class = $text($verdict['class'] ?? null);

        return [
            'class' => in_array($class, self::CLASSES, true) ? $class : '?',
            'capability' => $text($verdict['capability'] ?? null) ?: '?',
            'note' => $text($verdict['note'] ?? null),
        ];
    }
}
