<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;

class TrackingNotification extends Mailable
{
    public function __construct(public string $trackingCode) {}

    public function build(): self
    {
        return $this->subject('SpeedyPackage – je pakket volgen')->text('mail.tracking');
    }
}
