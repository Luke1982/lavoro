<?php

namespace App\Domain\Rme;

/**
 * The two things a keurende instantie (OG) reports to RME.
 *
 * A meetmiddel RME does not know yet is registered, with everything about it and
 * the result of the keuring that made it approved. One RME already knows only gets
 * the new result: who keured it and until when it is approved.
 */
enum RmeProcess: string
{
    case Register = 'register';
    case Result = 'result';

    public function label(): string
    {
        return match ($this) {
            self::Register => 'Registreren meetmiddel',
            self::Result => 'Opvoeren keuringsresultaat',
        };
    }

    /** The proc-ident WEBREB files this process under. */
    public function procIdent(): string
    {
        return match ($this) {
            self::Register => '2312',
            self::Result => '2317',
        };
    }

    public static function fromProcIdent(string $proc_ident): ?self
    {
        foreach (self::cases() as $process) {
            if ($process->procIdent() === $proc_ident) {
                return $process;
            }
        }

        return null;
    }
}
