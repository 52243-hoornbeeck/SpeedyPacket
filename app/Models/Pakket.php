<?php

namespace App\Models;

use App\Domein\Adres;
use App\Domein\Bezorgpoging;
use App\Domein\Facturatie;
use App\Domein\Retour;
use App\Domein\Scan;
use App\Domein\Verzendlabel;
use App\Enums\BezorgResultaat;
use App\Enums\PakketStatus;
use App\Enums\ScanType;
use App\Models\Concerns\HeeftDomeinUuid;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Str;

class Pakket extends Model
{
    use HeeftDomeinUuid;

    protected $table = 'shipments';

    public function domeinUuidKolom(): string
    {
        return 'pakket_id';
    }

    // IDs, trackingcode en rayon worden door de applicatie zelf toegewezen.
    protected $fillable = [
        'sender_name',
        'sender_street',
        'sender_house_number',
        'sender_addition',
        'sender_postcode',
        'sender_city',
        'recipient_name',
        'recipient_email',
        'recipient_street',
        'recipient_house_number',
        'recipient_addition',
        'recipient_postcode',
        'recipient_city',
        'weight_grams',
        'length_cm',
        'width_cm',
        'height_cm',
        'package_type',
        'is_letterbox',
        'signature_required',
    ];

    protected $attributes = [
        'sender_addition' => '',
        'recipient_addition' => '',
    ];

    protected function casts(): array
    {
        return [
            'sender_house_number' => 'integer',
            'recipient_house_number' => 'integer',
            'weight_grams' => 'integer',
            'length_cm' => 'decimal:2',
            'width_cm' => 'decimal:2',
            'height_cm' => 'decimal:2',
            'tracking_mail_sent_at' => 'datetime',
            'is_letterbox' => 'boolean',
            'signature_required' => 'boolean',
        ];
    }

    // Sla het e-mailadres op zoals de database het verwacht.
    protected function recipientEmail(): Attribute
    {
        return Attribute::make(
            set: fn (string $value): string => Str::lower(trim($value)),
        );
    }

    // Postcodes worden zonder spatie en met hoofdletters opgeslagen.
    protected function senderPostcode(): Attribute
    {
        return Attribute::make(
            set: fn (string $value): string => Str::upper(str_replace(' ', '', trim($value))),
        );
    }

    // Gebruik hetzelfde postcodeformaat voor de ontvanger.
    protected function recipientPostcode(): Attribute
    {
        return Attribute::make(
            set: fn (string $value): string => Str::upper(str_replace(' ', '', trim($value))),
        );
    }

