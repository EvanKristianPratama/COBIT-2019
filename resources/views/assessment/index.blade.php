@extends('layouts.app')

@section('content')
<meta name="csrf-token" content="{{ csrf_token() }}">
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
@php
    // Fallback for older logic if needed, though controller provides specific counts now
    $totalRatableActivities = \App\Models\MstActivities::count();
    $assessmentColumns = [
        'id' => 'ID', 'organization' => 'Organisasi', 'year' => 'Tahun',
        'scope' => 'Scope', 'gamo' => 'GAMO', 'status' => 'Status',
        'maturity' => 'I&T Maturity Score', 'target_capability' => 'Average Target Capability',
        'target_maturity' => 'I&T Target Maturity', 'updated' => 'Last Update',
    ];
@endphp
<div class="container mx-auto p-6" id="page-top">
    {{-- Main Hero Card --}}
    <div class="card shadow-sm mb-4 hero-card">
        <div class="card-header hero-header py-4">
            <div>
                <div class="hero-title">COBIT 2019 : I&T Assessment Capability and Maturity</div>
            </div>

        </div>
        <div class="card-body hero-body">
            <div class="hero-quick d-flex flex-column flex-lg-row align-items-stretch justify-content-between gap-3">
                <div class="hero-stat-card mb-0 flex-fill">
                    <span class="stat-label">Total Assessment</span>
                    <span class="stat-value">{{ number_format($totalAssessments) }}</span>
                </div>
                <div class="hero-status-summary flex-fill d-flex flex-wrap gap-3">
                    <div class="hero-status-card status-finished">
                        <span class="status-label">Assessment Finish </span>
                        <span class="status-value">{{ number_format($finishedAssessments) }}</span>
                    </div>
                    <div class="hero-status-card status-draft">
                        <span class="status-label">Assessment Draft</span>
                        <span class="status-value">{{ number_format($draftAssessments) }}</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Error & Status Messages --}}
    @if($errors->any())
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <strong>Error!</strong> {{ $errors->first() }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    @php
        $selfAssignmentsCollection = $selfAssessmentAssignments ?? collect();
        $selfAssignmentCount = $selfAssignmentsCollection->count();
        $hasAnyListedAssessment = $totalAssessments > 0
            || $myAssessments->total() > 0
            || $assignedAssessments->total() > 0;
    @endphp

    @if(auth()->user()->isAdmin() || auth()->user()->can(\App\Support\Authorization\PermissionCatalog::AssessmentsInput))
        <div class="d-flex flex-wrap justify-content-end align-items-center gap-3 mb-4">
            <a href="{{ route('assessment.assignments.index') }}" class="btn btn-outline-primary rounded-pill px-3 fw-bold">
                <i class="fas fa-user-plus me-2"></i>Manage &amp; Assign Auditee
            </a>
        </div>
    @endif

    {{-- Assessments List --}}
    @if($hasAnyListedAssessment)
        {{-- My Assessments Section --}}
        @if($myAssessments->count() > 0)
            <div class="mb-5 assessment-table-section">
                <div class="section-header mb-4 d-flex justify-content-between align-items-center">
                    <div>
                        <h4 class="section-title">
                            <i class="fas fa-user me-2 text-primary"></i>
                            Assessment Saya ({{ $myAssessments->count() }})
                        </h4>
                    </div>
                    <div>
                        <div class="d-flex align-items-center gap-2">
                            <a href="{{ route('assessment.report.all') }}" class="btn btn-outline-primary rounded-pill px-3 fw-bold">
                                <i class="fas fa-chart-line me-2"></i> All Reports
                            </a>
                            @if(auth()->user()->isAdmin() || auth()->user()->can('assessments.view') || auth()->user()->can('assessments.self-assess'))
                                <a href="{{ route('master-evidence.index') }}" class="btn btn-outline-primary rounded-pill px-3 fw-bold">
                                    <i class="fas fa-folder-open me-2"></i> Master Evidence
                                </a>
                            @endif
                            @can('assessments.input')
                                <button type="button"
                                        class="btn btn-primary rounded-pill px-3 fw-bold"
                                        data-bs-toggle="modal"
                                        data-bs-target="#assessorModal"
                                        data-action="create">
                                    <i class="fas fa-plus me-2"></i>Assessment Baru
                                </button>
                            @endcan
                        </div>
                    </div>
                </div>
                @include('assessment.partials.column-filter')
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
                                                        @if($currentDir === 'asc')
                                                            <i class="fas fa-sort-up text-primary"></i>
                                                        @else
                                                            <i class="fas fa-sort-down text-primary"></i>
                                                        @endif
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
                                <th class="text-center assessment-actions-column">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($myAssessments as $evaluation)
                                @include('assessment.partials.evaluation-rows', ['evaluation' => $evaluation])
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <!-- Pagination for My Assessments -->
                <div class="d-flex justify-content-end mt-3">
                    {{ $myAssessments->appends(request()->query())->links('pagination::bootstrap-5') }}
                </div>
            </div>
        @endif

        @if($assignedAssessments->count() > 0)
            <div class="mb-5 assessment-table-section">
                <div class="section-header mb-4 d-flex justify-content-between align-items-center">
                    <div>
                        <h4 class="section-title">
                            Assessment Ditugaskan ({{ $assignedAssessments->total() }})
                        </h4>
                        @if($selfAssignmentCount > 0)
                            <p class="text-muted small mb-0 mt-1">
                                <i class="fas fa-user-edit me-1 text-primary"></i>
                                Anda ditugaskan mengisi {{ $selfAssignmentCount }} assessment. Klik <strong>Isi Self Assessment</strong> pada barisnya untuk mengisi rating N/P/L/F dan evidence GAMO Anda.
                            </p>
                        @endif
                    </div>
                    <div>
                        @if($myAssessments->total() === 0)
                            <div class="d-flex align-items-center gap-2">
                                <a href="{{ route('assessment.report.all') }}" class="btn btn-outline-primary rounded-pill px-3 fw-bold">
                                    <i class="fas fa-chart-line me-2"></i> All Reports
                                </a>
                                @if(auth()->user()->isAdmin() || auth()->user()->can('assessments.view') || auth()->user()->can('assessments.self-assess'))
                                    <a href="{{ route('master-evidence.index') }}" class="btn btn-outline-primary rounded-pill px-3 fw-bold">
                                        <i class="fas fa-folder-open me-2"></i> Master Evidence
                                    </a>
                                @endif
                                @can('assessments.input')
                                    <button type="button"
                                            class="btn btn-primary rounded-pill px-3 fw-bold"
                                            data-bs-toggle="modal"
                                            data-bs-target="#assessorModal"
                                            data-action="create">
                                        <i class="fas fa-plus me-2"></i>Assessment Baru
                                    </button>
                                @endcan
                            </div>
                        @endif
                    </div>
                </div>
                @include('assessment.partials.column-filter')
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
                                                        @if($currentDir === 'asc')
                                                            <i class="fas fa-sort-up text-primary"></i>
                                                        @else
                                                            <i class="fas fa-sort-down text-primary"></i>
                                                        @endif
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
                                <th class="text-center assessment-actions-column">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($assignedAssessments as $evaluation)
                                @include('assessment.partials.evaluation-rows', ['evaluation' => $evaluation])
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="d-flex justify-content-end mt-3">
                    {{ $assignedAssessments->appends(request()->query())->links('pagination::bootstrap-5') }}
                </div>
            </div>
        @endif

    @else
        {{-- Empty State --}}
        <div class="text-center py-5">
            <div class="card empty-state-card">
                <div class="card-body">
                    <i class="fas fa-clipboard-list text-muted mb-3" style="font-size: 4rem;"></i>
                    <h5 class="text-muted mb-3">Belum ada assessment</h5>
                    <p class="text-muted mb-4">
                        Mulai assessment pertama untuk membuka ringkasan domain seperti pada halaman detail.
                    </p>
                    @can('assessments.input')
                        <form id="createAssessmentForm" action="{{ route('assessment.create') }}" method="POST" class="d-inline">
                            @csrf
                            <button type="button" 
                                    class="btn btn-primary btn-lg hero-action-btn"
                                    data-bs-toggle="modal" 
                                    data-bs-target="#assessorModal"
                                    data-action="create">
                                <i class="fas fa-plus me-2"></i>Buat Assessment Pertama
                            </button>
                        </form>
                    @else
                        <span class="badge bg-light text-dark border">Akun ini hanya dapat melihat assessment yang sudah di-assign.</span>
                    @endcan
                </div>
            </div>
        </div>
    @endif

    {{-- Debug removed for cleaner UI --}}
</div>

@can('assessments.input')
<div class="modal fade" id="duplicateAssessmentModal" tabindex="-1" aria-labelledby="duplicateAssessmentTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" class="modal-content" id="duplicateAssessmentForm">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title" id="duplicateAssessmentTitle">Duplikasi Assessment</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <p>Salin scope, nilai, evidence, dan catatan dari assessment <strong id="duplicateSourceId"></strong> sebagai draft baru.</p>
                <label for="duplicateYear" class="form-label">Tahun assessment baru</label>
                <input type="number" class="form-control" id="duplicateYear" name="tahun" min="2000" max="2099" required>
                <div class="form-text">Tautan dokumen tetap sama. Target capability mengikuti data tahun baru dan tidak disalin. Periksa kembali nilai dan evidence.</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-primary">Duplikasi</button>
            </div>
        </form>
    </div>
</div>
<script>
document.getElementById('duplicateAssessmentModal').addEventListener('show.bs.modal', function (event) {
    const button = event.relatedTarget;
    const sourceYear = Number(button.dataset.year);
    document.getElementById('duplicateAssessmentForm').action = button.dataset.actionUrl;
    document.getElementById('duplicateSourceId').textContent = '#' + button.dataset.assessmentId;
    document.getElementById('duplicateYear').value = sourceYear >= 2000 && sourceYear < 2099 ? sourceYear + 1 : new Date().getFullYear();
});
document.getElementById('duplicateAssessmentForm').addEventListener('submit', function () {
    this.querySelector('button[type="submit"]').disabled = true;
});
</script>
@endcan

@can('assessments.input')
{{-- Assessor Info Modal (POC) --}}
<div class="modal fade" id="assessorModal" data-bs-backdrop="static" data-bs-keyboard="false" tabindex="-1" aria-labelledby="assessorModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold text-primary" id="assessorModalLabel">Informasi Assessment</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body pt-4">
                <p class="text-muted small mb-4">Silakan lengkapi data berikut sebelum melanjutkan ke halaman assessment.</p>
                
                <form id="assessorForm">
                    @if(($organizationOptions->count() ?? 0) > 1)
                        <div class="mb-3">
                            <label for="assessment_organization_id" class="form-label fw-semibold small text-uppercase text-muted">Organisasi Assessment</label>
                            <select class="form-select" id="assessment_organization_id" name="organization_id">
                                @foreach($organizationOptions as $organizationOption)
                                    <option value="{{ $organizationOption->organization_id }}" {{ (string) $selectedOrganizationId === (string) $organizationOption->organization_id ? 'selected' : '' }}>
                                        {{ $organizationOption->organization_name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    @else
                        <input type="hidden" id="assessment_organization_id" name="organization_id" value="{{ $selectedOrganizationId }}">
                    @endif

                    <div class="mb-3">
                        <label for="assessment_year" class="form-label fw-semibold small text-uppercase text-muted">Tahun Assessment</label>
                        <input type="number" class="form-control" id="assessment_year" name="assessment_year" placeholder="YYYY" min="2000" max="2099" value="{{ date('Y') }}">
                    </div>



                    <div class="mb-3">
                        <label for="nama_scope" class="form-label fw-semibold small text-uppercase text-muted">Nama Scope / Keterangan (Opsional)</label>
                        <input type="text" class="form-control" id="nama_scope" name="nama_scope" placeholder="Contoh: Audit Internal Q1">
                    </div> 

                    <div class="mb-3">
                        <label for="assessment_scope_choice" class="form-label fw-semibold small text-uppercase text-muted">Pilih Scope</label>
                        <select class="form-select" id="assessment_scope_choice" aria-describedby="assessment_scope_help">
                            <option value="">— Pilih scope —</option>
                            <optgroup label="Scope tersimpan" id="assessment_scope_saved_group"></optgroup>
                            <option value="__ALL__">Semua GAMO (40 GAMO COBIT 2019 Core Model)</option>
                            <option value="__CUSTOM__">+ Scope baru (pilih GAMO manual)</option>
                        </select>
                        <div id="assessment_scope_preview" class="small mt-2" aria-live="polite"></div>

                        <div id="assessment_scope_gamo_panel" class="gamo-selector border rounded p-3 bg-light-subtle mt-2 d-none" style="max-height: 300px; overflow-y: auto;">
                            
                            <div class="mb-3">
                                <div class="fw-bold text-dark small mb-2 border-bottom pb-1">Evaluate, Direct and Monitor (EDM)</div>
                                @foreach([
                                    'EDM01' => 'Ensured Governance Framework Setting and Maintenance',
                                    'EDM02' => 'Ensured Benefits Delivery',
                                    'EDM03' => 'Ensured Risk Optimization',
                                    'EDM04' => 'Ensured Resource Optimization',
                                    'EDM05' => 'Ensured Stakeholder Engagement'
                                ] as $code => $name)
                                    <div class="form-check">
                                        <input class="form-check-input gamo-checkbox" type="checkbox" value="{{ $code }}" id="gamo_{{ $code }}">
                                        <label class="form-check-label small text-secondary" for="gamo_{{ $code }}">
                                            <span class="fw-medium text-dark">{{ $code }}</span> - {{ $name }}
                                        </label>
                                    </div>
                                @endforeach
                            </div>

                            <div class="mb-3">
                                <div class="fw-bold text-dark small mb-2 border-bottom pb-1">Align, Plan and Organize (APO)</div>
                                @foreach([
                                    'APO01' => 'Managed I&T Management Framework',
                                    'APO02' => 'Managed Strategy',
                                    'APO03' => 'Managed Enterprise Architecture',
                                    'APO04' => 'Managed Innovation',
                                    'APO05' => 'Managed Portfolio',
                                    'APO06' => 'Managed Budget and Costs',
                                    'APO07' => 'Managed Human Resources',
                                    'APO08' => 'Managed Relationships',
                                    'APO09' => 'Managed Service Agreements',
                                    'APO10' => 'Managed Vendors',
                                    'APO11' => 'Managed Quality',
                                    'APO12' => 'Managed Risk',
                                    'APO13' => 'Managed Security',
                                    'APO14' => 'Managed Data'
                                ] as $code => $name)
                                    <div class="form-check">
                                        <input class="form-check-input gamo-checkbox" type="checkbox" value="{{ $code }}" id="gamo_{{ $code }}">
                                        <label class="form-check-label small text-secondary" for="gamo_{{ $code }}">
                                            <span class="fw-medium text-dark">{{ $code }}</span> - {{ $name }}
                                        </label>
                                    </div>
                                @endforeach
                            </div>

                            <div class="mb-3">
                                <div class="fw-bold text-dark small mb-2 border-bottom pb-1">Build, Acquire and Implement (BAI)</div>
                                @foreach([
                                    'BAI01' => 'Managed Programs',
                                    'BAI02' => 'Managed Requirements Definition',
                                    'BAI03' => 'Managed Solutions Identification and Build',
                                    'BAI04' => 'Managed Availability and Capacity',
                                    'BAI05' => 'Managed Organizational Change',
                                    'BAI06' => 'Managed IT Changes',
                                    'BAI07' => 'Managed IT Change Acceptance and Transition',
                                    'BAI08' => 'Managed Knowledge',
                                    'BAI09' => 'Managed Assets',
                                    'BAI10' => 'Managed Configuration',
                                    'BAI11' => 'Managed Projects'
                                ] as $code => $name)
                                    <div class="form-check">
                                        <input class="form-check-input gamo-checkbox" type="checkbox" value="{{ $code }}" id="gamo_{{ $code }}">
                                        <label class="form-check-label small text-secondary" for="gamo_{{ $code }}">
                                            <span class="fw-medium text-dark">{{ $code }}</span> - {{ $name }}
                                        </label>
                                    </div>
                                @endforeach
                            </div>

                            <div class="mb-3">
                                <div class="fw-bold text-dark small mb-2 border-bottom pb-1">Deliver, Service and Support (DSS)</div>
                                @foreach([
                                    'DSS01' => 'Managed Operations',
                                    'DSS02' => 'Managed Service Requests and Incidents',
                                    'DSS03' => 'Managed Problems',
                                    'DSS04' => 'Managed Continuity',
                                    'DSS05' => 'Managed Security Services',
                                    'DSS06' => 'Managed Business Process Controls'
                                ] as $code => $name)
                                    <div class="form-check">
                                        <input class="form-check-input gamo-checkbox" type="checkbox" value="{{ $code }}" id="gamo_{{ $code }}">
                                        <label class="form-check-label small text-secondary" for="gamo_{{ $code }}">
                                            <span class="fw-medium text-dark">{{ $code }}</span> - {{ $name }}
                                        </label>
                                    </div>
                                @endforeach
                            </div>

                            <div class="mb-3">
                                <div class="fw-bold text-dark small mb-2 border-bottom pb-1">Monitor, Evaluate and Assess (MEA)</div>
                                @foreach([
                                    'MEA01' => 'Managed Performance and Conformance Monitoring',
                                    'MEA02' => 'Managed System of Internal Control',
                                    'MEA03' => 'Managed Compliance with External Requirements',
                                    'MEA04' => 'Managed Assurance'
                                ] as $code => $name)
                                    <div class="form-check">
                                        <input class="form-check-input gamo-checkbox" type="checkbox" value="{{ $code }}" id="gamo_{{ $code }}">
                                        <label class="form-check-label small text-secondary" for="gamo_{{ $code }}">
                                            <span class="fw-medium text-dark">{{ $code }}</span> - {{ $name }}
                                        </label>
                                    </div>
                                @endforeach
                            </div>

                        </div>
                        <div id="assessment_scope_help" class="form-text text-muted small mt-2"><i class="fas fa-info-circle me-1"></i> Pakai scope dari assessment sebelumnya, semua GAMO, atau buat scope baru. GAMO tetap bisa diubah sebelum lanjut.</div>
                    </div>
                </form>
            </div>
            <div class="modal-footer border-0 pt-0 pb-4 px-4">
                <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Batal</button>
                <button type="button" class="btn btn-primary rounded-pill px-4" id="btnContinueAssessment">
                    Lanjutkan <i class="fas fa-arrow-right ms-2"></i>
                </button>
            </div>
        </div>
    </div>
</div>

<form id="createAssessmentFormSticky" action="{{ route('assessment.create') }}" method="POST" class="d-none">
    @csrf
</form>
@endcan

<div class="sticky-action-group">
    <a href="{{ url('/') }}" class="sticky-action-btn btn btn-light" title="Beranda">
        <i class="fas fa-home me-2"></i>Home
    </a>
</div>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
let targetUrl = '';
let currentAction = '';
const SCOPE_LIBRARY = @json($scopeLibrary ?? []);

// "Pilih Scope": a scope choice only checks GAMO boxes; the checked boxes stay the submitted source of truth.
const assessmentScopePicker = (() => {
    const select = document.getElementById('assessment_scope_choice');
    if (!select) {
        return null;
    }

    const savedGroup = document.getElementById('assessment_scope_saved_group');
    const preview = document.getElementById('assessment_scope_preview');
    const gamoPanel = document.getElementById('assessment_scope_gamo_panel');
    const nameInput = document.getElementById('nama_scope');
    const orgInput = document.getElementById('assessment_organization_id');
    let autoFilledName = '';

    const checkboxes = () => Array.from(document.querySelectorAll('.gamo-checkbox'));
    const checkedCodes = () => checkboxes().filter(cb => cb.checked).map(cb => cb.value);
    const setChecked = (codes) => {
        const wanted = new Set(codes);
        checkboxes().forEach(cb => { cb.checked = wanted.has(cb.value); });
    };
    const escapeHtml = (value) => {
        const div = document.createElement('div');
        div.textContent = String(value ?? '');
        return div.innerHTML;
    };
    const fillName = (name) => {
        if (!nameInput) return;
        if (nameInput.value.trim() === '' || nameInput.value === autoFilledName) {
            nameInput.value = name;
            autoFilledName = name;
        }
    };
    const showPanel = (visible) => gamoPanel.classList.toggle('d-none', !visible);

    const renderOptions = () => {
        const orgId = orgInput ? String(orgInput.value || '') : '';
        const items = SCOPE_LIBRARY.filter(item => !orgId || String(item.organization_id ?? '') === orgId);
        savedGroup.innerHTML = '';
        if (items.length === 0) {
            const empty = document.createElement('option');
            empty.disabled = true;
            empty.textContent = 'Belum ada scope tersimpan untuk organisasi ini';
            savedGroup.appendChild(empty);
            return;
        }
        items.forEach(item => {
            const option = document.createElement('option');
            option.value = item.key;
            option.textContent = `${item.nama_scope} — ${item.gamos.length} GAMO (${item.source})`;
            savedGroup.appendChild(option);
        });
    };

    const renderPreview = () => {
        const codes = checkedCodes();
        if (!select.value) {
            preview.innerHTML = '';
            return;
        }
        if (codes.length === 0) {
            preview.innerHTML = '<span class="text-muted">Belum ada GAMO dipilih.</span>';
            return;
        }
        const chips = codes.map(code => `<span class="badge bg-primary-subtle text-primary border">${escapeHtml(code)}</span>`).join(' ');
        const editButton = gamoPanel.classList.contains('d-none')
            ? '<button type="button" class="btn btn-link btn-sm p-0 ms-1" data-scope-edit>Ubah GAMO</button>'
            : '';
        preview.innerHTML = `<div class="d-flex flex-wrap gap-1 align-items-center"><span class="text-muted me-1">${codes.length} GAMO:</span>${chips}${editButton}</div>`;
    };

    const applyChoice = () => {
        const value = select.value;
        if (value === '') {
            setChecked([]);
            showPanel(false);
        } else if (value === '__ALL__') {
            setChecked(checkboxes().map(cb => cb.value));
            showPanel(false);
            fillName('Semua GAMO');
        } else if (value === '__CUSTOM__') {
            showPanel(true);
        } else {
            const scope = SCOPE_LIBRARY.find(item => item.key === value);
            setChecked(scope ? scope.gamos : []);
            showPanel(false);
            if (scope) fillName(scope.nama_scope);
        }
        renderPreview();
    };

    select.addEventListener('change', applyChoice);
    preview.addEventListener('click', (event) => {
        if (event.target.closest('[data-scope-edit]')) {
            showPanel(true);
            renderPreview();
        }
    });
    checkboxes().forEach(cb => cb.addEventListener('change', () => {
        // A hand-edited GAMO set is no longer the saved scope, so mark it as a new scope.
        if (select.value !== '__CUSTOM__') {
            select.value = '__CUSTOM__';
            showPanel(true);
        }
        renderPreview();
    }));
    if (orgInput && orgInput.tagName === 'SELECT') {
        orgInput.addEventListener('change', () => {
            const wasSavedScope = select.value !== '' && !select.value.startsWith('__');
            renderOptions();
            if (wasSavedScope) {
                select.value = '';
                applyChoice();
            }
        });
    }

    const reset = () => {
        autoFilledName = '';
        renderOptions();
        select.value = '';
        applyChoice();
    };

    reset();

    return { reset };
})();



document.addEventListener('DOMContentLoaded', function() {
    // Capture click on buttons that open the modal to get the URL and Action
    document.body.addEventListener('click', function(e) {
        const btn = e.target.closest('[data-bs-target="#assessorModal"]');
        if (btn) {
            targetUrl = btn.getAttribute('data-url');
            currentAction = btn.getAttribute('data-action');
            
            // Reset form if creating new
            if (currentAction === 'create') {
                document.getElementById('assessorForm').reset();
                // Uncheck all checkboxes
                document.querySelectorAll('.gamo-checkbox').forEach(cb => cb.checked = false);
                assessmentScopePicker?.reset();
            }
        }
    });

    // Assessor Modal Logic
    const btnContinue = document.getElementById('btnContinueAssessment');
    if(btnContinue) {
        btnContinue.addEventListener('click', function() {
            // Get selected GAMOs
            const selectedGamos = Array.from(document.querySelectorAll('.gamo-checkbox:checked')).map(cb => cb.value);

            if (selectedGamos.length === 0) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Scope Belum Dipilih',
                    text: 'Mohon pilih scope atau minimal satu GAMO untuk melanjutkan.'
                });
                return;
            }

            // Handle action based on type
            if (currentAction === 'create') {
                // Submit the create form
                // We can use either the sticky form or the empty state form, they go to the same route.
                // Or we can create a hidden form submission here.
                // Since we have two forms, let's just pick one or create a dynamic submission.
                
                // For POC, we might want to pass these values to the backend?
                // But the user said "hanya dummy aja ...untuk poc".
                // So we just proceed to create the assessment.
                
                // Let's submit the sticky form as it's always present (or check which one exists)
                const form = document.getElementById('createAssessmentFormSticky') || document.getElementById('createAssessmentForm');
                if (form) {
                    ['selected_gamos', 'tahun', 'nama_scope', 'organization_id'].forEach(function (fieldName) {
                        form.querySelectorAll(`input[name="${fieldName}"]`).forEach(function (input) {
                            input.remove();
                        });
                    });

                    // Add selected GAMOs as a comma-separated hidden input so backend can accept array or CSV
                    const hidden = document.createElement('input');
                    hidden.type = 'hidden';
                    hidden.name = 'selected_gamos';
                    hidden.value = selectedGamos.join(',');
                    form.appendChild(hidden);

                    const yearInput = document.getElementById('assessment_year');
                    if (yearInput) {
                        const hiddenYear = document.createElement('input');
                        hiddenYear.type = 'hidden';
                        hiddenYear.name = 'tahun';
                        hiddenYear.value = yearInput.value;
                        form.appendChild(hiddenYear);
                    }

                    const organizationInput = document.getElementById('assessment_organization_id');
                    if (organizationInput) {
                        const hiddenOrganization = document.createElement('input');
                        hiddenOrganization.type = 'hidden';
                        hiddenOrganization.name = 'organization_id';
                        hiddenOrganization.value = organizationInput.value;
                        form.appendChild(hiddenOrganization);
                    }

                    const scopeInput = document.getElementById('nama_scope');
                    if (scopeInput) {
                        const hiddenScope = document.createElement('input');
                        hiddenScope.type = 'hidden';
                        hiddenScope.name = 'nama_scope';
                        hiddenScope.value = scopeInput.value;
                        form.appendChild(hiddenScope);
                    }

                    form.submit();
                }
            } else if (currentAction === 'view' && targetUrl) {
                // Redirect to show page
                window.location.href = targetUrl;
            } else {
                console.error('Unknown action or missing URL');
            }
        });
    }

    const deleteButtons = document.querySelectorAll('.delete-assessment');
    console.log('Found delete buttons:', deleteButtons.length);

    deleteButtons.forEach(button => {
        button.addEventListener('click', async function(e) {
            e.preventDefault();
            const evalId = this.getAttribute('data-eval-id');
            const dbId = this.getAttribute('data-db-id');
            console.log('Delete button clicked for eval ID:', evalId, 'DB ID:', dbId);

            if (!evalId && !dbId) {
                await Swal.fire({
                    icon: 'error',
                    title: 'ID tidak ditemukan',
                    text: 'Tidak dapat menentukan assessment untuk dihapus.'
                });
                return;
            }

            const idToUse = (dbId && !isNaN(dbId)) ? dbId : evalId;

            const { value: confirmDelete } = await Swal.fire({
                title: `Hapus Assessment ${evalId ?? dbId}?`,
                text: 'Tindakan ini tidak dapat dibatalkan.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Ya, hapus!',
                cancelButtonText: 'Batal',
                confirmButtonColor: '#0f6ad9'
            });

            if (confirmDelete) {
                Swal.fire({
                    title: 'Menghapus...',
                    allowOutsideClick: false,
                    didOpen: () => Swal.showLoading()
                });

                try {
                    const response = await fetch(`/assessment/${encodeURIComponent(idToUse)}`, {
                        method: 'DELETE',
                        headers: {
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                            'Content-Type': 'application/json',
                            'Accept': 'application/json'
                        },
                        body: JSON.stringify({})
                    });

                    let result = {};
                    try { result = await response.json(); } catch(e) { /* ignore parse error */ }

                    Swal.close();

                    if (response.ok && result.success) {
                        await Swal.fire({
                            icon: 'success',
                            title: 'Terhapus',
                            text: result.message || 'Assessment berhasil dihapus.'
                        });
                        setTimeout(() => window.location.reload(), 700);
                    } else {
                        await Swal.fire({
                            icon: 'error',
                            title: 'Gagal',
                            text: result.message || 'Gagal menghapus assessment.'
                        });
                    }
                } catch (error) {
                    console.error('Delete error:', error);
                    Swal.close();
                    await Swal.fire({
                        icon: 'error',
                        title: 'Error',
                        text: 'Terjadi kesalahan saat menghapus assessment.'
                    });
                }
            }
        });
    });

    function showNotification(message, type = 'info') {
        const notification = document.createElement('div');
        notification.className = `alert alert-${type === 'error' ? 'danger' : type === 'success' ? 'success' : 'info'} alert-dismissible fade show position-fixed`;
        notification.style.cssText = 'top: 20px; right: 20px; z-index: 9999; min-width: 300px;';
        notification.innerHTML = `
            ${message}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        `;

        document.body.appendChild(notification);

        setTimeout(() => {
            if (notification.parentNode) {
                notification.remove();
            }
        }, 5000);
    }
});
</script>

