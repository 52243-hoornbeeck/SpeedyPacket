<?php

namespace App\Enums;

enum BezorgResultaat: string
{
    case AFGELEVERD = 'afgeleverd';
    case BIJ_BUREN = 'afgeleverd_buren';
    case NIET_THUIS = 'niet_thuis';
    case NIET_LEVERBAAR = 'niet_leverbaar';
    case BESCHADIGD = 'beschadigd';
}
