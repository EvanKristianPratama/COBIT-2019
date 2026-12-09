@extends('layouts.app')

@section('content')
@php
    $routeEvalId = $evaluation->encrypted_id;
    $selfAssessmentRows = $selfAssessment['rows'] ?? [];
    $selfRadar = $selfAssessment['radar'] ?? ['labels' => [], 'datasets' => []];
    $canManageResult = (bool) ($canManageResult ?? false);
@endphp

<div class="container-fluid p-4">
    <x-page-hero title="Hasil Assessment" :subtitle="($evaluation->organization?->organization_name ?? '-').' · '.($evaluation->tahun ?? '-')">
        @can('assessments.view')
            <a href="{{ route('assessment.report', $routeEvalId) }}" class="btn btn-outline-light btn-sm px-3">
                <i class="fas fa-table me-2"></i>Report Lengkap
            </a>
        @endcan
        <a href="{{ route('assessment.index') }}" class="btn btn-light btn-sm rounded-pill px-3">
            <i class="fas fa-list me-2"></i>Back to List
        </a>
    </x-page-hero>

    @if($isRaciScoped && ! $hasCobitRoles)
        <div class="alert alert-warning border-0 shadow-sm small">
            <i class="fas fa-user-tag me-2"></i>Role COBIT belum di-assign ke akun anda, jadi detail activity tidak bisa dibuka. Hubungi admin.
        </div>
    @endif


    @if($selfAssessmentRows !== [])
        <div class="card shadow-sm border mb-4" id="self-assessment-result-card">
            <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <h6 class="mb-0 fw-bold text-dark">Hasil Self-Assessment</h6>
                @if($canManageResult)
                    <a href="{{ route('assessment.self-assessment.review', $routeEvalId) }}" class="btn btn-sm btn-outline-secondary">
                        Review Self-Assessment
                    </a>
                @endif
            </div>
            @if(count($selfRadar['labels'] ?? []) >= 3)
                <div class="card-body border-bottom">
                    <x-report.radar-chart id="self-assessment-radar" :labels="$selfRadar['labels']" :datasets="$selfRadar['datasets']" height="340px" />
                </div>
            @endif
            <div class="table-responsive">
                <table class="table table-sm table-bordered table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            @if($canManageResult)
                                <th>Auditee</th>
                            @endif
                            <th style="width: 90px;">GAMO</th>
                            <th>Nama</th>
                            <th class="text-center" style="width: 110px;">Status</th>
                            <th class="text-center" style="width: 120px;">Progres</th>
                            <th class="text-center" style="width: 150px;">Capability Self-Assessment</th>
                            <th class="text-center" style="width: 130px;">Capability Utama</th>
                            <th class="text-center" style="width: 80px;">Target</th>
                            <th class="text-center" style="width: 150px;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($selfAssessmentRows as $selfRow)
                            <tr>
                                @if($canManageResult)
                                    <td class="small fw-semibold">{{ $selfRow['auditee_name'] }}</td>
                                @endif
                                <td class="fw-semibold">{{ $selfRow['objective_id'] }}</td>
                                <td class="small">{{ $selfRow['objective_name'] }}</td>
                                <td class="text-center">
                                    <span class="badge bg-light text-dark border">{{ $selfRow['status_label'] }}</span>
                                </td>
                                <td class="text-center small text-muted">{{ $selfRow['filled_count'] }}/{{ $selfRow['total_count'] }} activity</td>
                                <td class="text-center fw-bold">{{ $selfRow['self_level'] }}</td>
                                <td class="text-center">{{ $selfRow['official_level'] === null ? '-' : $selfRow['official_level'] }}</td>
                                <td class="text-center">{{ $selfRow['target'] ?? '-' }}</td>
                                <td class="text-center">
                                    @if($selfRow['action_url'])
                                        <a href="{{ $selfRow['action_url'] }}" class="btn btn-sm btn-outline-secondary">
                                            {{ $selfRow['action_label'] }}
                                        </a>
                                    @else
                                        <span class="text-muted small">-</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    @if($gamoRows === [] && $selfAssessmentRows === [])
        <div class="text-center py-5 bg-white rounded shadow-sm border text-muted">
            Belum ada nilai GAMO pada assessment ini.
        </div>
    @elseif($gamoRows !== [])
        {{-- Hasil Assessment Utama --}}
        <div class="card shadow-sm border mb-4" id="official-assessment-result-card">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h6 class="mb-0 fw-bold text-dark">Hasil Assessment Utama · Spiderweb Capability Level</h6>
                @if($targetMaturity !== null)
                    <span class="small text-muted">Target maturity: <strong>{{ $targetMaturity }}</strong></span>
                @endif
            </div>
            <div class="card-body">
                <x-report.radar-chart id="result-radar" :labels="$radar['labels']" :datasets="$radar['datasets']" />
            </div>
        </div>

        {{-- Nilai per GAMO → detail activity --}}
        @include('assessment.result.partials.gamo-table')
    @endif
</div>
@endsection
