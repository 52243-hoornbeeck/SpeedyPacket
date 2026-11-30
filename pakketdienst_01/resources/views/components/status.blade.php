@props(['code' => null, 'label' => null])
@php($tone = in_array($code, ['afgeleverd','afgeleverd_buren'], true) ? 'teal' : (in_array($code, ['niet_thuis','beschadigd','niet_leverbaar','retour_distributie','naar_verzamelpunt'], true) ? 'amber' : 'blue'))
<span class="badge {{ $tone }}"><span class="badge-dot"></span>{{ $label ?? 'Nog geen status' }}</span>