    // De gebruiker die het pakket heeft aangemeld.
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    // De ontvanger kan later aan een geverifieerd account worden gekoppeld.
    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_id');
    }

    // De koerier aan wie de zending is toegewezen.
    public function courier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'courier_id');
    }

    // Een open pakket kan alleen door een actieve, geverifieerde
    // chauffeur uit het juiste rayon worden verwerkt.
    public function heeftGeldigeChauffeur(): bool
    {
        $chauffeur = $this->courier;

        return $chauffeur !== null && $chauffeur->hasRole('koerier')
            && $chauffeur->hasVerifiedEmail()
            && $chauffeur->courier_region_code === $this->recipient_region_code;
    }

    public function scopeMetGeldigeChauffeur(EloquentBuilder $query, bool $geldig = true): EloquentBuilder
    {
        $voorwaarden = fn (EloquentBuilder $courier) => $courier
            ->where('account_role', 'koerier')->where('is_active', true)
            ->whereNotNull('email_verified_at')
            ->whereColumn('users.courier_region_code', 'shipments.recipient_region_code');

        return $geldig ? $query->whereHas('courier', $voorwaarden) : $query->whereDoesntHave('courier', $voorwaarden);
    }

    // Het bestemmingsrayon, inclusief de plek in het sorteercentrum.
    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class, 'recipient_region_code', 'code');
    }

    // De laatst vastgelegde stap bepaalt de actuele status van het pakket.
    public function status(): HasOneThrough
    {
        return $this->hasOneThrough(
            ShipmentStatus::class,
            ShipmentScan::class,
            'shipment_id',
            'code',
            'id',
            'status_code',
        )->whereExists(function (Builder $query): void {
            $query->selectRaw('1')
                ->from('shipment_progress')
                ->whereColumn('shipment_progress.shipment_id', 'shipment_events.shipment_id')
                ->whereColumn('shipment_progress.status_code', 'shipment_events.status_code');
        });
    }

    // Alle geregistreerde stappen in de volgorde waarin ze zijn vastgelegd.
    public function scans(): HasMany
    {
        return $this->hasMany(ShipmentScan::class, 'shipment_id')->orderBy('id');
    }

    // De laatste geaccepteerde gebeurtenis, volgens de databaseview.
    public function latestScan(): HasOne
    {
        return $this->hasOne(ShipmentScan::class, 'shipment_id')->latestOfMany();
    }

    // De unieke exportregel die dubbele facturatie voorkomt.
    public function billingExportItem(): HasOne
    {
        return $this->hasOne(BillingExportItem::class, 'shipment_id');
    }

    // Een zending is bezorgd zodra de laatste stap afgeleverd is.
    public function isDelivered(): bool
    {
        return $this->transportStatus()?->isBezorgd() ?? false;
    }

    public function transportStatus(): ?PakketStatus
    {
        return PakketStatus::tryFrom($this->latestScan?->status_code ?? '');
    }

    // Facturatie is een automatisch afgeleide stand; het afleverbewijs blijft intact.
    public function facturatie(): ?Facturatie
    {
        return $this->isDelivered() ? Facturatie::vanPakket($this) : null;
    }

    public function huidigeStatus(): ?PakketStatus
    {
        return $this->facturatie()?->status ?? $this->transportStatus();
    }

    public function scopeMetStatus(EloquentBuilder $query, PakketStatus $status): EloquentBuilder
    {
        if (! $status->isFacturatie()) {
            return $query->whereHas('latestScan', fn ($scan) => $scan->where('status_code', $status->value));
        }

        $query->whereHas('latestScan', fn ($scan) => $scan->whereIn('status_code', ['afgeleverd', 'afgeleverd_buren']));

        return $status === PakketStatus::GEFACTUREERD
            ? $query->whereHas('billingExportItem', fn ($item) => $item->whereNotNull('confirmed_at'))
            : $query->whereDoesntHave('billingExportItem', fn ($item) => $item->whereNotNull('confirmed_at'));
    }

    public function gewichtKg(): ?float
    {
        return $this->weight_grams === null ? null : $this->weight_grams / 1000;
    }

    public function brievenbusLabel(): string
    {
        return $this->is_letterbox === null ? 'Niet opgegeven' : ($this->is_letterbox ? 'Ja' : 'Nee');
    }

    public function handtekeningLabel(): string
    {
        return $this->signature_required === null ? 'Niet opgegeven' : ($this->signature_required ? 'Ja' : 'Nee');
    }

    public function verzendAdres(): Adres
    {
        return Adres::vanPakket($this, 'sender');
    }

    public function afleverAdres(): Adres
    {
        return Adres::vanPakket($this, 'recipient');
    }

    public function sorteerlaan(): BelongsTo
    {
        return $this->belongsTo(Sorteerlaan::class, 'recipient_region_code', 'code');
    }

    public function statusWijzigingen(): HasMany
    {
        return $this->hasMany(StatusWijziging::class, 'shipment_id')->orderBy('id');
    }

    public function scanRegistraties(): \Illuminate\Support\Collection
    {
        return $this->scans->filter(fn ($wijziging) => ScanType::tryFrom($wijziging->entry_method) !== null)
            ->map(fn ($wijziging) => Scan::vanWijziging($wijziging, $this->tracking_code))->values();
    }

    public function bezorgPogingen(): \Illuminate\Support\Collection
    {
        return $this->scans->filter(fn ($wijziging) => BezorgResultaat::tryFrom($wijziging->status_code) !== null)
            ->map(fn ($wijziging) => Bezorgpoging::vanWijziging($wijziging))->values();
    }

    public function retouren(): \Illuminate\Support\Collection
    {
        return $this->scans->filter(fn ($wijziging) => in_array($wijziging->status_code, PakketStatus::retourCodes(), true))
            ->map(fn ($wijziging) => Retour::vanWijziging($wijziging))->values();
    }

    public function notificaties(): HasMany
    {
        return $this->hasMany(Notificatie::class, 'pakket_id', 'pakket_id')->orderBy('verzonden_op');
    }

    public function verzendlabel(): Verzendlabel
    {
        return Verzendlabel::vanPakket($this);
    }

    // Persoonsgegevens worden alleen aan de betrokken klant of bevoegde medewerker getoond.
    public function scopeVisibleTo(EloquentBuilder $query, User $user): EloquentBuilder
    {
        if ($user->hasRole('distributie')) {
            return $query;
        }

        if ($user->hasRole('koerier')) {
            return $query->where('courier_id', $user->id)
                ->where('recipient_region_code', $user->courier_region_code);
        }

        if ($user->hasRole('klant') && $user->hasVerifiedEmail()) {
            return $query->where(function (EloquentBuilder $query) use ($user): void {
                $query->where('sender_id', $user->id)->orWhere('recipient_id', $user->id)
                    ->orWhere(fn (EloquentBuilder $recipient) => $recipient->whereNull('recipient_id')->where('recipient_email', $user->email));
            });
        }

        return $query->whereRaw('1 = 0');
    }

    // Gebruik de actuele status en exportregel om de facturatiestand te bepalen.
    public function billingStatus(): string
    {
        if ($this->billingExportItem?->confirmed_at !== null) {
            return 'gefactureerd';
        }

        if ($this->billingExportItem !== null) {
            return 'geexporteerd';
        }

        return $this->isDelivered() ? 'klaar_voor_export' : 'nog_niet_bezorgd';
    }
}