<script>
    document.addEventListener('DOMContentLoaded', function() {

        const deleteButtons = document.querySelectorAll('.delete-btn');
        deleteButtons.forEach(button => {
            button.addEventListener('click', function(e) {
                e.preventDefault();
                const form = this.closest('form');
                
                Swal.fire({
                    title: 'Soft Delete Assessment?',
                    html: "Data ini hanya akan diubah statusnya menjadi <b>Soft Delete</b> (arsip).<br>Untuk melanjutkan, ketik <b>Saya Yakin</b> di bawah ini:",
                    input: 'text',
                    inputAttributes: {
                        autocapitalize: 'off',
                        placeholder: 'Saya Yakin'
                    },
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#d33',
                    cancelButtonColor: '#3085d6',
                    confirmButtonText: 'Hapus Assessment',
                    cancelButtonText: 'Batal',
                    preConfirm: (value) => {
                        if (value !== 'Saya Yakin') {
                            Swal.showValidationMessage('Mohon ketik "Saya Yakin" dengan benar (case-sensitive).')
                        }
                    }
                }).then((result) => {
                    if (result.isConfirmed) {
                        form.submit();
                    }
                });
            });
        });
        
        // Success alert for flash message
        @if(session('success'))
            Swal.fire({
                icon: 'success',
                title: 'Berhasil!',
                text: "{{ session('success') }}",
                timer: 3000,
                showConfirmButton: false
            });
        @endif
        
        // Error alert for flash message
        @if($errors->any())
             Swal.fire({
                icon: 'error',
                title: 'Oops...',
                text: "{{ $errors->first() }}",
            });
        @endif
    });
