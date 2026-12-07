@extends('layouts.app')

@section('content')
<div class="container py-4">
    <div class="card border-0 shadow-sm mb-4" style="background: linear-gradient(135deg, #081a3d, #0f2b5c); color: #fff; border-radius: 20px;">
        <div class="card-body p-4 d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
            <div>
                <div class="text-uppercase small fw-bold" style="letter-spacing: 0.08em; opacity: 0.78;">Assessor Workspace</div>
                <h1 class="h3 fw-bold mb-1">Manage &amp; Assign Assessment</h1>
                <p class="mb-0 small" style="opacity: 0.85;">Atur penugasan Auditee per organisasi, assessment, dan daftar GAMO untuk Self-Assessment.</p>
            </div>
            <div>
                <a href="{{ route('assessment.index') }}" class="btn btn-light btn-sm rounded-pill px-3 fw-semibold">
                    <i class="fas fa-arrow-left me-1"></i>Daftar Assessment
                </a>
            </div>
        </div>
    </div>

    @include('assessment.partials.evaluation-directory', [
        'isAdminConsole' => false,
        'filterActionRoute' => route('assessment.assignments.index'),
    ])
</div>
@endsection
