<?php

namespace App\Domain\Rme\Webreb;

use App\Domain\Rme\Data\Identity;
use App\Domain\Rme\Data\RecordOutcome;
use App\Domain\Rme\Data\Report;
use App\Domain\Rme\RmeProcess;
use App\Exceptions\Refusal;

/**
 * Reads what WEBREB puts ready after processing a file (chapter 12 of the manual).
 *
 * A verwerkingsverslag (REG_P2312_<verwerkingscode>_<n>) has one line per meetmiddel:
 * merk 30, type 30, serienummer 20, resultaatcode 1 (0 taken in, 1 refused) and a
 * foutmelding of 78. A foutverslag (FOUT_P2312_...) rejects the whole file and names
 * it by its verwerkingscode, with the reason underneath.
 */
final class ReportParser
{
    public function read(string $filename, string $contents): Report
    {
        $name = pathinfo(trim($filename), PATHINFO_FILENAME);
        [$process, $reference] = $this->fromName($name);

        if ($this->isRejection($name, $contents)) {
            return $this->rejection($name, $contents, $process, $reference);
        }

        $outcomes = $this->outcomes($contents);

        if ($outcomes === []) {
            throw new Refusal('In ' . $filename . ' staat geen enkel resultaat. Is dit een verwerkingsverslag of foutverslag van RME?');
        }

        return new Report(Report::PROCESSING, $name, $contents, $process, $reference, $outcomes);
    }

    /** @return array{0: ?RmeProcess, 1: ?string} */
    private function fromName(string $name): array
    {
        if (!preg_match('/P(\d{4})_([A-Za-z0-9]+)_\d+$/', $name, $match)) {
            return [null, null];
        }

        return [RmeProcess::fromProcIdent($match[1]), $match[2]];
    }

    private function isRejection(string $name, string $contents): bool
    {
        return str_starts_with(strtoupper($name), 'FOUT') || stripos($contents, 'Foutverslag') !== false;
    }

    /** @return array<int, RecordOutcome> */
    private function outcomes(string $contents): array
    {
        $outcomes = [];

        foreach (preg_split('/\r\n|\r|\n/', $contents) as $line) {
            $line = str_pad($line, 81);
            $code = $line[80];

            if (!in_array($code, ['0', '1'], true)) {
                continue;
            }

            $identity = new Identity(trim(substr($line, 0, 30)), trim(substr($line, 30, 30)), trim(substr($line, 60, 20)));

            if ($identity->serial_number === '') {
                continue;
            }

            $message = trim(substr($line, 81, 78));
            $outcomes[] = new RecordOutcome($identity, $code === '0', $message === '' ? null : $message);
        }

        return $outcomes;
    }

    private function rejection(string $name, string $contents, ?RmeProcess $process, ?string $reference): Report
    {
        $reason = [];

        foreach (preg_split('/\r\n|\r|\n/', $contents) as $line) {
            $trimmed = trim($line);

            if ($trimmed === '' || str_starts_with($trimmed, '---') || stripos($trimmed, 'Foutverslag') !== false) {
                continue;
            }

            if (preg_match('/^Verwerkingscode\s*:\s*(\S+)/i', $trimmed, $match)) {
                $reference ??= $match[1];

                continue;
            }

            if (preg_match('/^(Bestandsnaam|Ontvangstdatum)/i', $trimmed)) {
                continue;
            }

            $reason[] = $trimmed;
        }

        return new Report(
            Report::REJECTION,
            $name,
            $contents,
            $process,
            $reference,
            rejection: $reason === [] ? 'RME heeft het bestand afgekeurd zonder reden te noemen.' : implode(' ', $reason),
        );
    }
}
