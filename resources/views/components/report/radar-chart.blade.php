@props(['id', 'labels' => [], 'datasets' => [], 'max' => 5, 'height' => '60vh'])

{{-- Chart.js radar with the same palette/options as the Spiderweb Analysis page. --}}
<div style="position: relative; min-height: {{ $height }};">
    <canvas id="{{ $id }}"></canvas>
</div>

@once
    @push('scripts')
        <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    @endpush
@endonce

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const palette = ['#e60049', '#0bb4ff', '#50e991', '#e6d800', '#9b19f5', '#ffa300', '#dc0ab4', '#b3d4ff', '#00bfa0'];
    const datasets = @json($datasets).map(function (dataset, index) {
        const color = palette[index % palette.length];
        return {
            label: dataset.label,
            data: dataset.data,
            fill: true,
            backgroundColor: color + '1A',
            borderColor: color,
            pointBackgroundColor: color,
            pointBorderColor: '#fff',
            borderWidth: 2
        };
    });

    new Chart(document.getElementById(@json($id)), {
        type: 'radar',
        data: { labels: @json($labels), datasets: datasets },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: { r: { suggestedMin: 0, suggestedMax: {{ (int) $max }}, ticks: { stepSize: 1, backdropColor: 'transparent' } } },
            plugins: {
                legend: { position: 'bottom', labels: { usePointStyle: true, boxWidth: 10 } },
                tooltip: { mode: 'index', intersect: false }
            }
        }
    });
});
</script>
@endpush
