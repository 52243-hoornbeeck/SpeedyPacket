<?php

namespace App\Enums;

enum AfleverLocatie: string
{
    case ADRES = 'adres';
    case BRIEVENBUS = 'brievenbus';
    case ANDERE_LOCATIE = 'andere_locatie';
    case BUREN = 'buren';
    case VERZAMELPUNT = 'verzamelpunt';

    public function label(): string
    {
        return match ($this) {
            self::ADRES => 'Afleveradres',
            self::BRIEVENBUS => 'Brievenbus',
            self::ANDERE_LOCATIE => 'Andere afgesproken locatie',
            self::BUREN => 'Bij de buren',
            self::VERZAMELPUNT => 'Verzamelpunt',
        };
    }
}
