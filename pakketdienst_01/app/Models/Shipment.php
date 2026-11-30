<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class Shipment extends Model
{
    protected $fillable = [
        'sender_name', 'sender_street', 'sender_house_number', 'sender_addition',
        'sender_postcode', 'sender_city', 'recipient_name', 'recipient_email',
        'recipient_street', 'recipient_house_number', 'recipient_addition',
        'recipient_postcode', 'recipient_city', 'weight_grams', 'length_cm',
        'width_cm', 'height_cm', 'package_type',
    ];

    protected $attributes = ['sender_addition' => '', 'recipient_addition' => ''];

    protected function casts(): array
    {
        return [
            'sender_house_number' => 'integer', 'recipient_house_number' => 'integer',
            'weight_grams' => 'integer', 'length_cm' => 'decimal:2',
            'width_cm' => 'decimal:2', 'height_cm' => 'decimal:2',
            'tracking_mail_sent_at' => 'datetime',
        ];
    }

    protected function recipientEmail(): Attribute
    {
        return Attribute::make(set: fn (string $value): string => Str::lower(trim($value)));
    }

    protected function senderPostcode(): Attribute
    {
        return Attribute::make(set: fn (string $value): string => Str::upper(preg_replace('/\s+/', '', $value)));
    }

    protected function recipientPostcode(): Attribute
    {
        return Attribute::make(set: fn (string $value): string => Str::upper(preg_replace('/\s+/', '', $value)));
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_id');
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class, 'recipient_region_code', 'code');
    }

    public function scans(): HasMany
    {
        return $this->hasMany(ShipmentScan::class, 'shipment_id')->orderBy('id');
    }

    public function latestScan(): HasOne
    {
        return $this->hasOne(ShipmentScan::class, 'shipment_id')->latestOfMany();
    }

    // In deze deeloplevering zijn alleen de betrokken klantaccounts bevoegd.
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if (!$user->hasRole('klant') || !$user->hasVerifiedEmail()) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $visible) use ($user): void {
            $visible->where('sender_id', $user->id)->orWhere('recipient_id', $user->id)
                ->orWhere(fn (Builder $recipient) => $recipient->whereNull('recipient_id')->where('recipient_email', $user->email));
        });
    }
}
