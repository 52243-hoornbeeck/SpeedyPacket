@props(['code' => null, 'label' => null])
@php
    $status = \App\Enums\PakketStatus::tryFrom($code ?? '');
    $tone = $status?->isBezorgd() || $status === \App\Enums\PakketStatus::GEFACTUREERD ? 'teal' : ($status?->isAfwijking() || $status?->isFacturatie() ? 'amber' : 'blue');
@endphp
<span class="badge {{ $tone }}"><span class="badge-dot"></span>{{ $status?->label() ?? $label ?? 'Nog geen status' }}</span>