</script>

<script>
document.querySelectorAll('.assessment-table-section').forEach((section) => {
    section.querySelectorAll('[data-column-toggle]').forEach((checkbox) => {
        checkbox.addEventListener('change', () => {
            section.querySelectorAll(`[data-column="${checkbox.value}"]`).forEach((cell) => {
                cell.hidden = !checkbox.checked;
            });
        });
    });
});
</script>
<style>
.hero-card {
    border: none;
    border-radius: 1rem;
    box-shadow: 0 25px 60px rgba(9, 18, 56, 0.18);
    overflow: hidden;
}

.hero-header {
    background: linear-gradient(135deg, #081a3d, #0f2b5c);
    color: #fff;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 1rem;
    border: none;
}

.hero-title {
    font-size: 1.6rem;
    font-weight: 700;
    letter-spacing: 0.03em;
}

.hero-subtitle {
    color: rgba(255,255,255,0.8);
    letter-spacing: 0.02em;
}

.hero-pill {
    border-radius: 999px;
    padding: 0.4rem 1.3rem;
    background: rgba(255,255,255,0.15);
    font-weight: 600;
    letter-spacing: 0.05em;
    text-transform: uppercase;
}

.hero-body {
    padding: 1.75rem;
    background: #fff;
}

.hero-copy {
    font-size: 1rem;
    color: #4b5677;
    margin-bottom: 1.25rem;
}

.hero-stat-card {
    background: #f6f8ff;
    border-radius: 0.9rem;
    padding: 1rem 1.2rem;
    border: 1px solid #e3e8ff;
    height: 100%;
}

.hero-status-summary {
    background: #ffffff;
    border: 1px solid #e3e8ff;
    border-radius: 0.9rem;
    padding: 0.75rem 1rem;
    min-width: 260px;
}

.hero-status-card {
    flex: 1 1 120px;
    background: #f9fbff;
    border-radius: 0.85rem;
    padding: 0.9rem 1rem;
    border: 1px dashed #dbe2ff;
}

.hero-status-card .status-label {
    font-size: 0.78rem;
    text-transform: uppercase;
    letter-spacing: 0.08em;
    color: #6f7491;
}

.hero-status-card .status-value {
    display: block;
    font-size: 1.35rem;
    font-weight: 700;
}

.hero-status-card.status-finished {
    background: rgba(16, 185, 129, 0.08);
    border-color: rgba(16, 185, 129, 0.4);
    color: #0f5132;
}

.hero-status-card.status-draft {
    background: rgba(253, 224, 71, 0.12);
    border-color: rgba(250, 204, 21, 0.45);
    color: #7a5d07;
}

.stat-label {
    font-size: 0.85rem;
    text-transform: uppercase;
    letter-spacing: 0.08em;
    color: #6b7392;
}

.stat-value {
    display: block;
    font-size: 1.6rem;
    font-weight: 700;
    color: #0f2b5c;
    margin: 0.15rem 0;
}

.stat-subtext {
    font-size: 0.9rem;
    color: #7b84a5;
}

.hero-action-btn {
    border-radius: 999px;
    padding: 0.55rem 1.5rem;
    font-weight: 600;
    box-shadow: 0 12px 30px rgba(15,106,217,0.2);
}

.hero-actions-secondary {
    font-size: 0.95rem;
    color: #5c6280;
}

.hero-link {
    font-weight: 600;
    color: #0f6ad9;
    text-decoration: none;
}

.assessment-card {
    border-radius: 0.9rem;
    transition: transform 0.28s cubic-bezier(.2,.9,.2,1), box-shadow 0.28s cubic-bezier(.2,.9,.2,1);
    box-shadow: 0 18px 45px rgba(9,18,56,0.15);
    will-change: transform;
    position: relative;
    overflow: hidden;
}

.assessment-card:hover,
.assessment-card:focus-within {
    transform: translateY(-8px);
    box-shadow: 0 32px 70px rgba(9,18,56,0.25);
}

/* keep generic card grid transition for non-assessment cards but prefer .assessment-card rules */
.assessment-grid .card {
    transition: transform 0.18s ease, box-shadow 0.18s ease;
}

.assessment-grid .card:hover {
    transform: translateY(-3px);
    box-shadow: 0 18px 40px rgba(15,43,92,0.12);
}

.assessment-card-header {
    background: linear-gradient(135deg, rgba(15,43,92,0.12), rgba(15,106,217,0.1));
    border-bottom: 1px solid rgba(15,43,92,0.08);
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 0.75rem;
}

.assessment-code {
    font-weight: 700;
    color: #0f2b5c;
}

.assessment-meta {
    font-size: 0.85rem;
    color: #7a809b;
}

.assessment-meta .divider {
    margin: 0 0.35rem;
}

.status-chip {
    border-radius: 999px;
    padding: 0.35rem 1rem;
    font-weight: 600;
    font-size: 0.85rem;
    letter-spacing: 0.03em;
}

.chip-success { background: #d1f2e2; color: #0f5132; }
.chip-info { background: #cff4fc; color: #055160; }
.chip-warning { background: #fff3cd; color: #7a5d07; }
.chip-muted { background: #f1f3f9; color: #5f6783; }

.assessment-progress-block {
    border: 1px solid #e4e8fb;
    border-radius: 0.9rem;
    padding: 1rem 1.25rem;
    background: #fff;
}

.assessment-progress {
    height: 8px;
    border-radius: 6px;
    overflow: hidden;
}

.progress-label {
    font-weight: 600;
    color: #4a5070;
}

.progress-value {
    font-weight: 700;
    color: #0f2b5c;
}

.rating-breakdown {
    display: flex;
    flex-wrap: wrap;
    gap: 0.45rem;
    margin-top: 0.85rem;
    font-size: 0.85rem;
}

.rating-pill {
    border-radius: 999px;
    padding: 0.25rem 0.85rem;
    font-weight: 600;
    border: 1px solid transparent;
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
}

.rating-pill strong {
    font-size: 0.9rem;
}

.selected-gamo-count {
    letter-spacing: 0.03em;
}

.pill-success { background: #d1f2e2; color: #0f5132; }
.pill-info { background: #cff4fc; color: #055160; }
.pill-warning { background: #fff3cd; color: #7a5d07; }
.pill-danger { background: #fee2e2; color: #7a1a1a; }

.assessment-timestamps li {
    margin-bottom: 0.4rem;
    color: #5c6280;
}

.assessment-card-footer {
    background: #f8f9ff;
    border-top: 1px solid rgba(15,43,92,0.08);
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 0.75rem;
}

.assessment-card::after {
    content: '';
    position: absolute;
    inset: 0;
    background: radial-gradient(circle at top right, rgba(15,106,217,0.18), transparent 40%);
    pointer-events: none;
    opacity: 0.55;
}

.assessment-card-header,
.assessment-card-footer {
    position: relative;
    z-index: 2;
}

.assessment-card-body,
.assessment-progress-block {
    position: relative;
    z-index: 2;
}

.assessment-view-btn {
    border-radius: 999px;
    padding: 0.45rem 1.25rem;
    font-weight: 600;
}

.delete-assessment {
    border-radius: 999px;
    font-weight: 600;
}

.sticky-action-group {
    position: fixed;
    right: 25px;
    bottom: 25px;
    display: flex;
    flex-direction: column;
    gap: 0.6rem;
    z-index: 1050;
}

.sticky-action-btn {
    border-radius: 999px;
    padding: 0.65rem 1.4rem;
    font-weight: 600;
    box-shadow: 0 12px 32px rgba(15,106,217,0.2);
}

.sticky-action-btn.btn-light {
    background: #fff;
    color: #0f2b5c;
    border: 1px solid rgba(15,43,92,0.15);
}

.sticky-action-btn.btn-primary {
    background: linear-gradient(120deg, #0f6ad9, #0c4fb5);
    border: none;
}

.empty-state-card {
    border-radius: 1rem;
    border: none;
    box-shadow: 0 24px 55px rgba(15,43,92,0.12);
}

.empty-state-card .card-body {
    padding: 3rem 2.5rem;
}

.section-header {
    border-bottom: 2px solid #e9ecef;
    padding-bottom: 1rem;
}

.section-title {
    font-size: 1.25rem;
    font-weight: 600;
    color: #0f2b5c;
    margin-bottom: 0.25rem;
}

.section-subtitle {
    font-size: 0.875rem;
    color: #6c757d;
}

/* Section Headers */
.section-header {
    border-bottom: 2px solid #e3e8ff;
    padding-bottom: 0.75rem;
}

.section-title {
    font-size: 1.25rem;
    font-weight: 600;
    color: #0f2b5c;
    margin-bottom: 0.5rem;
    display: flex;
    align-items: center;
}

.section-divider {
    height: 3px;
    background: linear-gradient(90deg, #0f6ad9, #0c4fb5);
    border-radius: 2px;
}

.assessment-list-table {
    width: 100%;
    table-layout: fixed;
    font-size: 0.82rem;
}

.assessment-list-table th,
.assessment-list-table td {
    padding: 0.4rem 0.35rem;
    white-space: normal;
    word-break: break-word;
    line-height: 1.25;
}

.assessment-list-table .btn {
    font-size: 0.72rem;
    padding: 0.3rem 0.5rem;
    white-space: nowrap;
}

.assessment-list-table [hidden] { display: none !important; }
.assessment-actions-column { width: 205px; }
.assessment-row-actions {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.35rem;
    max-width: 195px;
    margin: 0 auto;
}
.assessment-row-actions .btn, .assessment-row-actions form { width: 100%; }
.self-task {
    max-width: 195px;
    margin: 0 auto 0.4rem;
    padding: 0.45rem 0.5rem;
    text-align: left;
    border: 1px solid rgba(13, 110, 253, 0.2);
    background: rgba(13, 110, 253, 0.04);
    border-radius: 0.5rem;
    display: flex;
    flex-direction: column;
    gap: 0.35rem;
}
.self-task__head {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.25rem;
}
.self-task__label { font-size: 0.72rem; font-weight: 600; color: #0d6efd; white-space: nowrap; }
.self-task .badge { font-size: 0.66rem; }
.self-task__gamos { display: flex; flex-wrap: wrap; gap: 0.25rem; }
.self-task__progress-text {
    display: flex;
    justify-content: space-between;
    gap: 0.25rem;
    font-size: 0.68rem;
    color: #6c757d;
    margin-bottom: 0.15rem;
}
.self-task__progress .progress { height: 5px; }
.self-task__note { font-size: 0.68rem; color: #6c757d; overflow-wrap: anywhere; }
.table-filter-btn {
    font-size: 0.8125rem;
    font-weight: 500;
    padding: 0.35rem 0.75rem;
    border-radius: 0.45rem;
    border: 1px solid #0f6ad9;
    color: #0f6ad9;
    background-color: #ffffff;
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    line-height: 1.4;
    transition: all 0.18s ease-in-out;
}

.table-filter-btn:hover,
.table-filter-btn:focus,
.table-filter-btn[aria-expanded="true"] {
    background-color: #0f6ad9;
    color: #ffffff;
    border-color: #0f6ad9;
}

.table-filter-btn:hover i,
.table-filter-btn:focus i,
.table-filter-btn[aria-expanded="true"] i {
    color: #ffffff !important;
}

.table-filter-dropdown {
    border: 1px solid #dbe3f2 !important;
    border-radius: 0.65rem !important;
    box-shadow: 0 12px 30px rgba(15, 43, 92, 0.14) !important;
    padding: 0.5rem 0.35rem !important;
    font-size: 0.82rem !important;
}

.table-filter-dropdown .dropdown-item {
    border-radius: 0.4rem;
    padding: 0.35rem 0.75rem;
    font-size: 0.82rem;
    color: #334155;
    transition: all 0.15s ease-in-out;
}

.table-filter-dropdown .dropdown-item:hover {
    background-color: #f1f5f9;
    color: #0f6ad9;
}

.table-filter-dropdown .dropdown-item.active {
    background-color: #0f6ad9;
    color: #ffffff;
}

.table-filter-dropdown .dropdown-header {
    font-size: 0.68rem;
    font-weight: 700;
    letter-spacing: 0.05em;
    text-transform: uppercase;
    color: #94a3b8;
    padding: 0.25rem 0.75rem 0.4rem;
}

.sortable-column-header {
    cursor: pointer;
    user-select: none;
    transition: background-color 0.15s ease-in-out;
}
.sortable-column-header:hover {
    background-color: #dce4ee !important;
}
.sortable-header-link {
    color: inherit !important;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 100%;
}
.sortable-header-link:hover {
    color: #0f6ad9 !important;
}
.sort-icon-wrapper {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 14px;
    font-size: 0.82rem;
}

</style>
@endsection
