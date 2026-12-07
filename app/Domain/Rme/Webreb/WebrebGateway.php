<?php

namespace App\Domain\Rme\Webreb;

use App\Domain\Rme\Contracts\RmeGateway;
use App\Domain\Rme\Data\Delivery;
use App\Domain\Rme\Data\FieldRule;
use App\Domain\Rme\Data\Report;
use App\Domain\Rme\Data\RmeRecord;
use App\Domain\Rme\RmeProcess;
use App\Domain\Rme\RmeText;
use App\Exceptions\Refusal;

/**
 * RME through WEBREB, the RDW's file exchange: one text file per process, the
 * answer fetched as a file the next working day and confirmed once stored.
 *
 * Which way the files travel is the transport's business: HttpTransport normally,
 * ManualTransport when someone makes a file to send by hand (an override for when
 * the automatic way fails). What is in them is FixedWidthFile's and ReportParser's.
 */
class WebrebGateway implements RmeGateway
{
    /** WEBREB's proc-func for a file sent in; 8 and 9 are the answers. */
    private const SENT = '1';

    private const ANSWERS = ['8', '9'];

    private const FREE_TEXT = "/^[A-Za-z0-9 ()\\-,.'_*]*$/";

    public function __construct(
        private Transport $transport,
        private FixedWidthFile $file = new FixedWidthFile,
        private ReportParser $parser = new ReportParser,
    ) {}

    public static function key(): string
    {
        return 'webreb';
    }

    public static function label(): string
    {
        return 'WEBREB';
    }

    public static function description(): string
    {
        return 'WEBREB werkt met bestanden: Lavoro stuurt ze elke werkdag en haalt de volgende werkdag het antwoord op.'
            . ' De klant wordt aangewezen met het KI-nummer, de keurmeester met de naam.';
    }

    /**
     * The layout of chapter 11: every field at its width, free text limited to
     * A-Z a-z 0-9 space ( ) - , . ' _ *. Free text is written without accents and
     * anything else becomes a space; a serial number is never rewritten, because any
     * other character names another meetmiddel, so one with such a character is held.
     */
    public static function rules(RmeProcess $process): array
    {
        $text = fn (string $field, int $width) => FieldRule::for($field, $width)->writing(fn (string $value) => RmeText::clean($value));
        $date = fn (string $field) => FieldRule::for($field, 8)
            ->writing(fn (string $value) => str_replace('-', '', $value))
            ->allowing('/^\d{8}$/', 'is geen datum.');

        $serial = FieldRule::for('serial_number', 20)
            ->reading(fn (RmeRecord $record) => $record->identity()->fullSerial())
            ->allowing(self::FREE_TEXT, 'bevat tekens die WEBREB niet toestaat (alleen letters, cijfers, spaties en ( ) - , . \' _ *).'
                . ' Vraag de RDW hoe dit meetmiddel geregistreerd moet worden, of pas het serienummer aan.');

        return match ($process) {
            RmeProcess::Register => [
                FieldRule::for('ki_number', 7)
                    ->writing(fn (string $value) => strtoupper(str_replace(' ', '', $value)))
                    ->allowing('/^[A-Z]{2}[0-9]{2}[A-Z][0-9]{2}$/', 'is geen KI-nummer zoals AB12C34.'),
                $text('brand', 30),
                $text('type', 30),
                $serial,
                $text('certificate_number', 40),
                FieldRule::for('instrument_kind', 3),
                $date('first_inspection_on'),
                $text('remark', 50)->optional(),
                $date('expires_on'),
                $text('technician_name', 30),
            ],
            RmeProcess::Result => [
                $text('brand', 30),
                $text('type', 30),
                $serial,
                $date('expires_on'),
                $text('technician_name', 30),
            ],
        };
    }

    public function send(RmeProcess $process, string $reference, array $records): Delivery
    {
        $contents = $this->file->write($process, $records, self::rules($process));
        $filename = 'LAVORO_P' . $process->procIdent() . '_' . $reference . '.TXT';

        $delivered = $this->transport->upload($process->procIdent(), $reference, $filename, $contents);

        return new Delivery($filename, $reference, $contents, count($records), $delivered);
    }

    /** Reads an answer someone fetched from WEBREB by hand and uploaded here. */
    public function read(string $filename, string $contents): Report
    {
        return $this->parser->read($filename, $contents);
    }

    public function collect(): array
    {
        $idents = array_map(fn (RmeProcess $process) => $process->procIdent(), RmeProcess::cases());
        $reports = [];

        foreach ($this->transport->available() as $file) {
            if ($file->proc_ident !== null && !in_array($file->proc_ident, $idents, true)) {
                continue;
            }

            if ($file->proc_func !== null && ($file->proc_func === self::SENT || !in_array($file->proc_func, self::ANSWERS, true))) {
                continue;
            }

            $contents = $this->transport->download($file);

            try {
                $reports[] = $this->parser->read($file->name, $contents);
            } catch (Refusal $e) {
                $reports[] = new Report(Report::UNREADABLE, $file->name, $contents, RmeProcess::fromProcIdent((string) $file->proc_ident), null, rejection: $e->getMessage());
            }
        }

        return $reports;
    }

    public function acknowledge(Report $report): void
    {
        $this->transport->confirm($report->remote_name);
    }

    public function check(): string
    {
        return $this->transport->check();
    }
}
