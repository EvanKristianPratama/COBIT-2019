@props(['letter' => null])

@php
    $styles = [
        'A' => ['bg-danger', 'Accountable'],
        'R' => ['bg-primary', 'Responsible'],
        'C' => ['bg-warning text-dark', 'Consulted'],
        'I' => ['bg-secondary', 'Informed'],
    ];
    [$class, $label] = $styles[$letter] ?? ['bg-light text-muted border', 'Tidak terlibat'];
@endphp

<span {{ $attributes->merge(['class' => "badge rounded-pill {$class}"]) }} title="{{ $label }}">{{ $letter ?? '-' }}</span>
