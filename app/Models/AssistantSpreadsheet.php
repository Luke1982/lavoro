<?php

namespace App\Models;

use App\Domain\Assistant\Reading\Sheet;
use App\Domain\Planning\Clock;
use App\Support\Spreadsheets\SheetWriter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * An Excel file the assistant offers under an answer: "zet alle werkbonnen van
 * Ab op een rij, met de status" becomes a card in the chat with the proposed
 * columns and a download button.
 *
 * Kept as what goes in it, not as a file: per worksheet the kind, the same
 * conditions a filter link takes, the columns, the order, an optional split
 * into a tab per value and the records of a relation under each row. The file
 * is made when it is downloaded, compiled again with the rights of whoever
 * downloads it and with the columns they ticked on the card, so it never holds
 * a record or a field they may not read at that moment. Only the person who
 * asked may download it.
 *
 * Kept as long as the assistant's conversations (assistant.keep_months), like
 * the filter links, and removed with them.
 *
 * @property string $uuid
 * @property int|null $user_id
 * @property string $title
 * @property array<int, array<string, mixed>> $sheets
 */
class AssistantSpreadsheet extends Model
{
    private const DEFAULT_MAX_ROWS = 5000;

    /** Excel refuses a sheet name over 31 characters, or with any of \ / ? * [ ] : in it. */
    private const SHEET_TITLE_LENGTH = 31;

    protected $fillable = [
        'uuid',
        'user_id',
        'title',
        'sheets',
    ];

    protected $casts = [
        'sheets' => 'array',
    ];

    /** @param  array<int, Sheet>  $sheets */
    public static function record(User $user, string $title, array $sheets): self
    {
        return self::create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $user->id,
            'title' => Str::limit(trim($title), 120, ''),
            'sheets' => array_map(fn (Sheet $sheet) => $sheet->toStored(), $sheets),
        ]);
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /** How many rows one file holds, over all its worksheets: assistant.spreadsheet_max_rows when that is a whole number above zero. */
    public static function maxRows(): int
    {
        $rows = filter_var(config('assistant.spreadsheet_max_rows'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return $rows === false ? self::DEFAULT_MAX_ROWS : $rows;
    }

    /**
     * The workbook, made now for this person: a worksheet per sheet, or per value
     * where a sheet is split, each with a header row that stays in view and a
     * filter on every column. Past maxRows the remaining sheets stay out.
     *
     * A condition or column this person may no longer use is a Refusal that says
     * so, not a file with the column quietly left out.
     *
     * @param  array<int|string, mixed>  $chosen  per sheet, the columns ticked on the card
     * @param  array<int|string, mixed>  $chosen_details  per sheet, the columns of the details under each row ticked on the card
     */
    public function build(User $user, string $timezone, array $chosen = [], array $chosen_details = []): Spreadsheet
    {
        $book = new Spreadsheet;
        $book->removeSheetByIndex(0);
        $book->getProperties()->setTitle($this->title);

        $budget = self::maxRows();
        $titles = [];

        foreach ($this->sheets as $index => $stored) {
            $sheet = Sheet::fromStored($user, $stored, self::ticked($chosen, $index), self::ticked($chosen_details, $index));

            foreach ($sheet->tabs() as $tab) {
                if ($budget <= 0) {
                    break 2;
                }

                $worksheet = $book->addSheet(new Worksheet($book, $this->sheetTitle($tab['title'], $titles)));
                $budget -= $sheet->write(new SheetWriter($worksheet, $timezone), $tab['query'], $budget);
                $worksheet->freezePane('A2');

                /** A filter on rows that are records and details at once would pull them apart. */
                if ($sheet->details === null) {
                    $worksheet->setAutoFilter($worksheet->calculateWorksheetDimension());
                }
            }
        }

        $book->setActiveSheetIndex(0);

        return $book;
    }

    /**
     * The fields ticked on the card for one sheet, or null to keep what was proposed.
     *
     * @param  array<int|string, mixed>  $per_sheet
     * @return array<int, mixed>|null
     */
    private static function ticked(array $per_sheet, int|string $index): ?array
    {
        return is_array($per_sheet[$index] ?? null) ? array_values($per_sheet[$index]) : null;
    }

    /** The title with today's date, as a file name any system accepts. */
    public function fileName(): string
    {
        $name = trim(preg_replace('/\s+/', ' ', preg_replace('/[\\\\\/:*?"<>|]+/', ' ', $this->title)));

        return ($name === '' ? 'Export' : $name) . ' ' . Clock::toLocal(now())->format('d-m-Y') . '.xlsx';
    }

    /**
     * A name Excel accepts and that no other worksheet in the file has yet.
     *
     * @param  array<int, string>  $taken
     */
    private function sheetTitle(string $title, array &$taken): string
    {
        $base = trim(mb_substr(trim(preg_replace('/[\\\\\/?*\[\]:]+/', ' ', $title)), 0, self::SHEET_TITLE_LENGTH)) ?: 'Blad';
        $candidate = $base;
        $number = 1;

        while (in_array(mb_strtolower($candidate), $taken, true)) {
            $suffix = ' (' . ++$number . ')';
            $candidate = trim(mb_substr($base, 0, self::SHEET_TITLE_LENGTH - mb_strlen($suffix))) . $suffix;
        }

        $taken[] = mb_strtolower($candidate);

        return $candidate;
    }

    /** Spreadsheets go when the conversations they came from would: after assistant.keep_months, or the months assistant:prune was given. */
    public static function prune(?int $months = null): int
    {
        return self::olderThan($months ?? AssistantFilter::keepMonths())->delete();
    }

    /** @return Builder<self> */
    public static function olderThan(int $months): Builder
    {
        return self::where('created_at', '<', now()->subMonths($months));
    }
}
