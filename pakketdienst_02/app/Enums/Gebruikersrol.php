<?php

namespace App\Enums;

enum Gebruikersrol: string
{
    // Eén klantaccount kan zowel verzender als ontvanger zijn.
    case KLANT = 'klant';
    case CHAUFFEUR = 'koerier';
    case DISTRIBUTIEMEDEWERKER = 'distributie';
    case ICT_BEHEERDER = 'beheerder';

    public function contexten(): array
    {
        return match ($this) {
            self::KLANT => ['Verzender', 'Ontvanger'],
            self::CHAUFFEUR => ['Chauffeur'],
            self::DISTRIBUTIEMEDEWERKER => ['Distributiemedewerker'],
            self::ICT_BEHEERDER => ['ICTBeheerder'],
        };
    }
}
