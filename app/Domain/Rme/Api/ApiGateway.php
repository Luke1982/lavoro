<?php

namespace App\Domain\Rme\Api;

use App\Domain\Rme\Contracts\RmeGateway;
use App\Domain\Rme\Data\Delivery;
use App\Domain\Rme\Data\FieldRule;
use App\Domain\Rme\Data\RecordOutcome;
use App\Domain\Rme\Data\Report;
use App\Domain\Rme\Data\RmeRecord;
use App\Domain\Rme\RecordCheck;
use App\Domain\Rme\RmeProcess;
use App\Exceptions\Refusal;

/**
 * RME through the RME-API: one JSON message per keuring, answered at once.
 * NieuwMeetmiddel registers a meetmiddel with its first keuring, HerkeuringMeetmiddel
 * reports the next one. The owner is named by its RDW bedrijfsnummer, a combined
 * meetmiddel's part by a volgnummer beside the serial, the keurmeester by an ID.
 *
 * The answers come back in the Delivery as a Report, so they are applied, shown and
 * notified exactly like a WEBREB answer. Stopped halfway (RME unreachable, the
 * certificate refused), what went before is kept and the rest waits for the next
 * round.
 */
final class ApiGateway implements RmeGateway
{
    private const ENDPOINTS = [
        'register' => 'api/NieuwMeetmiddel',
        'result' => 'api/HerkeuringMeetmiddel',
    ];

    public function __construct(private ApiClient $client) {}

    public static function key(): string
    {
        return 'api';
    }

    public static function label(): string
    {
        return 'RME-API';
    }

    public static function description(): string
    {
        return 'De RME-API krijgt elke keuring los en antwoordt meteen.'
            . ' De klant wordt aangewezen met het bedrijfsnummer van de RDW, de keurmeester met het keurmeester-ID.';
    }

    /**
     * Section 4 and the validation rules of section 6: merk in capitals, type and
     * certificaat only digits and capitals, a volgnummer of at most five digits.
     */
    public static function rules(RmeProcess $process): array
    {
        $capitals = fn (string $value) => mb_strtoupper($value);
        $digits_and_capitals = '/^[A-Z0-9]+$/';

        $rules = [
            FieldRule::for('company_number', 5)->allowing('/^[0-9]+$/', 'is geen bedrijfsnummer: alleen cijfers.')->at('BedrijfsNummerEh'),
            FieldRule::for('certificate_number', 20)->writing($capitals)
                ->allowing($digits_and_capitals, 'mag voor de RME-API alleen cijfers en hoofdletters bevatten. Pas het aan bij het product of de machine.')->at('Meetmiddel.CertificaatId'),
            FieldRule::for('brand', 30)->writing($capitals)->at('Meetmiddel.Merk'),
            FieldRule::for('type', 30)->writing($capitals)
                ->allowing($digits_and_capitals, 'mag voor de RME-API alleen cijfers en hoofdletters bevatten, zoals in de typegoedkeuring. Pas het model van het product aan.')->at('Meetmiddel.Type'),
            FieldRule::for('serial_number', 20)->at('Meetmiddel.SerieNummer'),
            FieldRule::for('sequence_number', 5)->optional()->asInteger()->at('Meetmiddel.VolgNummer'),
        ];

        if ($process === RmeProcess::Register) {
            $rules[] = FieldRule::for('first_inspection_on')->at('Meetmiddel.DatumEersteInGebruikName');
            $rules[] = FieldRule::for('remark', 100)->optional()->at('Meetmiddel.Opmerking');
        }

        $rules[] = FieldRule::for('technician_code', 7)->at('Keuring.KeurmeesterId');
        $rules[] = FieldRule::for('expires_on')->at('Keuring.VervalDatum');

        return $rules;
    }

    public function send(RmeProcess $process, string $reference, array $records): Delivery
    {
        $endpoint = self::ENDPOINTS[$process->value];
        $rules = self::rules($process);
        $messages = [];
        $outcomes = [];
        $interruption = null;

        foreach ($records as $record) {
            try {
                $payload = $this->payload($record, $rules);
                $answer = $this->client->post($endpoint, $payload);
            } catch (Refusal $e) {
                if ($messages === []) {
                    throw $e;
                }

                $interruption = $e;

                break;
            }

            $messages[] = ['verzonden' => $payload, 'antwoord' => $answer->body];
            $outcomes[] = new RecordOutcome($record->identity(), $answer->accepted, $answer->message);
        }

        $name = 'RME-API_' . basename($endpoint) . '_' . $reference;
        $contents = json_encode($messages, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return new Delivery(
            $name . '.json',
            $reference,
            $contents,
            count($messages),
            answer: new Report(Report::PROCESSING, $name, $contents, $process, $reference, $outcomes),
            interruption: $interruption,
        );
    }

    public function collect(): array
    {
        return [];
    }

    public function acknowledge(Report $report): void {}

    public function check(): string
    {
        if (!$this->client->healthy()) {
            return 'De RME-API is niet beschikbaar.';
        }

        $company = $this->client->claims()['BEDRYF-NR'] ?? null;

        return 'De RME-API nam het certificaat aan' . ($company ? ', voor bedrijfsnummer ' . $company : '') . '.';
    }

    /**
     * @param  array<int, FieldRule>  $rules
     * @return array<string, mixed>
     */
    private function payload(RmeRecord $record, array $rules): array
    {
        RecordCheck::assert($record, $rules);

        $payload = [];

        foreach ($rules as $rule) {
            $value = $rule->typedValue($record);

            if ($value !== null) {
                data_set($payload, $rule->path(), $value);
            }
        }

        return $payload;
    }
}
