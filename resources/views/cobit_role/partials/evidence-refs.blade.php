{{-- Translated document references (master evidence) for one cell. --}}
@foreach($refs as $ref)
    <div class="raci-ref" title="{{ $ref['note'] }}">
        <span class="raci-ref__code">{{ $ref['code'] }}</span>
        <span class="raci-ref__name">{{ $ref['name'] }}</span>
    </div>
@endforeach

@once
    @push('styles')
        <style>
            .raci-ref { display: flex; gap: .4rem; align-items: baseline; line-height: 1.35; }
            .raci-ref + .raci-ref { margin-top: .3rem; }
            .raci-ref__code { flex: 0 0 auto; font-size: .7rem; font-weight: 700; color: #92400e; background: #fef3c7; border-radius: 4px; padding: 0 .3rem; }
            .raci-ref__name { font-weight: 600; color: #1f2937; }
        </style>
    @endpush
@endonce
