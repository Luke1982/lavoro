<?php

namespace App\Domain\Rme;

/**
 * The kinds of meetmiddel RME knows, by the code the RDW gives them. The code is
 * what is sent and stored; the RDW keeps it in lower case, unlike everything else.
 */
enum InstrumentKind: string
{
    case Emk = 'emk';
    case Mnm = 'mnm';
    case Pdm = 'pdm';
    case Prt = 'prt';
    case R12 = 'r12';
    case Rmt = 'rmt';
    case Rt1 = 'rt1';
    case Rt2 = 'rt2';
    case Rvm = 'rvm';
    case Vgm = 'vgm';
    case Dlt = 'dlt';

    public function label(): string
    {
        return match ($this) {
            self::Emk => 'Afzuigunit (0-emissiekast)',
            self::Mnm => 'Manometer',
            self::Pdm => 'Pedaalkrachtmeter',
            self::Prt => 'Platenremtestinrichting',
            self::R12 => 'Rollenremtestinrichting klasse-1 en 2',
            self::Rmt => 'Roetmeter',
            self::Rt1 => 'Rollenremtestinrichting klasse-1',
            self::Rt2 => 'Rollenremtestinrichting klasse-2',
            self::Rvm => 'Remvertragingsmeter',
            self::Vgm => 'Uitlaatgastester (viergasmeter)',
            self::Dlt => 'Deeltjesteller',
        };
    }

    /** @return array<int, array{id: string, name: string}> */
    public static function options(): array
    {
        return array_map(
            fn (self $kind) => ['id' => $kind->value, 'name' => $kind->value . ' — ' . $kind->label()],
            self::cases(),
        );
    }
}
