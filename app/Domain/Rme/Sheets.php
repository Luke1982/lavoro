<?php

namespace App\Domain\Rme;

use App\Domain\Rme\Data\FieldRule;
use App\Domain\Rme\Data\RecordFields;
use App\Domain\Rme\Data\Report;
use App\Models\Rme\RmeBatch;
use App\Models\Rme\RmeReport;
use App\Models\Rme\RmeSubmission;
use App\Support\Spreadsheets\SheetWriter;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

/**
 * A file to or from RME as a workbook, opened on the RME page in the spreadsheet
 * viewer. Built from what was stored when the file went or came in, never from the
 * file's own format, so it reads the same whichever way RME is reached.
 */
final class Sheets
{
    /**
     * What went, one row per keuring: the fields its way to RME sends, written as
     * they were sent, with how RME answered so far.
     */
    public static function batch(RmeBatch $batch): Spreadsheet
    {
        $rules = Gateways::type($batch->gateway)::rules($batch->process);

        return self::workbook('Verstuurd', [
            'columns' => ['Machine in Lavoro', ...array_map(fn (FieldRule $rule) => RecordFields::label($rule->field), $rules), 'Bij RME', 'Melding van RME'],
            'rows' => $batch->submissions()->with('asset')->orderBy('id')->get()
                ->map(function (RmeSubmission $submission) use ($rules) {
                    $record = $submission->sentRecord();

                    return [
                        $submission->asset?->historyLabel() ?? 'Verwijderd',
                        ...array_map(fn (FieldRule $rule) => $record ? $rule->value($record) : '', $rules),
                        RmeSubmission::LABELS[$submission->status] ?? $submission->status,
                        (string) $submission->result_message,
                    ];
                })->all(),
        ]);
    }

    /**
     * What RME answered: per meetmiddel, the reason for a rejected file, or the
     * lines of an answer that could not be read.
     */
    public static function report(RmeReport $report): Spreadsheet
    {
        return self::workbook('Verslag', match ($report->kind) {
            Report::PROCESSING => [
                'columns' => ['Merk', 'Type', 'Serienummer', 'Resultaat', 'Melding'],
                'rows' => array_map(fn (array $outcome) => [
                    $outcome['brand'],
                    $outcome['type'],
                    $outcome['serial_number'],
                    $outcome['accepted'] ? 'Verwerkt' : 'Geweigerd',
                    (string) $outcome['message'],
                ], $report->outcomes ?? []),
            ],
            Report::REJECTION => [
                'columns' => ['Bestand afgekeurd'],
                'rows' => [[(string) ($report->batch?->error ?? $report->summary)]],
            ],
            default => [
                'columns' => ['Regel'],
                'rows' => array_map(
                    fn (string $line) => [rtrim($line)],
                    array_values(array_filter(preg_split('/\r\n|\r|\n/', $report->contents), fn (string $line) => trim($line) !== '')),
                ),
            ],
        });
    }

    /** @param  array{columns: array<int, string>, rows: array<int, array<int, string>>}  $table */
    private static function workbook(string $title, array $table): Spreadsheet
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet()->setTitle($title);

        (new SheetWriter($sheet, config('app.display_timezone')))->table(
            $table['columns'],
            array_map(fn (array $row) => array_combine($table['columns'], $row), $table['rows']),
        );

        return $spreadsheet;
    }
}
