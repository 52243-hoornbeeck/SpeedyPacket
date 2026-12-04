<?php

namespace App\Domein;

use App\Models\Pakket;
use Ramsey\Uuid\Uuid;

final readonly class Adres
{
    public function __construct(
        public string $adresId,
        public string $naam,
        public string $straat,
        public string $huisnummer,
        public string $toevoeging,
        public string $postcode,
        public string $woonplaats,
        public ?string $provincie,
    ) {}

    public static function vanPakket(Pakket $pakket, string $kant): self
    {
        if (! in_array($kant, ['sender', 'recipient'], true)) {
            throw new \InvalidArgumentException('Onbekend adrestype.');
        }

        return new self(
            Uuid::uuid5($pakket->pakket_id, 'adres:'.$kant)->toString(),
            (string) $pakket->{$kant.'_name'}, (string) $pakket->{$kant.'_street'},
            (string) $pakket->{$kant.'_house_number'}, (string) $pakket->{$kant.'_addition'},
            (string) $pakket->{$kant.'_postcode'}, (string) $pakket->{$kant.'_city'},
            $kant === 'recipient' ? $pakket->region?->name : null,
        );
    }

    public function adresregel(): string
    {
        return trim($this->straat.' '.$this->huisnummer.' '.$this->toevoeging);
    }
}
