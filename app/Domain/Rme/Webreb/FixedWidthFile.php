<?php

namespace App\Domain\Rme\Webreb;

use App\Domain\Rme\Data\FieldRule;
use App\Domain\Rme\Data\RmeRecord;
use App\Domain\Rme\RecordCheck;
use App\Domain\Rme\RmeProcess;

/**
 * The text file WEBREB takes, as chapter 11 of the RDW manual (2 B 0279d) lays it
 * out: a lead record with the number of records that follow, then one record per
 * meetmiddel, its fields one after the other at a fixed width. The fields, their
 * order and widths are WebrebGateway::rules(); this only lines them up.
 *
 * A record that does not fit is refused rather than cut: a serial number cut short
 * names another meetmiddel.
 */
final class FixedWidthFile
{
    private const LINE_END = "\r\n";

    /**
     * @param  array<int, RmeRecord>  $records
     * @param  array<int, FieldRule>  $rules
     */
    public function write(RmeProcess $process, array $records, array $rules): string
    {
        $lines = ['1' . str_pad((string) count($records), 5, '0', STR_PAD_LEFT)];

        foreach ($records as $record) {
            RecordCheck::assert($record, $rules);

            $lines[] = $this->recordType($process)
                . implode('', array_map(fn (FieldRule $rule) => str_pad($rule->value($record), (int) $rule->max()), $rules));
        }

        return implode(self::LINE_END, $lines) . self::LINE_END;
    }

    private function recordType(RmeProcess $process): string
    {
        return match ($process) {
            RmeProcess::Register => '2',
            RmeProcess::Result => '3',
        };
    }
}
