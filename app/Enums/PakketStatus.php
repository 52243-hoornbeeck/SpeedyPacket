<?php

namespace App\Enums;

/**
 * De namen volgen het UML-klassendiagram. De waarden blijven compatibel
 * met de bestaande database en eerder uitgegeven labels en scans.
 */
enum PakketStatus: string
{
    case AANGEMELD = 'aangemeld';
    case WORDT_INGEPAKT = 'wordt_ingepakt';
    case KLAAR_VOOR_OPHALEN = 'klaar_voor_ophalen';
    case OPGEHAALD = 'opgehaald';
    case DC_AANGEKOMEN = 'binnengekomen';
    case DC_GEREGISTREERD = 'dc_geregistreerd';
    case WORDT_GESORTEERD = 'gesorteerd';
    case KLAAR_VOOR_TRANSPORT = 'klaar_voor_transport';
    case NAAR_REGIONAAL_PUNT = 'onderweg_provincie';
    case REGIONAAL_AANGEKOMEN = 'bij_provincie';
    case REGIONAAL_GESORTEERD = 'regionaal_gesorteerd';
    case KLAAR_VOOR_BEZORGING = 'klaar_voor_bezorging';
    case MEEGEGEVEN_AAN_BEZORGER = 'met_koerier';
    case ONDERWEG = 'onderweg_ontvanger';
    case AFGELEVERD = 'afgeleverd';
    case FACTUREERBAAR = 'factureerbaar';
    case GEFACTUREERD = 'gefactureerd';
    case ONTVANGER_NIET_THUIS = 'niet_thuis';
    case BIJ_BUREN = 'afgeleverd_buren';
    case NAAR_VERZAMELPUNT = 'naar_verzamelpunt';
    case BESCHADIGD = 'beschadigd';
    case NIET_AFLEVERBAAR = 'niet_leverbaar';
    case RETOUR_AANGEMELD = 'retour_aangemeld';
    case RETOUR_DC = 'retour_distributie';
    case RETOUR_ONTVANGEN = 'retour_ontvangen';

    public function label(): string
    {
        return match ($this) {
            self::AANGEMELD => 'Pakket aangemeld',
            self::WORDT_INGEPAKT => 'Pakket wordt ingepakt',
            self::KLAAR_VOOR_OPHALEN => 'Klaar voor ophalen',
            self::OPGEHAALD => 'Opgehaald door koerier',
            self::DC_AANGEKOMEN => 'Aangekomen bij distributiecentrum',
            self::DC_GEREGISTREERD => 'Geregistreerd bij distributiecentrum',
            self::WORDT_GESORTEERD => 'Pakket wordt gesorteerd',
            self::KLAAR_VOOR_TRANSPORT => 'Klaar voor transport',
            self::NAAR_REGIONAAL_PUNT => 'Onderweg naar provinciaal verzamelpunt',
            self::REGIONAAL_AANGEKOMEN => 'Aangekomen bij provinciaal verzamelpunt',
            self::REGIONAAL_GESORTEERD => 'Gesorteerd bij provinciaal verzamelpunt',
            self::KLAAR_VOOR_BEZORGING => 'Klaar voor bezorging',
            self::MEEGEGEVEN_AAN_BEZORGER => 'Meegegeven aan chauffeur',
            self::ONDERWEG => 'Onderweg naar ontvanger',
            self::AFGELEVERD => 'Pakket afgeleverd',
            self::FACTUREERBAAR => 'Pakket kan gefactureerd worden',
            self::GEFACTUREERD => 'Pakket gefactureerd',
            self::ONTVANGER_NIET_THUIS => 'Ontvanger niet thuis',
            self::BIJ_BUREN => 'Afgeleverd bij buren',
            self::NAAR_VERZAMELPUNT => 'Naar verzamelpunt',
            self::BESCHADIGD => 'Pakket beschadigd',
            self::NIET_AFLEVERBAAR => 'Pakket niet leverbaar',
            self::RETOUR_AANGEMELD => 'Retour aangemeld',
            self::RETOUR_DC => 'Retour naar distributiecentrum',
            self::RETOUR_ONTVANGEN => 'Retour ontvangen bij distributiecentrum',
        };
    }

    /** De dertien genummerde hoofdstappen uit het PvE. */
    public static function hoofdstappen(): array
    {
        return [
            self::AANGEMELD, self::WORDT_INGEPAKT, self::KLAAR_VOOR_OPHALEN,
            self::OPGEHAALD, self::DC_AANGEKOMEN, self::WORDT_GESORTEERD,
            self::NAAR_REGIONAAL_PUNT, self::REGIONAAL_AANGEKOMEN,
            self::KLAAR_VOOR_BEZORGING, self::MEEGEGEVEN_AAN_BEZORGER,
            self::ONDERWEG, self::AFGELEVERD, self::FACTUREERBAAR,
        ];
    }

    public static function afwijkingen(): array
    {
        return [
            self::ONTVANGER_NIET_THUIS, self::BIJ_BUREN, self::NAAR_VERZAMELPUNT,
            self::BESCHADIGD, self::NIET_AFLEVERBAAR, self::RETOUR_DC,
            self::RETOUR_AANGEMELD, self::RETOUR_ONTVANGEN,
        ];
    }

    public static function tussenstappen(): array
    {
        return [self::DC_GEREGISTREERD, self::KLAAR_VOOR_TRANSPORT, self::REGIONAAL_GESORTEERD];
    }

    public static function retourCodes(): array
    {
        return [self::NIET_AFLEVERBAAR->value, self::RETOUR_AANGEMELD->value,
            self::RETOUR_DC->value, self::RETOUR_ONTVANGEN->value];
    }

    public function isAfwijking(): bool
    {
        return in_array($this, self::afwijkingen(), true);
    }

    public function isBezorgd(): bool
    {
        return in_array($this, [self::AFGELEVERD, self::BIJ_BUREN], true);
    }

    public function isFacturatie(): bool
    {
        return in_array($this, [self::FACTUREERBAAR, self::GEFACTUREERD], true);
    }

    public function volgnummer(): int
    {
        $hoofdstap = array_search($this, self::hoofdstappen(), true);
        if ($hoofdstap !== false) {
            return $hoofdstap + 1;
        }

        return match ($this) {
            self::ONTVANGER_NIET_THUIS => 20,
            self::BIJ_BUREN => 21,
            self::NAAR_VERZAMELPUNT => 22,
            self::BESCHADIGD => 23,
            self::NIET_AFLEVERBAAR => 24,
            self::RETOUR_DC => 25,
            self::DC_GEREGISTREERD => 30,
            self::KLAAR_VOOR_TRANSPORT => 31,
            self::REGIONAAL_GESORTEERD => 32,
            self::RETOUR_AANGEMELD => 33,
            self::RETOUR_ONTVANGEN => 34,
            self::GEFACTUREERD => 35,
            default => throw new \LogicException('Ontbrekend statusnummer.'),
        };
    }

    public static function catalogus(): array
    {
        $catalogus = [];
        foreach (self::cases() as $status) {
            $catalogus[$status->value] = [$status->volgnummer(), $status->label()];
        }

        return $catalogus;
    }
}
