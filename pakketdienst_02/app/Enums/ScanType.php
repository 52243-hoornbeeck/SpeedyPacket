<?php

namespace App\Enums;

enum ScanType: string
{
    case QR_CODE = 'qr';
    case TRACK_TRACE = 'handmatig';
}
