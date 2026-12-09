@php
    $showSelfTaskColumn = $evaluations->getCollection()->contains(fn ($eval) => ($eval->self_assignment ?? null) !== null);
    $filterColumns = $assessmentColumns + ($showSelfTaskColumn ? ['self_task' => 'Tugas Anda', 'self_progress' => 'Progres'] : []);
@endphp
@include('assessment.partials.column-filter', ['assessmentColumns' => $filterColumns])
<div class="table-responsive">
    <table class="table table-bordered table-hover table-sm align-middle shadow-sm bg-white assessment-list-table">
        <thead class="table-secondary text-center align-middle">
            <tr style="border-bottom: 2px solid #dee2e6;">
                @foreach($assessmentColumns as $columnKey => $columnLabel)
                    @php
                        $isSortable = in_array($columnKey, ['year', 'id', 'updated'], true);
                        $isActive = ($sortBy ?? 'year') === $columnKey || (($columnKey === 'year') && ($sortBy ?? '') === 'tahun');
                        $currentDir = $sortDirection ?? 'desc';
                        $nextDir = ($isActive && $currentDir === 'desc') ? 'asc' : 'desc';
                        $sortUrl = request()->fullUrlWithQuery(['sort_by' => $columnKey, 'sort_direction' => $nextDir, 'my_page' => 1, 'assigned_page' => 1]);
                    @endphp
                    @if($isSortable)
                        <th data-column="{{ $columnKey }}" class="text-center align-middle sortable-column-header">
                            <a href="{{ $sortUrl }}" class="sortable-header-link text-dark text-decoration-none d-inline-flex align-items-center justify-content-center gap-1" title="Urutkan berdasarkan {{ $columnLabel }} ({{ $nextDir === 'asc' ? 'Terlama ke Terbaru' : 'Terbaru ke Terlama' }})">
                                <span>{{ $columnLabel }}</span>
                                <span class="sort-icon-wrapper">
                                    @if($isActive)
                                        <i class="fas fa-sort-{{ $currentDir === 'asc' ? 'up' : 'down' }} text-primary"></i>
                                    @else
                                        <i class="fas fa-sort text-muted opacity-40"></i>
                                    @endif
                                </span>
                            </a>
                        </th>
                    @else
                        <th data-column="{{ $columnKey }}">{{ $columnLabel }}</th>
                    @endif
                @endforeach
                @if($showSelfTaskColumn)
                    <th data-column="self_task" class="text-center align-middle">Tugas Anda</th>
                    <th data-column="self_progress" class="text-center align-middle">Progres</th>
                @endif
                <th class="text-center assessment-actions-column">Aksi</th>
            </tr>
        </thead>
        <tbody>
            @foreach($evaluations as $evaluation)
                @include('assessment.partials.evaluation-rows', [
                    'evaluation' => $evaluation,
                    'showSelfTaskColumn' => $showSelfTaskColumn,
                ])
            @endforeach
        </tbody>
    </table>
</div>
<div class="d-flex justify-content-end mt-3">
    {{ $evaluations->appends(request()->query())->links('pagination::bootstrap-5') }}
</div>
