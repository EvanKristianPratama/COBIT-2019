@if (! empty($items))
    <ul class="{{ $listClass ?? 'mb-0 ps-3' }}">
        @foreach ($items as $item)
            <li>@include('assessment.partials.evidence-link-item', ['item' => $item])</li>
        @endforeach
    </ul>
@else
    <span class="text-muted">{{ $emptyText ?? '-' }}</span>
@endif
