@extends('layouts.app')

@section('content')
<div class="container py-4">
    <div class="card border-0 shadow-sm mb-4" style="background: linear-gradient(135deg, #081a3d, #0f2b5c); color: #fff;">
        <div class="card-body p-4 d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
            <div>
                <h1 class="h4 fw-bold mb-1">Review Self-Assessment</h1>
                <div class="small text-white-50">Eval #{{ $evaluation->eval_id }} · {{ $evaluation->organization?->organization_name ?? '-' }} ({{ $evaluation->tahun ?? '-' }})</div>
            </div>
            <div class="d-flex gap-2 flex-wrap">
                @include('assessment.partials.translate-toggle', ['buttonClass' => 'btn btn-outline-light btn-sm px-3'])
                <a href="{{ route('assessment.show', $evaluation->encrypted_id) }}" class="btn btn-outline-light btn-sm px-3">
                    Buka Detail Resmi
                </a>
                <a href="{{ route('assessment.assignments.index') }}" class="btn btn-light btn-sm px-3 fw-semibold">
                    Kembali ke Directory
                </a>
            </div>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="status">
            <i class="fas fa-circle-check me-2"></i>{{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        </div>
    @endif

    @if($errors->any())
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="fas fa-circle-exclamation me-2"></i>{{ $errors->first() }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        </div>
    @endif

    @if($assignments->isEmpty())
        <div class="card border-0 shadow-sm">
            <div class="card-body text-center py-5 text-muted">
                <i class="fas fa-users-slash fa-3x opacity-25 mb-3 d-block"></i>
                <h5 class="text-dark fw-semibold mb-1">Belum ada Auditee yang ditugaskan</h5>
                <p class="small mb-3">Tambahkan penugasan Self-Assessment melalui halaman Manage &amp; Assign Assessment.</p>
                <a href="{{ route('assessment.assignments.index') }}" class="btn btn-primary btn-sm rounded-pill px-4">Kelola Penugasan</a>
            </div>
        </div>
    @else
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body">
                <div class="small text-muted text-uppercase fw-bold mb-2">Pilih Auditee</div>
                <div class="d-flex flex-wrap gap-2">
                    @foreach($assignments as $assignmentItem)
                        @php
                            $isSelected = $selectedAssignment && $selectedAssignment->id === $assignmentItem->id;
                        @endphp
                        <a href="{{ route('assessment.self-assessment.review', ['evalId' => $evaluation->encrypted_id, 'assignment_id' => $assignmentItem->id]) }}"
                           class="btn btn-sm px-3 {{ $isSelected ? 'btn-primary' : 'btn-outline-secondary' }}">
                            {{ $assignmentItem->user?->name ?? 'User' }}
                            <span class="badge bg-light text-dark border ms-1">
                                {{ $assignmentItem->statusLabel() }}
                            </span>
                        </a>
                    @endforeach
                </div>
            </div>
        </div>

        @if($selectedAssignment)
            <div class="card border shadow-sm mb-4">
                <div class="card-body d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                    <div>
                        <h5 class="fw-bold mb-1">{{ $selectedAssignment->user?->name ?? '-' }} ({{ $selectedAssignment->user?->email ?? '-' }})</h5>
                        <div class="d-flex flex-wrap gap-1 align-items-center">
                            <span class="small text-muted me-1">GAMO Ditugaskan:</span>
                            @foreach($selectedAssignment->objectiveIds() as $gamoId)
                                <span class="badge bg-light text-dark border">{{ $gamoId }}</span>
                            @endforeach
                        </div>
                        @if($selectedAssignment->assessor_note)
                            <div class="small text-muted mt-2"><strong>Catatan Penugasan:</strong> {{ $selectedAssignment->assessor_note }}</div>
                        @endif
                    </div>
                    <div class="text-md-end">
                        <span class="badge bg-light text-dark border px-3 py-2">
                            Status: {{ $selectedAssignment->statusLabel() }}
                        </span>
                        @if($selectedAssignment->submitted_at)
                            <div class="small text-muted mt-1">Dikirim {{ $selectedAssignment->submitted_at->format('d M Y H:i') }}</div>
                        @endif
                    </div>
                </div>
            </div>

            @if($evaluation->status === 'finished')
                <div class="alert alert-warning" role="status">
                    <i class="fas fa-lock me-2"></i>Assessment berstatus <strong>Finished</strong>. Adopsi ke nilai resmi dinonaktifkan.
                </div>
            @endif

            @foreach($comparisonGroups as $group)
                <form method="POST" action="{{ route('assessment.self-assessment.adopt', $evaluation->encrypted_id) }}" class="card border-0 shadow-sm mb-4 js-adopt-form">
                    @csrf
                    <input type="hidden" name="assignment_id" value="{{ $selectedAssignment->id }}">

                    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <h5 class="mb-0 fw-bold text-dark">{{ $group['objective_id'] }} — {{ $group['objective_name'] }}</h5>
                        @if($evaluation->status !== 'finished' && $group['filled_count'] > 0)
                            <button type="submit" class="btn btn-primary btn-sm px-3">
                                Adopsi Activity Terpilih
                            </button>
                        @endif
                    </div>

                    <div class="table-responsive" tabindex="0" role="region" aria-label="Perbandingan {{ $group['objective_id'] }}">
                        <table class="table table-bordered table-sm align-middle mb-0">
                            <thead class="table-secondary align-middle">
                                <tr>
                                    <th class="text-center" style="width: 44px;">
                                        <input type="checkbox" class="form-check-input js-select-all-group" aria-label="Pilih semua activity terisi pada {{ $group['objective_id'] }}">
                                    </th>
                                    <th style="width: 150px;">Practice</th>
                                    <th class="text-center" style="width: 48px;">NO</th>
                                    <th>Activity</th>
                                    <th class="text-center" style="width: 90px;">Capability Level</th>
                                    <th class="text-center" style="width: 85px;">Rating</th>
                                    <th style="width: 18%;">Evidence</th>
                                    <th style="width: 18%;">Notes</th>
                                    <th class="text-center" style="width: 120px;">Adopsi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($group['rows']->groupBy('practice_id') as $practiceRows)
                                    @php
                                        $practiceRows = $practiceRows->values();
                                        // Merge consecutive rows with the same capability level, like the COBIT reference.
                                        $levelSpans = [];
                                        $runStart = 0;
                                        foreach ($practiceRows as $index => $practiceRow) {
                                            if ($index > 0 && $practiceRows[$index - 1]['capability_lvl'] === $practiceRow['capability_lvl']) {
                                                $levelSpans[$runStart]++;
                                                $levelSpans[$index] = 0;
                                            } else {
                                                $runStart = $index;
                                                $levelSpans[$index] = 1;
                                            }
                                        }
                                    @endphp
                                    @foreach($practiceRows as $rowIndex => $row)
                                        @php
                                            $self = $row['self_entry'];
                                        @endphp
                                        <tr>
                                            <td class="text-center">
                                                @if($self && $evaluation->status !== 'finished')
                                                    <input type="checkbox"
                                                           class="form-check-input js-adopt-checkbox"
                                                           name="activity_ids[]"
                                                           value="{{ $row['activity_id'] }}"
                                                           aria-label="Pilih activity {{ $row['practice_id'] }} nomor {{ $row['activity_number'] }}">
                                                @endif
                                            </td>
                                            @if($rowIndex === 0)
                                                <td class="align-top" rowspan="{{ $practiceRows->count() }}">
                                                    <div class="fw-semibold">{{ $row['practice_id'] }}</div>
                                                    <div class="small text-muted" data-translate>{{ $row['practice_name'] }}</div>
                                                </td>
                                            @endif
                                            <td class="text-center fw-semibold">{{ $row['activity_number'] }}</td>
                                            <td class="small"><span data-translate>{{ $row['description'] }}</span></td>
                                            @if($levelSpans[$rowIndex] > 0)
                                                <td class="text-center fw-semibold" rowspan="{{ $levelSpans[$rowIndex] }}">{{ $row['capability_lvl'] ?: '-' }}</td>
                                            @endif
                                            <td class="text-center small fw-bold {{ \App\Models\SelfAssessmentEntry::ratingCssClassFor($self?->level_achieved) }}">
                                                {{ $self?->level_achieved ?: '-' }}
                                            </td>
                                            <td class="small">
                                                @include('assessment.partials.evidence-link-list', [
                                                    'items' => $self ? $self->normalizedEvidenceNames() : [],
                                                    'listClass' => 'mb-0 ps-3',
                                                ])
                                            </td>
                                            <td class="small">
                                                @if($self && $self->notes)
                                                    <div class="text-dark" style="white-space: pre-wrap;">{{ $self->notes }}</div>
                                                @else
                                                    <span class="text-muted">-</span>
                                                @endif
                                            </td>
                                            <td class="text-center small">
                                                @if($self && $self->adopted_at)
                                                    <span class="badge bg-light text-dark border">Diadopsi</span>
                                                    <div class="text-muted mt-1" style="font-size: 0.72rem;">
                                                        {{ $self->adopted_at->format('d M H:i') }}
                                                    </div>
                                                @elseif($self)
                                                    <span class="text-muted">Menunggu review</span>
                                                @else
                                                    <span class="text-muted">-</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </form>
            @endforeach
        @endif
    @endif
</div>

@include('assessment.partials.evidence-detail-modal', ['modalEvidences' => $evidences ?? []])

<script>
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('.js-select-all-group').forEach((toggle) => {
        toggle.addEventListener('change', () => {
            const table = toggle.closest('table');
            table?.querySelectorAll('.js-adopt-checkbox').forEach((cb) => {
                cb.checked = toggle.checked;
            });
        });
    });

    document.querySelectorAll('.js-adopt-form').forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (form.querySelectorAll('.js-adopt-checkbox:checked').length === 0) {
                event.preventDefault();
                alert('Pilih minimal satu activity yang memiliki isian Self-Assessment untuk diadopsi.');
            }
        });
    });
});
</script>
<style>
    .rating-full { background-color: #198754 !important; color: #fff !important; }
    .rating-high { background-color: #0dcaf0 !important; color: #042c55 !important; }
    .rating-medium { background-color: #ffe69c !important; color: #5c4705 !important; }
    .rating-low { background-color: #f8d7da !important; color: #842029 !important; }
</style>
@endsection
