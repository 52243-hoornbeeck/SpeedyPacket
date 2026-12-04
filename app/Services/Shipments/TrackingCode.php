<?php

namespace App\Services\Shipments;

use App\Models\Shipment;
use BaconQrCode\Renderer\GDLibRenderer;
use BaconQrCode\Writer;
use Illuminate\Validation\ValidationException;
use LogicException;

class TrackingCode
{
    private const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    public function generate(): string
    {
        do {
            $code = '';
            for ($index = 0; $index < 16; $index++) {
                $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
        } while (Shipment::where('tracking_code', $code)->exists());

        return $code;
    }

    public function payload(string $code): string
    {
        $secret = config('services.qr.signing_secret');
        if (! is_string($secret) || strlen($secret) < 32) {
            throw new LogicException('De QR-ondertekeningssleutel is niet ingesteld. Voer stap 2 uit.');
        }

        return 'SP1:'.$code.':'.hash_hmac('sha256', 'SP1:'.$code, $secret);
    }

    public function decode(string $value, string $method): string
    {
        if ($method === 'qr') {
            if (preg_match('/^SP1:([0-9A-HJKMNP-TV-Z]{16}):[a-f0-9]{64}$/D', trim($value), $matches)
                && hash_equals($this->payload($matches[1]), trim($value))) {
                return $matches[1];
            }

            throw ValidationException::withMessages(['code' => 'Deze QR-code is ongeldig. Gebruik de Track & Trace-code op het label.']);
        }

        $code = strtoupper(preg_replace('/\s+/', '', $value));
        if (! preg_match('/^[0-9A-HJKMNP-TV-Z]{16}$/D', $code)) {
            throw ValidationException::withMessages(['code' => 'Vul de volledige Track & Trace-code van 16 tekens in.']);
        }

        return $code;
    }

    public function image(string $code): string
    {
        $png = (new Writer(new GDLibRenderer(300, 4)))->writeString($this->payload($code));

        return 'data:image/png;base64,'.base64_encode($png);
    }
}
