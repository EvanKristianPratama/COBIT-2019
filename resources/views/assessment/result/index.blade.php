@extends('layouts.app')

@section('content')
@php($routeEvalId = $evaluation->encrypted_id)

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

    @if($gamoRows === [])
        <div class="text-center py-5 bg-white rounded shadow-sm border text-muted">
            <i class="fas fa-spider fa-3x opacity-25 mb-2 d-block"></i>Belum ada nilai GAMO pada assessment ini.
        </div>
    @else
        {{-- 1. Spiderweb: nilai GAMO per scope --}}
        <div class="card shadow-sm border-0 mb-4">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h6 class="mb-0 fw-bold text-primary"><i class="fas fa-spider me-2"></i>Spiderweb Capability Level</h6>
                @if($targetMaturity !== null)
                    <span class="small text-muted">Target maturity: <strong>{{ $targetMaturity }}</strong></span>
                @endif
            </div>
            <div class="card-body">
                <x-report.radar-chart id="result-radar" :labels="$radar['labels']" :datasets="$radar['datasets']" />
            </div>
        </div>

        {{-- 2. Nilai per GAMO → detail activity --}}
        @include('assessment.result.partials.gamo-table')
    @endif
</div>
@endsection
