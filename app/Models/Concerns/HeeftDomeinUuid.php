<?php

namespace App\Models\Concerns;

use Illuminate\Support\Str;

trait HeeftDomeinUuid
{
    protected static function bootHeeftDomeinUuid(): void
    {
        static::creating(function ($model): void {
            $kolom = $model->domeinUuidKolom();
            if (! filled($model->getAttribute($kolom))) {
                $model->setAttribute($kolom, (string) Str::uuid());
            }
        });
    }

    abstract public function domeinUuidKolom(): string;
}
