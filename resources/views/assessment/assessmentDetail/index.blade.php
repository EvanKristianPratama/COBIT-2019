
@extends('layouts.app')

{{-- 
    PERFORMANCE OPTIMIZATION NOTE:
    Calculations related to grouping activities by capability level have been 
    moved to PHP blocks outside loops to reduce rendering time (complexity reduction).
    CSS property 'content-visibility: auto' is used on cards to improve scrolling performance.
--}}

@section('content')
    @php
        $canManageAssessment = (bool) ($canManageAssessment ?? false);
        $isSelfAssessmentMode = (bool) ($isSelfAssessmentMode ?? false);
        $isConfirmationMode = (bool) ($isConfirmationMode ?? false);
        $isRestrictedAuditeeMode = $isSelfAssessmentMode || $isConfirmationMode;
        $selfAssignment = $selfAssessmentAssignment ?? null;
        $auditeeBoard = $auditeeBoard ?? null;
        $confirmationBoard = $confirmationBoard ?? null;
        $confirmationRows = $isConfirmationMode ? ($confirmationRows ?? []) : [];
        $confirmationSummary = $isConfirmationMode ? ($confirmationSummary ?? []) : [];
        $confirmationByActivity = $confirmationBoard['by_activity'] ?? [];
        $showAuditeeAnswers = ! $isRestrictedAuditeeMode && $canManageAssessment && (! empty($auditeeBoard['auditees']) || ! empty($confirmationBoard['is_active']));
        $peerProgressBoard = $isSelfAssessmentMode ? ($peerProgressBoard ?? null) : null;
        $showPeerProgressBoard = $isSelfAssessmentMode && ! empty($peerProgressBoard['auditees']);
        $activeBoard = $showAuditeeAnswers ? $auditeeBoard : ($showPeerProgressBoard ? $peerProgressBoard : null);
        $showBoardSection = $showAuditeeAnswers || $showPeerProgressBoard;
        $assignedGamoSet = array_flip($assignedGamoIds ?? []);
        $auditeeAnswers = $showAuditeeAnswers ? ($auditeeBoard['answers'] ?? []) : [];
        $auditeeGamoSet = $showAuditeeAnswers ? array_flip($auditeeBoard['assigned_gamos'] ?? []) : [];
        $auditeeRatingLabels = ['F' => 'Fully', 'L' => 'Largely', 'P' => 'Partially', 'N' => 'None'];
        $assessorActivityNotes = $isSelfAssessmentMode ? ($assessorActivityNotes ?? []) : [];
        $assessorActivityRatings = $isSelfAssessmentMode ? ($assessorActivityRatings ?? []) : [];
        $otherAuditeeSummaryRows = $isSelfAssessmentMode ? ($otherAuditeeSummaryRows ?? []) : [];
    @endphp
    <meta name="csrf-token" content="{{ csrf_token() }}">

    {{-- Loading Overlay with Progress --}}
    <style>
        .objective-card {
            content-visibility: auto;
            contain-intrinsic-size: 1px 600px;
            /* Estimate height to prevent scrollbar jumping */
        }
    </style>
    <div id="loading-overlay" class="loading-overlay">
        <div class="loading-content">
            <div class="loading-spinner"></div>
            <div class="loading-text" id="loading-text">Loading...</div>
            <div class="loading-progress-container">
                <div class="loading-progress-bar" id="loading-progress-bar"></div>
            </div>
            <div class="loading-percentage" id="loading-percentage">0%</div>
        </div>
    </div>

    {{-- Non-blocking Corner Loading Indicator --}}
    <div id="corner-loading" class="corner-loading" style="display: none;">
        <div class="corner-loading-content">
            <div class="corner-spinner"></div>
            <div class="corner-loading-info">
                <div class="corner-loading-text" id="corner-loading-text">Loading data...</div>
                <div class="corner-loading-progress">
                    <div class="corner-progress-bar" id="corner-progress-bar"></div>
                </div>
                <div class="corner-loading-percentage" id="corner-loading-percentage">0%</div>
            </div>
        </div>
    </div>

    <div class="container mx-auto p-6" id="page-top">
        @if(session('success'))
            <div class="alert alert-success" role="status">{{ session('success') }}</div>
        @endif
        @if(session('export_error'))
            <div class="alert alert-warning" role="alert">{{ session('export_error') }}</div>
        @endif
        {{-- Main Card --}}
        <div class="card shadow-sm mb-4 hero-card" style="border:none;box-shadow:0 22px 45px rgba(14,33,70,0.15);">
            <div class="card-header hero-header py-4"
                style="background:linear-gradient(135deg,#081a3d,#0f2b5c);color:#fff;border:none;">
                <div class="d-flex justify-content-between align-items-start">
                    {{-- Left Side: Title and Info --}}
                    <div>
                        <div class="hero-title" style="font-size:1.5rem;font-weight:700;letter-spacing:0.04em;">COBIT 2019 :
                            I&T Assessment Capability and Maturity</div>
                        <div class="d-flex flex-wrap gap-4 mt-3" style="font-size:0.95rem;">
                            <div>
                                <span style="color:rgba(255,255,255,0.6);">Assessment Id:</span>
                                <span class="fw-bold ms-1">{{ $evalId }}</span>
                            </div>
                            <div>
                                <span style="color:rgba(255,255,255,0.6);">Assessment Year:</span>
                                <span
                                    class="fw-bold ms-1">{{ $evaluation->year ?? ($evaluation->assessment_year ?? ($evaluation->tahun ?? 'N/A')) }}</span>
                            </div>
                            <div>
                                <span style="color:rgba(255,255,255,0.6);">Assessment Scope:</span>
                                <span class="fw-bold ms-1">{{ $activeScope->nama_scope ?? 'No Scope Selected' }}</span>
                            </div>
                        </div>
                    </div>
                    {{-- Right Side: Status Badge --}}
                    <div class="d-flex align-items-center gap-2 flex-wrap justify-content-end">
                        @include('assessment.partials.translate-toggle', ['buttonClass' => 'btn btn-light btn-sm fw-semibold'])
                        @if ($isConfirmationMode)
                            <span class="badge bg-warning text-dark px-3 py-2 rounded-pill fw-bold">
                                <i class="fas fa-handshake me-1"></i>MODE KONFIRMASI PENILAIAN
                            </span>
                            <span id="confirmation-status-pill" class="badge {{ $confirmationSummary['confirmation_status_badge_class'] ?? 'bg-secondary' }} px-3 py-2 rounded-pill">
                                {{ $confirmationSummary['confirmation_status_label'] ?? 'Menunggu Konfirmasi' }}
                            </span>
                        @elseif ($isSelfAssessmentMode)
                            <span class="badge bg-info text-dark px-3 py-2 rounded-pill fw-bold">
                                <i class="fas fa-user-edit me-1"></i>MODE SELF-ASSESSMENT
                            </span>
                            @if ($selfAssignment)
                                <span id="self-assessment-status-pill" class="badge {{ $selfAssignment->statusBadgeClass() }} px-3 py-2 rounded-pill">
                                    {{ $selfAssignment->statusLabel() }}
                                </span>
                            @endif
                        @else
                            @if ($canManageAssessment)
                                <a href="{{ route('assessment.self-assessment.review', $evaluation->encrypted_id) }}"
                                    class="btn btn-outline-light btn-sm fw-semibold"
                                    title="Review Self-Assessment Auditee">
                                    <i class="fas fa-user-check me-1"></i> Review Self-Assessment
                                </a>
                            @endif
                            @if (method_exists($evaluation, 'isConfirmationOpen') && $evaluation->isConfirmationOpen())
                                <span id="assessor-confirmation-pill" class="badge {{ $evaluation->confirmationStatusBadgeClass() }} px-3 py-2 rounded-pill">
                                    {{ $evaluation->confirmationStatusLabel() }}
                                </span>
                            @endif
                            <a href="{{ route('assessment.gamo.excel', ['evalId' => $evalId, 'scope_id' => $activeScope?->id]) }}"
                                class="btn btn-light btn-sm fw-semibold" id="export-assessment-excel"
                                title="Export saved assessment for this scope to Excel">
                                <i class="fas fa-file-excel me-1"></i> Export Excel
                            </a>
                        @endif
                        <span id="status-badge" class="assessment-status-chip status-draft">
                            <span class="status-dot"></span>
                            <span class="status-text">Draft</span>
                        </span>

                        {{-- JSON Data for Scope --}}
                        <script>
                            window.ALL_OBJECTIVES_GROUPED = @json(
                                $allObjectives->groupBy(function ($item) {
                                    return preg_replace('/\d+/', '', $item->objective_id);
                                }));
                            window.CURRENT_SCOPE = @json($objectives->pluck('objective_id'));
                            window.UPDATE_SCOPE_URL = "{{ route('assessment.update-scope', $evalId) }}";
                            window.DELETE_SCOPE_URL = "{{ route('assessment.delete-scope') }}";
                            window.SCOPE_DETAILS = @json($scopeDetails ?? []);
                            window.ALL_SCOPES = @json($allScopes ?? []);
                        </script>
                    </div>
                </div>
            </div>
            <div class="card-body">

                <div class="assessment-toolbar-anchor" id="assessment-toolbar-anchor">
                    <div class="domain-tabs-wrapper" id="assessment-toolbar">
                        <div class="domain-tabs" role="tablist">
                            @unless ($isRestrictedAuditeeMode)
                                <a href="{{ route('assessment.evidence.index', $evalId) }}"
                                    class="domain-tab text-decoration-none d-flex align-items-center"
                                    style="background-color: #0f2b5c; color: #fff;">
                                    <i class="fas {{ $canManageAssessment ? 'fa-plus' : 'fa-folder-open' }} me-2"></i>Evidence
                                </a>
                            @endunless
                            @if (! $isRestrictedAuditeeMode && ($canManageAssessment ?? false) && $evaluation->status !== 'finished')
                                <button type="button" class="d-flex align-items-center px-3 py-2 me-1 border-0 fw-bold"
                                    data-bs-toggle="modal" data-bs-target="#editScopeModal"
                                    style="background-color: #0f2b5c; color: #fff; border-radius: 10px; font-size: 0.9rem;">
                                    <i class="fas fa-layer-group me-2"></i>SCOPE
                                </button>
                            @endif
                            @if ($canManageAssessment)
                                <button type="button" class="d-flex align-items-center px-3 py-2 me-1 border-0 fw-semibold text-white"
                                    id="openSuggestEvidenceModalBtn"
                                    data-bs-toggle="modal" data-bs-target="#suggestEvidenceModal"
                                    style="background-color: #0f2b5c; border-radius: 10px; font-size: 0.9rem;">
                                    Tambah &amp; Saran GAMO
                                </button>
                            @endif
                            <button type="button" class="domain-tab active " data-domain="all">All</button>
                            <button type="button" class="domain-tab" data-domain="EDM">EDM</button>
                            <button type="button" class="domain-tab" data-domain="APO">APO</button>
                            <button type="button" class="domain-tab" data-domain="BAI">BAI</button>
                            <button type="button" class="domain-tab" data-domain="DSS">DSS</button>
                            <button type="button" class="domain-tab" data-domain="MEA">MEA</button>
                            <button type="button" class="domain-tab" data-domain="recap">Summary Result</button>
                            <button type="button" class="domain-tab" data-domain="diagram">Spider Web Diagram</button>
                            @unless ($isRestrictedAuditeeMode)
                                <a href="{{ route('assessment.report', $evalId) }}"
                                    class="domain-tab text-decoration-none d-flex align-items-center"
                                    style="background-color: #0f2b5c; color: #fff;">
                                    <i class="fas fa-file-alt me-2"></i>Report
                                </a>
                            @endunless
                        </div>
                        <div id="objective-filter-wrapper" class="objective-filter-wrapper" style="display: none;">
                            <div class="gamo-tracker-header">
                                <div class="gamo-tracker-summary" id="gamo-tracker-summary" aria-live="polite">
                                    Progres GAMO: 0/0 selesai
                                </div>
                                <div class="gamo-progress-legend" aria-label="Keterangan warna progres GAMO">
                                    <span class="gamo-legend-item">
                                        <span class="gamo-progress-dot gamo-dot-not-started" aria-hidden="true"></span>Belum
                                    </span>
                                    <span class="gamo-legend-item">
                                        <span class="gamo-progress-dot gamo-dot-in-progress" aria-hidden="true"></span>Sebagian
                                    </span>
                                    <span class="gamo-legend-item">
                                        <span class="gamo-progress-dot gamo-dot-complete" aria-hidden="true"></span>Selesai
                                    </span>
                                </div>
                            </div>
                            <div class="objective-filter-tabs" id="objective-filter-tabs" role="tablist" aria-label="Filter dan progres per GAMO"></div>
                        </div>
                    </div>
                </div>

                @if ($isSelfAssessmentMode)
                    <div class="alert alert-primary mt-3 mb-0" role="status">
                        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                            <div>
                                <div class="fw-semibold mb-1">
                                    <i class="fas fa-user-check me-2"></i>Mode Self-Assessment Auditee
                                </div>
                                <div class="small">
                                    Anda mengisi Rating (N/P/L/F), Evidence, dan Notes hanya untuk GAMO yang ditugaskan oleh Assessor. Jawaban Anda menjadi masukan bagi Assessor dan tidak langsung mengubah nilai resmi:
                                    <div class="d-inline-flex flex-wrap gap-1 align-items-center mt-1">
                                        @foreach(($assignedGamoIds ?? []) as $assignedGamoId)
                                            <button type="button"
                                                class="gamo-progress-pill gamo-status-not-started js-jump-gamo-btn"
                                                data-gamo-badge="{{ $assignedGamoId }}"
                                                data-jump-gamo="{{ $assignedGamoId }}"
                                                title="{{ $assignedGamoId }}: 0/0 activity pada level terbuka — Belum Dinilai">
                                                <span class="gamo-progress-dot" aria-hidden="true"></span>
                                                <span class="gamo-progress-code">{{ $assignedGamoId }}</span>
                                                <span class="gamo-progress-count">0/0</span>
                                            </button>
                                        @endforeach
                                    </div>
                                    @if($selfAssignment?->assessor_note)
                                        <div class="mt-2"><strong>Catatan Assessor:</strong> {{ $selfAssignment->assessor_note }}</div>
                                    @endif
                                </div>
                            </div>
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <div class="bg-white px-3 py-1 rounded border d-inline-flex align-items-center">
                                    <div class="form-check form-switch m-0 d-flex align-items-center">
                                        <input class="form-check-input mt-0" type="checkbox" role="switch" id="toggle-auditor-column" checked>
                                        <label class="form-check-label small fw-semibold text-dark ms-2" for="toggle-auditor-column">Tampilkan kolom auditor</label>
                                    </div>
                                </div>
                                @if (method_exists($evaluation, 'isConfirmationOpen') && $evaluation->isConfirmationOpen())
                                    <a href="{{ route('assessment.confirmation.show', $evaluation->encrypted_id) }}" class="btn btn-sm btn-success fw-semibold">
                                        <i class="fas fa-handshake me-1"></i>Buka Sesi Konfirmasi Penilaian
                                    </a>
                                @endif
                            </div>
                        </div>
                    </div>
                @endif

                @if ($isConfirmationMode)
                    @php
                        $confirmOpen = (bool) ($confirmationSummary['is_session_open'] ?? false);
                        $confirmFinal = (bool) ($confirmationSummary['is_final_confirmed'] ?? false);
                        $confirmRatedTotal = (int) ($confirmationSummary['rated_count'] ?? 0);
                        $confirmDoneTotal = (int) ($confirmationSummary['confirmed_count'] ?? 0);
                        $confirmObjectedTotal = (int) ($confirmationSummary['objected_count'] ?? 0);
                    @endphp
                    <div class="alert {{ $confirmFinal ? 'alert-success' : 'alert-primary' }} mt-3 mb-0" id="confirmation-banner" role="status">
                        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
                            <div>
                                <div class="fw-semibold mb-1">
                                    <i class="fas fa-handshake me-2"></i>Sesi Konfirmasi Penilaian Assessor (Handshake)
                                </div>
                                <div class="small">
                                    Anda meninjau nilai resmi Assessor pada GAMO yang ditugaskan tanpa perlu mengisi rating ulang:
                                    @foreach(($assignedGamoIds ?? []) as $assignedGamoId)
                                        <span class="badge bg-primary me-1">{{ $assignedGamoId }}</span>
                                    @endforeach
                                    <div class="mt-2 d-flex flex-wrap align-items-center gap-2">
                                        <span id="confirmation-progress-text">
                                            Progres konfirmasi: <strong>{{ $confirmDoneTotal }} / {{ $confirmRatedTotal }}</strong> activity ternilai
                                        </span>
                                        <span class="badge bg-danger {{ $confirmObjectedTotal > 0 ? '' : 'd-none' }}" id="confirmation-objected-pill">
                                            {{ $confirmObjectedTotal }} keberatan
                                        </span>
                                    </div>
                                    @if ($confirmFinal)
                                        <div class="mt-1 fw-semibold text-success">
                                            Status sudah Final - Confirmed{{ !empty($confirmationSummary['final_confirmed_at']) ? ' pada '.$confirmationSummary['final_confirmed_at'] : '' }}.
                                        </div>
                                    @elseif (! $confirmOpen)
                                        <div class="mt-1 text-danger fw-semibold">
                                            Sesi konfirmasi belum dibuka. Tunggu Assessor menyelesaikan (Finish) penilaian terlebih dahulu.
                                        </div>
                                    @else
                                        <div class="mt-1 text-muted">
                                            Klik <strong>Confirm</strong> per activity atau <strong>Confirm All</strong> untuk menyetujui seluruh isian yang sudah dinilai Assessor, atau klik <strong>Keberatan</strong> untuk memberi catatan revisi.
                                        </div>
                                    @endif
                                </div>
                            </div>
                            <div class="d-flex flex-wrap gap-2 align-items-center">
                                <a href="{{ $selfAssessmentWorkspaceUrl ?? route('assessment.self-assessment.show', $evaluation->encrypted_id) }}"
                                    class="btn btn-sm btn-outline-secondary bg-white">
                                    <i class="fas fa-user-edit me-1"></i>Lihat Self-Assessment
                                </a>
                                <button type="button" class="btn btn-sm btn-success fw-semibold"
                                    id="btn-confirm-all-activities"
                                    @disabled(! $confirmOpen || $confirmFinal || $confirmRatedTotal === 0)>
                                    <i class="fas fa-check-double me-1"></i>Confirm All
                                </button>
                            </div>
                        </div>
                    </div>
                @endif

                @if (! $canManageAssessment && ! $isConfirmationMode)
                    <div class="alert alert-info mt-3 mb-0" role="status">
                        <i class="fas fa-eye me-2"></i>{{ $isSelfAssessmentMode ? 'Assessment sudah berstatus Finish. Isian Self-Assessment terkunci.' : 'Mode baca saja. Rating, evidence, dan catatan tidak dapat diubah.' }}
                    </div>
                @endif

                @if ($showBoardSection)
                    <section class="auditee-board card mt-3" id="auditee-board" aria-labelledby="auditee-board-title">
                        <div class="card-body py-3">
                            <div class="auditee-board-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                                <h2 class="h6 fw-bold text-primary mb-0 d-flex align-items-center flex-wrap gap-2" id="auditee-board-title">
                                    <span class="auditee-board-title-text">
                                        <i class="fas fa-users me-2" aria-hidden="true"></i>
                                        @if ($showAuditeeAnswers)
                                            Jawaban Self-Assessment Auditee
                                        @else
                                            Progres Pengisian Auditee
                                        @endif
                                    </span>
                                    @if ($showPeerProgressBoard)
                                        <span class="badge rounded-pill bg-secondary-subtle text-secondary border fw-medium">Read-Only</span>
                                    @endif
                                    <span class="badge rounded-pill bg-primary-subtle text-primary border fw-medium">{{ count($activeBoard['auditees'] ?? []) }} auditee</span>
                                    @if ($showAuditeeAnswers && ! empty($confirmationBoard['is_active']))
                                        <span class="badge rounded-pill {{ $confirmationBoard['status_badge_class'] }}">{{ $confirmationBoard['status_label'] }}</span>
                                    @endif
                                </h2>
                                <div class="d-flex gap-2 flex-wrap align-items-center">
                                    @if ($showAuditeeAnswers)
                                        <div class="form-check form-switch m-0 me-1">
                                            <input class="form-check-input" type="checkbox" role="switch" id="toggle-auditee-column">
                                            <label class="form-check-label small text-secondary" for="toggle-auditee-column">Tampilkan kolom auditee</label>
                                        </div>
                                        <a href="{{ route('assessment.self-assessment.review', $evaluation->encrypted_id) }}" class="btn btn-sm btn-outline-primary">
                                            <i class="fas fa-user-check me-1"></i>Review per Auditee
                                        </a>
                                        <a href="{{ route('assessment.assignments.index') }}" class="btn btn-sm btn-outline-secondary">
                                            <i class="fas fa-user-plus me-1"></i>Kelola Penugasan
                                        </a>
                                    @endif
                                    <button type="button" class="btn btn-sm auditee-board-collapse-btn" id="auditee-board-toggle"
                                        aria-expanded="true" aria-controls="auditee-board-body">
                                        <i class="fas fa-chevron-up me-1" aria-hidden="true"></i><span>Sembunyikan</span>
                                    </button>
                                </div>
                            </div>
                            <div class="collapse show" id="auditee-board-body">
                            @php
                                $gamoMatrix = $activeBoard['gamo_matrix'] ?? [
                                    'users' => [],
                                    'rows' => [],
                                    'total_gamos' => 0,
                                    'covered_gamos' => 0,
                                    'completed_gamos' => 0,
                                    'uncovered_gamos' => 0,
                                ];
                                $matrixUsers = $gamoMatrix['users'] ?? [];
                                $matrixRows = $gamoMatrix['rows'] ?? [];
                                $selfMatrixUser = $showPeerProgressBoard
                                    ? collect($matrixUsers)->first(fn ($mu) => ! empty($mu['is_current_user']))
                                    : null;
                                $selfMatrixUserAssignmentId = $selfMatrixUser['assignment_id'] ?? null;
                                $selfMatrixUserCompleted = (int) ($selfMatrixUser['completed_gamos_count'] ?? 0);
                                $otherUsersTotalCompleted = max(0, collect($matrixRows)->sum('completed_count') - ($showPeerProgressBoard ? $selfMatrixUserCompleted : 0));
                            @endphp
                            <div class="auditee-board-subbar d-flex flex-wrap align-items-center justify-content-between gap-2 my-3">
                                <div class="auditee-view-tabs" role="tablist" aria-label="Mode tampilan pelacakan auditee">
                                    <button type="button"
                                        class="auditee-view-tab active"
                                        id="auditee-tab-per-user"
                                        role="tab"
                                        aria-selected="true"
                                        tabindex="0"
                                        data-auditee-view="per-auditee">
                                        <i class="fas fa-user-friends me-1" aria-hidden="true"></i>Per Auditee
                                    </button>
                                    <button type="button"
                                        class="auditee-view-tab"
                                        id="auditee-tab-gamo-matrix"
                                        role="tab"
                                        aria-selected="false"
                                        tabindex="-1"
                                        data-auditee-view="gamo-matrix">
                                        <i class="fas fa-table-cells me-1" aria-hidden="true"></i>Matriks GAMO × User
                                        <span class="auditee-tab-count">{{ (int) ($gamoMatrix['total_gamos'] ?? 0) }}</span>
                                    </button>
                                </div>
                                <div class="auditee-board-metrics d-flex flex-wrap align-items-center gap-2">
                                    <span class="auditee-summary-chip" title="Jumlah GAMO pada scope yang sudah ditugaskan ke minimal 1 auditee">
                                        Ditugaskan <strong>{{ (int) ($gamoMatrix['covered_gamos'] ?? 0) }}/{{ (int) ($gamoMatrix['total_gamos'] ?? 0) }}</strong>
                                    </span>
                                    <span class="auditee-summary-chip is-success" title="Jumlah GAMO yang sudah di-submit (✓) oleh minimal 1 auditee">
                                        ✓ Submitted <strong @if ($showPeerProgressBoard) data-peer-self-matrix-completed-gamos @endif>{{ (int) ($gamoMatrix['completed_gamos'] ?? 0) }}</strong>
                                    </span>
                                </div>
                            </div>

                            <div id="auditee-panel-per-user" role="tabpanel" aria-labelledby="auditee-tab-per-user">
                            <p class="auditee-board-hint mb-2">
                                @if ($showAuditeeAnswers)
                                    <i class="fas fa-circle-info me-1 text-primary" aria-hidden="true"></i>Klik nama evidence atau <strong>Lihat</strong> untuk pratinjau, lalu klik <strong>Pakai</strong> di kolom <strong>Jawaban Auditee</strong> sebelum klik <strong>Save</strong>.
                                @else
                                    <i class="fas fa-lock me-1 text-secondary" aria-hidden="true"></i>Mode read-only — hanya menampilkan progres per GAMO &amp; status; jawaban, catatan, evidence, skor, dan email akun lain tidak ditampilkan.
                                @endif
                            </p>
                            <div class="table-responsive" tabindex="0" role="region" aria-labelledby="auditee-board-title">
                                <table class="table table-sm table-hover align-middle mb-0 auditee-board-table">
                                    <thead>
                                        <tr>
                                            <th scope="col">Auditee</th>
                                            <th scope="col">GAMO Ditugaskan</th>
                                            <th scope="col" style="width: 210px;">Progres Rating</th>
                                            <th scope="col" style="width: 155px;">Status</th>
                                            @if ($showAuditeeAnswers && ! empty($confirmationBoard['is_active']))
                                                <th scope="col" style="width: 210px;">Konfirmasi Penilaian</th>
                                            @endif
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @php
                                            $confirmByAssignment = $showAuditeeAnswers
                                                ? collect($confirmationBoard['auditees'] ?? [])->keyBy('assignment_id')
                                                : collect();
                                        @endphp
                                        @foreach (($activeBoard['auditees'] ?? []) as $auditee)
                                            @php
                                                $isSelfUser = $showPeerProgressBoard && ! empty($auditee['is_current_user']);
                                                $auditeeTotal = max(0, (int) ($auditee['unlocked_total_activities'] ?? $auditee['total_activities']));
                                                $auditeeRated = max(0, (int) ($auditee['unlocked_rated_count'] ?? $auditee['rated_count']));
                                                $auditeePercent = $auditeeTotal > 0 ? (int) round(min(100, ($auditeeRated / $auditeeTotal) * 100)) : 0;
                                                $auditeeBarClass = $auditeeTotal > 0 && $auditeeRated >= $auditeeTotal
                                                    ? 'bg-success'
                                                    : ($auditeeRated > 0 ? 'bg-warning' : 'bg-secondary');
                                                $auditeeConfirm = $showAuditeeAnswers ? $confirmByAssignment->get($auditee['assignment_id']) : null;
                                            @endphp
                                            <tr @if ($isSelfUser) class="auditee-self-row" data-peer-self-row="1" @endif>
                                                <td>
                                                    <div class="d-flex align-items-center gap-2">
                                                        <span class="auditee-avatar auditee-color-{{ $auditee['auditee_index'] % 6 }}" aria-hidden="true">{{ $auditee['initials'] }}</span>
                                                        <div>
                                                            <div class="fw-semibold d-flex align-items-center flex-wrap gap-1">
                                                                <span>{{ $auditee['name'] }}</span>
                                                                @if ($isSelfUser)
                                                                    <span class="badge rounded-pill bg-primary-subtle text-primary border" style="font-size: 0.66rem;">Anda</span>
                                                                @endif
                                                            </div>
                                                            @if ($showAuditeeAnswers && ! empty($auditee['email']))
                                                                <div class="small text-muted">{{ $auditee['email'] }}</div>
                                                            @endif
                                                        </div>
                                                    </div>
                                                </td>
                                                <td>
                                                    <div class="d-flex flex-wrap gap-1 align-items-center">
                                                        @foreach ($auditee['objective_ids'] as $auditeeGamo)
                                                            @php
                                                                $gamoStat = $auditee['gamo_progress'][$auditeeGamo] ?? [
                                                                    'unlocked_rated_count' => 0,
                                                                    'unlocked_total_activities' => 0,
                                                                    'percent' => 0,
                                                                    'status' => 'not_started',
                                                                    'status_label' => 'Belum Dinilai',
                                                                    'unlocked_levels' => [],
                                                                ];
                                                                $gamoStatus = $gamoStat['status'] ?? 'not_started';
                                                                $gamoClass = match ($gamoStatus) {
                                                                    'complete' => 'gamo-status-complete',
                                                                    'in_progress' => 'gamo-status-in-progress',
                                                                    default => 'gamo-status-not-started',
                                                                };
                                                                $gamoRated = (int) ($gamoStat['unlocked_rated_count'] ?? 0);
                                                                $gamoTotal = (int) ($gamoStat['unlocked_total_activities'] ?? 0);
                                                                $gamoPercent = (int) ($gamoStat['percent'] ?? 0);
                                                                $levelsText = ! empty($gamoStat['unlocked_levels'])
                                                                    ? 'Level ' . implode(', ', $gamoStat['unlocked_levels'])
                                                                    : 'Level terbuka';
                                                                $gamoTooltip = "{$auditeeGamo}: {$gamoRated}/{$gamoTotal} activity ({$gamoPercent}%) pada {$levelsText} — {$gamoStat['status_label']}";
                                                                $canJumpToGamo = $showAuditeeAnswers || isset($assignedGamoSet[$auditeeGamo]);
                                                            @endphp
                                                            @if ($canJumpToGamo)
                                                                <button type="button"
                                                                    class="gamo-progress-pill {{ $gamoClass }} js-jump-gamo-btn"
                                                                    data-jump-gamo="{{ $auditeeGamo }}"
                                                                    @if ($isSelfUser) data-peer-self-pill="{{ $auditeeGamo }}" @endif
                                                                    title="{{ $gamoTooltip }}"
                                                                    aria-label="{{ $gamoTooltip }}">
                                                                    <span class="gamo-progress-dot" aria-hidden="true"></span>
                                                                    <span class="gamo-progress-code">{{ $auditeeGamo }}</span>
                                                                    <span class="gamo-progress-count">{{ $gamoRated }}/{{ $gamoTotal }}@if ($gamoStatus === 'complete') ✓@endif</span>
                                                                </button>
                                                            @else
                                                                <span class="gamo-progress-pill {{ $gamoClass }}"
                                                                    title="{{ $gamoTooltip }}"
                                                                    aria-label="{{ $gamoTooltip }}">
                                                                    <span class="gamo-progress-dot" aria-hidden="true"></span>
                                                                    <span class="gamo-progress-code">{{ $auditeeGamo }}</span>
                                                                    <span class="gamo-progress-count">{{ $gamoRated }}/{{ $gamoTotal }}@if ($gamoStatus === 'complete') ✓@endif</span>
                                                                </span>
                                                            @endif
                                                        @endforeach
                                                    </div>
                                                </td>
                                                <td>
                                                    <div class="d-flex justify-content-between align-items-center small mb-1 tabular-nums">
                                                        <span @if ($isSelfUser) data-peer-self-summary-text @endif>{{ $auditeeRated }} / {{ $auditeeTotal }} activity</span>
                                                        <span class="fw-semibold text-muted" @if ($isSelfUser) data-peer-self-summary-percent @endif>{{ $auditeePercent }}%</span>
                                                    </div>
                                                    <div class="progress auditee-progress-track" role="progressbar" aria-label="Progres rating {{ $auditee['name'] }}"
                                                        aria-valuenow="{{ $auditeePercent }}" aria-valuemin="0" aria-valuemax="100"
                                                        @if ($isSelfUser) data-peer-self-summary-progressbar @endif>
                                                        <div class="progress-bar {{ $auditeeBarClass }}" style="width: {{ $auditeePercent }}%;" @if ($isSelfUser) data-peer-self-summary-bar @endif></div>
                                                    </div>
                                                </td>
                                                <td>
                                                    <span class="badge rounded-pill {{ $auditee['status_badge_class'] }}" @if ($isSelfUser) data-peer-self-status-badge @endif>{{ $auditee['status_label'] }}</span>
                                                    @if ($auditee['submitted_at'])
                                                        <div class="text-muted mt-1" style="font-size: 0.72rem;">Dikirim {{ $auditee['submitted_at'] }}</div>
                                                    @endif
                                                </td>
                                                @if ($showAuditeeAnswers && ! empty($confirmationBoard['is_active']))
                                                    <td>
                                                        @if ($auditeeConfirm)
                                                            <span class="badge rounded-pill {{ $auditeeConfirm['status_badge_class'] }}">{{ $auditeeConfirm['status_label'] }}</span>
                                                            <div class="text-muted mt-1" style="font-size: 0.72rem;">
                                                                {{ $auditeeConfirm['confirmed_count'] }}/{{ $auditeeConfirm['rated_count'] }} dikonfirmasi
                                                                @if ($auditeeConfirm['objected_count'] > 0)
                                                                    · <span class="text-danger fw-semibold">{{ $auditeeConfirm['objected_count'] }} keberatan</span>
                                                                @endif
                                                            </div>
                                                        @else
                                                            <span class="text-muted small">&mdash;</span>
                                                        @endif
                                                    </td>
                                                @endif
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                            </div>

                            <div id="auditee-panel-gamo-matrix" role="tabpanel" aria-labelledby="auditee-tab-gamo-matrix" hidden>
                                <div class="table-responsive gamo-matrix-scroll" tabindex="0" role="region" aria-label="Matriks GAMO per User">
                                    <table class="table table-sm table-hover align-middle mb-0 gamo-matrix-table">
                                        <thead>
                                            <tr>
                                                <th scope="col" class="gamo-matrix-sticky-col">GAMO</th>
                                                @if ($showAuditeeAnswers)
                                                    <th scope="col" class="text-center gamo-matrix-all-col"
                                                        title="Nilai tertinggi per GAMO dari seluruh auditee yang dinilai (dengan rentang terendah–tertinggi bila ada lebih dari 1 responden berbeda)">
                                                        All (Tertinggi)
                                                    </th>
                                                @endif
                                                @foreach ($matrixUsers as $mUser)
                                                    @php
                                                        $isSelfMatrixUser = $showPeerProgressBoard && ! empty($mUser['is_current_user']);
                                                        $mUserTitle = $showAuditeeAnswers && ! empty($mUser['email'])
                                                            ? "{$mUser['name']} ({$mUser['email']})"
                                                            : $mUser['name'];
                                                    @endphp
                                                    <th scope="col" class="text-center gamo-matrix-user-col {{ $isSelfMatrixUser ? 'auditee-self-col' : '' }}" title="{{ $mUserTitle }}">
                                                        <div class="d-inline-flex align-items-center gap-2 justify-content-center">
                                                            <span class="auditee-avatar auditee-avatar-xs auditee-color-{{ $mUser['auditee_index'] % 6 }}" aria-hidden="true">{{ $mUser['initials'] }}</span>
                                                            <span class="text-truncate fw-semibold" style="max-width: 120px;">{{ $mUser['name'] }}</span>
                                                            @if ($isSelfMatrixUser)
                                                                <span class="badge rounded-pill bg-primary-subtle text-primary border" style="font-size: 0.62rem;">Anda</span>
                                                            @endif
                                                        </div>
                                                    </th>
                                                @endforeach
                                                <th scope="col" class="text-center gamo-matrix-total-col" title="Jumlah auditee yang sudah Submit dibanding auditee ditugaskan">Jumlah</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @forelse ($matrixRows as $mRow)
                                                <tr>
                                                    <th scope="row" class="gamo-matrix-sticky-col">
                                                        @php
                                                            $canJumpMatrixGamo = $showAuditeeAnswers || isset($assignedGamoSet[$mRow['objective_id']]);
                                                            $matrixGamoTitle = $mRow['objective_name'] !== ''
                                                                ? "{$mRow['objective_id']} — {$mRow['objective_name']}"
                                                                : $mRow['objective_id'];
                                                        @endphp
                                                        <div class="gamo-matrix-gamo-label">
                                                            @if ($canJumpMatrixGamo)
                                                                <button type="button"
                                                                    class="btn btn-link p-0 fw-bold text-primary text-decoration-none gamo-matrix-gamo-code js-jump-gamo-btn"
                                                                    data-jump-gamo="{{ $mRow['objective_id'] }}"
                                                                    title="{{ $matrixGamoTitle }}">
                                                                    {{ $mRow['objective_id'] }}
                                                                </button>
                                                            @else
                                                                <span class="fw-bold text-dark gamo-matrix-gamo-code">{{ $mRow['objective_id'] }}</span>
                                                            @endif
                                                            @if ($mRow['objective_name'] !== '')
                                                                <div class="gamo-matrix-gamo-name text-truncate" title="{{ $mRow['objective_name'] }}">
                                                                    {{ $mRow['objective_name'] }}
                                                                </div>
                                                            @endif
                                                        </div>
                                                    </th>
                                                    @if ($showAuditeeAnswers)
                                                        @php
                                                            $allSummary = $mRow['all_summary'] ?? null;
                                                            $allHasRated = ! empty($allSummary['has_rated']);
                                                            $allMaxLevel = (int) ($allSummary['max_level'] ?? 0);
                                                            $allMaxRating = (string) ($allSummary['max_rating_string'] ?? '0N');
                                                            $allHasRange = ! empty($allSummary['has_range']);
                                                            $allRangeText = $allHasRange
                                                                ? "{$allSummary['min_rating_string']} – {$allMaxRating}"
                                                                : null;
                                                            $allTip = $allHasRated
                                                                ? ($allHasRange
                                                                    ? "{$mRow['objective_id']}: Tertinggi {$allMaxRating} ({$allSummary['max_user_name']}) · Terendah {$allSummary['min_rating_string']} ({$allSummary['min_user_name']}) dari {$allSummary['rated_respondents_count']} auditee dinilai"
                                                                    : "{$mRow['objective_id']}: Tertinggi {$allMaxRating} ({$allSummary['max_user_name']}) dari {$allSummary['rated_respondents_count']} auditee dinilai")
                                                                : "{$mRow['objective_id']}: Belum ada auditee yang menilai (dihitung 0 pada rata-rata)";
                                                        @endphp
                                                        <td class="text-center gamo-matrix-all-cell tabular-nums" title="{{ $allTip }}">
                                                            @if ($allHasRated)
                                                                <span class="gamo-all-score-badge level-score-{{ min(max($allMaxLevel, 0), 5) }}">{{ $allMaxLevel }} · {{ $allMaxRating }}</span>
                                                                @if ($allHasRange)
                                                                    <div class="gamo-all-range-text">Range: {{ $allRangeText }}</div>
                                                                @endif
                                                            @else
                                                                <span class="gamo-all-empty-zero">0</span>
                                                            @endif
                                                        </td>
                                                    @endif
                                                    @foreach ($matrixUsers as $mUser)
                                                        @php
                                                            $cell = $mRow['cells'][$mUser['assignment_id']] ?? ['assigned' => false, 'status' => 'unassigned'];
                                                            $lvlText = ! empty($cell['unlocked_levels']) ? 'Level ' . implode(', ', $cell['unlocked_levels']) : 'Level terbuka';
                                                            $isSelfMatrixUser = $showPeerProgressBoard && ! empty($mUser['is_current_user']);
                                                            $isSelfMatrixCell = $isSelfMatrixUser && ! empty($cell['assigned']);
                                                        @endphp
                                                        <td class="text-center gamo-matrix-cell {{ ! $cell['assigned'] ? 'is-unassigned' : '' }} {{ $isSelfMatrixUser ? 'auditee-self-col' : '' }}"
                                                            @if ($isSelfMatrixCell)
                                                                data-peer-self-matrix-cell="{{ $mRow['objective_id'] }}"
                                                                data-peer-self-user="{{ $mUser['name'] }}"
                                                            @endif>
                                                            @if (! $cell['assigned'])
                                                                <span class="gamo-matrix-empty-dash" aria-label="Tidak ditugaskan" title="{{ $mUser['name'] }} tidak ditugaskan pada {{ $mRow['objective_id'] }}">&mdash;</span>
                                                            @else
                                                                @php
                                                                    $cellRated = (int) ($cell['rated_count'] ?? 0);
                                                                    $cellTotal = (int) ($cell['total_activities'] ?? 0);
                                                                    $cellStatus = (string) ($cell['status'] ?? 'not_started');
                                                                    $cellRatingString = ($cellRated > 0 && ! empty($cell['rating_string'])) ? (string) $cell['rating_string'] : null;
                                                                    $cellClass = match ($cellStatus) {
                                                                        'complete' => 'gamo-status-complete',
                                                                        'in_progress' => 'gamo-status-in-progress',
                                                                        default => 'gamo-status-not-started',
                                                                    };
                                                                    $ratingTipSuffix = $cellRatingString !== null ? ", Capability {$cellRatingString}" : '';
                                                                    $cellTip = match ($cellStatus) {
                                                                        'complete' => "{$mUser['name']} · {$mRow['objective_id']}: Submitted ({$cellRated}/{$cellTotal} activity{$ratingTipSuffix} pada {$lvlText})",
                                                                        'in_progress' => "{$mUser['name']} · {$mRow['objective_id']}: Draft ({$cellRated}/{$cellTotal} activity, {$cell['percent']}%{$ratingTipSuffix} pada {$lvlText})",
                                                                        default => "{$mUser['name']} · {$mRow['objective_id']}: Belum dimulai (0/{$cellTotal} activity pada {$lvlText})",
                                                                    };
                                                                @endphp
                                                                <span class="gamo-progress-pill {{ $cellClass }} gamo-matrix-pill" title="{{ $cellTip }}" aria-label="{{ $cellTip }}">
                                                                    @if ($cellStatus === 'complete')
                                                                        <span class="gamo-matrix-indicator" aria-hidden="true">✓</span>
                                                                    @else
                                                                        <span class="gamo-matrix-indicator" aria-hidden="true"><span class="gamo-progress-dot"></span></span>
                                                                    @endif
                                                                    <span class="gamo-progress-count">{{ $cellStatus === 'not_started' ? "0/{$cellTotal}" : "{$cellRated}/{$cellTotal}" }}</span>
                                                                    @if ($cellRatingString !== null)
                                                                        <span class="gamo-matrix-score-sep" aria-hidden="true">-</span>
                                                                        <span class="gamo-matrix-score">{{ $cellRatingString }}</span>
                                                                    @endif
                                                                </span>
                                                            @endif
                                                        </td>
                                                    @endforeach
                                                    @php
                                                        $rowCompleted = (int) $mRow['completed_count'];
                                                        $rowAssigned = (int) $mRow['assigned_count'];
                                                        $rowPartial = (int) $mRow['in_progress_count'];
                                                        $selfRowCell = ($showPeerProgressBoard && $selfMatrixUserAssignmentId !== null)
                                                            ? ($mRow['cells'][$selfMatrixUserAssignmentId] ?? null)
                                                            : null;
                                                        $selfAssignedInRow = ! empty($selfRowCell['assigned']);
                                                        $selfCompletedInRow = $selfAssignedInRow && (($selfRowCell['status'] ?? '') === 'complete') ? 1 : 0;
                                                        $selfPartialInRow = $selfAssignedInRow && (($selfRowCell['status'] ?? '') === 'in_progress') ? 1 : 0;
                                                        $otherRowCompleted = max(0, $rowCompleted - $selfCompletedInRow);
                                                        $otherRowPartial = max(0, $rowPartial - $selfPartialInRow);
                                                        $rowTip = $rowAssigned === 0
                                                            ? "{$mRow['objective_id']}: Belum ada user yang ditugaskan"
                                                            : "{$mRow['objective_id']}: {$rowCompleted} submitted, {$rowPartial} draft dari {$rowAssigned} user ditugaskan";
                                                    @endphp
                                                    <td class="text-center gamo-matrix-total-cell tabular-nums"
                                                        @if ($showPeerProgressBoard)
                                                            data-peer-matrix-total-row="{{ $mRow['objective_id'] }}"
                                                            data-other-completed="{{ $otherRowCompleted }}"
                                                            data-other-partial="{{ $otherRowPartial }}"
                                                            data-row-assigned="{{ $rowAssigned }}"
                                                            data-self-assigned="{{ $selfAssignedInRow ? '1' : '0' }}"
                                                        @endif>
                                                        <div class="d-inline-flex align-items-center justify-content-center" title="{{ $rowTip }}">
                                                            @if ($rowAssigned === 0)
                                                                <span class="gamo-matrix-empty-dash" aria-label="Belum ada user ditugaskan">&mdash;</span>
                                                            @else
                                                                <span>
                                                                    <span class="fw-bold {{ $rowCompleted === $rowAssigned ? 'text-success' : ($rowCompleted > 0 || $rowPartial > 0 ? 'text-dark' : 'text-muted') }}">{{ $rowCompleted }}</span><span class="text-muted small">/{{ $rowAssigned }}</span>
                                                                </span>
                                                            @endif
                                                        </div>
                                                    </td>
                                                </tr>
                                            @empty
                                                <tr>
                                                    <td colspan="{{ count($matrixUsers) + ($showAuditeeAnswers ? 3 : 2) }}" class="text-center text-muted py-3">
                                                        Belum ada GAMO pada scope ini.
                                                    </td>
                                                </tr>
                                            @endforelse
                                        </tbody>
                                        @if ($matrixRows !== [])
                                            <tfoot>
                                                <tr class="fw-semibold">
                                                    <th scope="row" class="gamo-matrix-sticky-col small">Total Submitted</th>
                                                    @if ($showAuditeeAnswers)
                                                        <td class="text-center small tabular-nums gamo-matrix-all-foot"
                                                            title="Rata-rata nilai tertinggi seluruh GAMO pada scope ({{ (int) ($gamoMatrix['total_gamos'] ?? 0) }} GAMO)">
                                                            <span class="text-muted fw-normal me-1">Rata-rata:</span>
                                                            <span class="fw-bold text-primary">{{ $gamoMatrix['all_avg_level_label'] ?? '0.00' }}</span>
                                                        </td>
                                                    @endif
                                                    @foreach ($matrixUsers as $mUser)
                                                        @php
                                                            $isSelfMatrixUser = $showPeerProgressBoard && ! empty($mUser['is_current_user']);
                                                        @endphp
                                                        <td class="text-center small tabular-nums {{ $isSelfMatrixUser ? 'auditee-self-col' : '' }}"
                                                            @if ($isSelfMatrixUser) data-peer-self-matrix-footer-user @endif>
                                                            <span class="fw-bold text-dark" @if ($isSelfMatrixUser) data-footer-completed @endif>{{ (int) ($mUser['completed_gamos_count'] ?? 0) }}</span><span class="text-muted">/{{ (int) ($mUser['assigned_gamos_count'] ?? 0) }}</span>
                                                        </td>
                                                    @endforeach
                                                    <td class="text-center small fw-bold text-primary tabular-nums"
                                                        @if ($showPeerProgressBoard)
                                                            data-peer-self-matrix-footer-total
                                                            data-other-total-completed="{{ $otherUsersTotalCompleted }}"
                                                        @endif>
                                                        {{ collect($matrixRows)->sum('completed_count') }}
                                                    </td>
                                                </tr>
                                            </tfoot>
                                        @endif
                                    </table>
                                </div>
                            </div>
                            </div>
                        </div>
                    </section>
                @endif

                <div id="domain-overview-wrapper" class="domain-overview-wrapper mt-3" style="display: none;">
                    <button class="domain-overview-toggle" type="button" id="domain-overview-toggle"
                        aria-expanded="true">
                        <span><i class="fas fa-chart-line me-2"></i>Domain Summary Result</span>
                        <i class="fas fa-chevron-up toggle-indicator"></i>
                    </button>
                    <div class="domain-level-card" id="domain-level-overview">
                        <div class="domain-level-header">
                            <div>
                                <h5 class="domain-level-title" id="domain-level-title"></h5>
                            </div>
                            <span class="domain-level-pill" id="domain-level-pill">EDM</span>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-bordered table-hover align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th rowspan="2" style="width: 10%; vertical-align: middle;">Gamo</th>
                                        <th rowspan="2" style="width: 25%; vertical-align: middle;">Gamo Name</th>
                                        <th colspan="6" class="text-center">Score</th>
                                        <th rowspan="2" class="text-center"
                                            style="width: 12%; vertical-align: middle;">Value</th>
                                        <th rowspan="2" class="text-center"
                                            style="width: 12%; vertical-align: middle;">Rating</th>
                                        <th rowspan="2" class="text-center"
                                            style="width: 14%; vertical-align: middle;">Maximum Capability</th>
                                    </tr>
                                    <tr>
                                        <th class="text-center" style="width: 10%">0</th>
                                        <th class="text-center" style="width: 10%">1</th>
                                        <th class="text-center" style="width: 10%">2</th>
                                        <th class="text-center" style="width: 10%">3</th>
                                        <th class="text-center" style="width: 10%">4</th>
                                        <th class="text-center" style="width: 10%">5</th>
                                    </tr>
                                </thead>
                                <tbody id="domain-level-rows"></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row" id="recap-standalone-row" style="display: none;">
            <div class="col-12">
                <div class="recap-standalone-wrapper" id="recap-standalone-wrapper">
                    <div class="recap-standalone-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <div>
                            <h5 class="recap-title mb-0">Assessment Recapitulation Result</h5>
                            @if ($showAuditeeAnswers)
                                <div class="small text-muted d-none mt-1" id="recap-auditee-summary"></div>
                            @elseif ($isSelfAssessmentMode)
                                <div class="small text-muted d-none mt-1" id="recap-assessor-summary"></div>
                            @endif
                        </div>
                        @if ($showAuditeeAnswers)
                            <div class="d-flex flex-wrap align-items-center gap-3">
                                <button type="button"
                                    class="btn btn-sm btn-outline-primary recap-highest-btn"
                                    id="btn-recap-auditee-highest"
                                    aria-pressed="false"
                                    title="Gabungkan responden per GAMO dengan mengambil nilai tertinggi beserta rentang terendah–tertinggi">
                                    <i class="fas fa-layer-group me-1" aria-hidden="true"></i>Ambil Nilai Tertinggi (Merge)
                                </button>
                                <div class="form-check form-switch m-0">
                                    <input class="form-check-input" type="checkbox" role="switch" id="toggle-recap-auditee" checked>
                                    <label class="form-check-label small fw-semibold" for="toggle-recap-auditee">Tampilkan versi auditee</label>
                                </div>
                            </div>
                        @elseif ($isSelfAssessmentMode)
                            <div class="d-flex flex-wrap align-items-center gap-3">
                                <div class="form-check form-switch m-0">
                                    <input class="form-check-input" type="checkbox" role="switch" id="toggle-recap-assessor" checked>
                                    <label class="form-check-label small fw-semibold" for="toggle-recap-assessor">Tampilkan nilai auditor</label>
                                </div>
                                @if ($otherAuditeeSummaryRows !== [])
                                    <div class="form-check form-switch m-0">
                                        <input class="form-check-input" type="checkbox" role="switch" id="toggle-recap-other-auditees" checked>
                                        <label class="form-check-label small fw-semibold" for="toggle-recap-other-auditees">Tampilkan auditee lain</label>
                                    </div>
                                @endif
                            </div>
                        @endif
                    </div>
                    <div id="recap-standalone-body"></div>
                    <div id="recap-other-auditees-wrapper" class="mt-4 d-none"></div>
                </div>
            </div>
        </div>

        <div class="row" id="diagram-standalone-row" style="display: none;">
            <div class="col-12">
                <div class="diagram-standalone-wrapper" id="diagram-standalone-wrapper">
                    <div class="recap-standalone-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <div>
                            <h5 class="recap-title mb-0">Spider Web Diagram</h5>
                        </div>
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            @if ($showAuditeeAnswers)
                                <button type="button"
                                    class="btn btn-sm btn-outline-primary recap-highest-btn active"
                                    id="btn-diagram-toggle-auditee"
                                    aria-pressed="true"
                                    title="Tampilkan atau sembunyikan nilai maturity Self-Assessment Auditee (diambil dari nilai tertinggi per GAMO)">
                                    <i class="fas fa-users me-1" aria-hidden="true"></i>Self-Assessment Auditee (Tertinggi)
                                </button>
                            @endif
                            <button type="button" class="btn btn-sm btn-outline-primary" id="btn-export-diagram-png">
                                <i class="fas fa-image me-1"></i>Export as PNG
                            </button>
                        </div>
                    </div>
                    <div id="diagram-standalone-body"></div>
                    <div id="diagram-maturity-container" class="text-center mt-4 pb-4" style="display: none;">
                        <div class="d-flex flex-wrap justify-content-center align-items-start gap-5">
                            <div>
                                <h5 class="text-muted mb-2" id="diagram-maturity-label">I&T Maturity Score</h5>
                                <div id="diagram-maturity-value" class="display-4 fw-bold text-primary"></div>
                            </div>
                            <div id="diagram-auditee-maturity-block" class="d-none">
                                <h5 class="text-muted mb-2">I&T Maturity Self-Assessment <span class="badge bg-light text-secondary border fw-normal ms-1" style="font-size: 0.72rem;">Tertinggi</span></h5>
                                <div id="diagram-auditee-maturity-value" class="display-4 fw-bold" style="color: #7c3aed;"></div>
                                <div id="diagram-auditee-maturity-meta" class="small text-muted mt-1"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Edit Scope Modal --}}
        @if ($canManageAssessment)
        <div class="modal fade" id="editScopeModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-xl modal-dialog-scrollable">
                <div class="modal-content">
                    <div class="modal-header border-bottom-0 pb-0">
                        <div>
                            <h5 class="modal-title fw-bold text-primary" id="scopeModalTitle">Edit Scope</h5>
                            <p class="text-muted small mb-0" id="scopeModalDesc">Select the Governance & Management
                                Objectives relevant to this assessment.</p>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body bg-light">
                        {{-- Scope Selector --}}
                        <div class="mb-3">
                            <label for="modalScopeSelector" class="form-label fw-bold">Pilih Scope</label>
                            <div class="input-group">
                                <select id="modalScopeSelector" class="form-select">
                                    @forelse($allScopes as $scope)
                                        <option value="{{ $scope->id }}"
                                            {{ $activeScope && $activeScope->id == $scope->id ? 'selected' : '' }}>
                                            {{ $scope->nama_scope }}
                                        </option>
                                    @empty
                                    @endforelse
                                    <option value="ADD_NEW">+ Tambah Scope Baru</option>
                                </select>
                                <button class="btn btn-outline-primary" type="button" id="btnSwitchScope"
                                    title="Pindah ke scope ini">
                                    <i class="fas fa-external-link-alt me-2"></i>Buka Scope
                                </button>
                            </div>
                        </div>
                        <div id="scopeNameSection" class="mb-3" style="display:none;">
                            <label for="newScopeName" class="form-label fw-bold">Nama Scope</label>
                            <input type="text" class="form-control" id="newScopeName"
                                placeholder="Contoh: Audit Q1, Sistem Kritis">
                        </div>
                        <div id="scopeContainer" class="d-flex flex-column gap-4">
                            <!-- Content generated by JS -->
                        </div>
                    </div>
                    <div class="modal-footer bg-white border-top-0 pt-0 mt-3">
                        <div class="d-flex justify-content-between w-100 align-items-center mt-3">
                            <div class="fw-bold text-primary">
                                <span id="selectedCount" class="fs-5">0</span> objektif dipilih
                            </div>
                            <div class="d-flex gap-2">
                                <button type="button" class="btn btn-outline-danger me-2" id="btnDeleteScope"
                                    style="display:none;">
                                    <i class="fas fa-trash-alt me-1"></i>Hapus
                                </button>
                                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                                <button type="button" class="btn btn-primary px-4" id="btnSaveScope">
                                    <span class="spinner-border spinner-border-sm d-none me-2" role="status"
                                        aria-hidden="true"></span>
                                    Simpan Perubahan
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <script>
            document.addEventListener('DOMContentLoaded', function() {
                // Track which scope is being edited
                window.editingScopeId = null;

                // Modal Scope Selector Handler
                const modalScopeSelector = document.getElementById('modalScopeSelector');
                if (modalScopeSelector) {
                    // Function to update UI based on selected scope
                    function updateScopeUI() {
                        const selectedValue = modalScopeSelector.value;

                        if (selectedValue === 'ADD_NEW') {
                            // Creating new scope
                            window.editingScopeId = null;
                            document.getElementById('scopeModalTitle').textContent = 'Tambah Scope Baru';
                            document.getElementById('scopeModalDesc').textContent =
                                'Masukkan nama untuk scope baru dan pilih domain.';
                            document.getElementById('scopeNameSection').style.display = 'block';
                            document.getElementById('newScopeName').value = '';
                            document.getElementById('btnSwitchScope').style.display = 'none'; // Hide switch button
                            // Hide delete button
                            const btnDel = document.getElementById('btnDeleteScope');
                            if (btnDel) btnDel.style.display = 'none';

                            // Uncheck all checkboxes
                            document.querySelectorAll('.scope-checkbox').forEach(cb => {
                                cb.checked = false;
                            });
                        } else if (selectedValue) {
                            // Editing existing scope - load data without redirect
                            window.editingScopeId = selectedValue;
                            document.getElementById('btnSwitchScope').style.display =
                                'inline-block'; // Show switch button

                            // Show delete button
                            const btnDel = document.getElementById('btnDeleteScope');
                            if (btnDel) btnDel.style.display = 'inline-block';

                            const scopeName = modalScopeSelector.options[modalScopeSelector.selectedIndex].text;

                            document.getElementById('scopeModalTitle').textContent = 'Edit Scope';
                            document.getElementById('scopeModalDesc').textContent =
                                'Ubah nama dan pilihan domain untuk scope ini.';
                            // Show name input for renaming
                            document.getElementById('scopeNameSection').style.display = 'block';
                            document.getElementById('newScopeName').value = scopeName.trim();

                            // Load this scope's selected domains
                            const scopeData = window.SCOPE_DETAILS && window.SCOPE_DETAILS[selectedValue];
                            document.querySelectorAll('.scope-checkbox').forEach(cb => {
                                cb.checked = scopeData && scopeData.domains && scopeData.domains.includes(cb
                                    .value);
                            });
                        }

                        // Update count
                        const countEl = document.getElementById('selectedCount');
                        if (countEl) {
                            countEl.textContent = document.querySelectorAll('.scope-checkbox:checked').length;
                        }
                    }

                    // Switch Scope Button Handler
                    const btnSwitchScope = document.getElementById('btnSwitchScope');
                    if (btnSwitchScope) {
                        btnSwitchScope.addEventListener('click', function() {
                            const selectedValue = modalScopeSelector.value;
                            const scopeName = modalScopeSelector.options[modalScopeSelector.selectedIndex].text;

                            if (selectedValue && selectedValue !== 'ADD_NEW') {
                                // Switch confirmation
                                Swal.fire({
                                    title: 'Pindah Scope?',
                                    text: `Pindah tampilan aktif ke "${scopeName}"?`,
                                    icon: 'question',
                                    showCancelButton: true,
                                    confirmButtonColor: '#0f2b5c',
                                    confirmButtonText: 'Ya, Pindah!',
                                    cancelButtonText: 'Batal'
                                }).then((result) => {
                                    if (result.isConfirmed) {
                                        window.location.href =
                                            '{{ route('assessment.show', $evalId) }}?scope_id=' +
                                            selectedValue;
                                    }
                                });
                            }
                        });
                    }

                    // Delete Scope Button Handler
                    const btnDeleteScope = document.getElementById('btnDeleteScope');
                    if (btnDeleteScope) {
                        btnDeleteScope.addEventListener('click', function() {
                            const selectedValue = modalScopeSelector.value;
                            const scopeName = modalScopeSelector.options[modalScopeSelector.selectedIndex].text;

                            if (selectedValue && selectedValue !== 'ADD_NEW') {
                                Swal.fire({
                                    title: 'Hapus Scope?',
                                    text: `Apakah Anda yakin ingin menghapus scope "${scopeName}"?`,
                                    icon: 'warning',
                                    showCancelButton: true,
                                    confirmButtonColor: '#d33',
                                    cancelButtonColor: '#3085d6',
                                    confirmButtonText: 'Ya, Hapus!',
                                    cancelButtonText: 'Batal'
                                }).then((result) => {
                                    if (result.isConfirmed) {
                                        // AJAX Delete
                                        fetch(window.DELETE_SCOPE_URL, {
                                                method: 'DELETE',
                                                headers: {
                                                    'Content-Type': 'application/json',
                                                    'X-CSRF-TOKEN': document.querySelector(
                                                        'meta[name="csrf-token"]').content
                                                },
                                                body: JSON.stringify({
                                                    scope_id: selectedValue
                                                })
                                            })
                                            .then(response => response.json())
                                            .then(data => {
                                                if (data.success) {
                                                    Swal.fire(
                                                        'Terhapus!',
                                                        'Scope berhasil dihapus.',
                                                        'success'
                                                    ).then(() => {
                                                        window.location.reload();
                                                    });
                                                } else {
                                                    Swal.fire('Gagal', data.message ||
                                                        'Gagal menghapus.', 'error');
                                                }
                                            })
                                            .catch(err => {
                                                console.error(err);
                                                Swal.fire('Error', 'Terjadi kesalahan.', 'error');
                                            });
                                    }
                                });
                            }
                        });
                    }

                    // Listen to change
                    modalScopeSelector.addEventListener('change', updateScopeUI);

                    // Initialize on modal show
                    document.getElementById('editScopeModal').addEventListener('shown.bs.modal', updateScopeUI);
                }

                if (!window.ALL_OBJECTIVES_GROUPED) return;

                const container = document.getElementById('scopeContainer');
                const countEl = document.getElementById('selectedCount');
                const saveBtn = document.getElementById('btnSaveScope');

                // Fixed Order
                const orderedDomains = ['EDM', 'APO', 'BAI', 'DSS', 'MEA'];

                // Collect all objectives in order
                const allObjectives = [];
                orderedDomains.forEach(domain => {
                    const objectives = window.ALL_OBJECTIVES_GROUPED[domain];
                    if (objectives) {
                        allObjectives.push(...objectives);
                    }
                });

                // Build table
                let html = `
            <div class="table-responsive">
                <table class="table table-bordered table-hover align-middle mb-0" style="font-size: 0.9rem;">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 60px; text-align: center;">
                                <input class="form-check-input" type="checkbox" id="selectAllGamos" style="width: 1.25em; height: 1.25em;" title="Pilih Semua">
                            </th>
                            <th style="width: 100px;">GAMO</th>
                            <th>GAMO Name</th>`;

                // Add column for each existing scope
                if (window.ALL_SCOPES && window.ALL_SCOPES.length > 0) {
                    window.ALL_SCOPES.forEach(scope => {
                        html += `<th style="width: 120px; text-align: center;">${scope.nama_scope}</th>`;
                    });
                }

                html += `
                        </tr>
                    </thead>
                    <tbody>`;

                // Add row for each objective
                allObjectives.forEach(obj => {
                    html += `
                <tr>
                    <td style="text-align: center;">
                        <input class="form-check-input scope-checkbox" type="checkbox" 
                               value="${obj.objective_id}" style="width: 1.25em; height: 1.25em;">
                    </td>
                    <td class="fw-bold">${obj.objective_id}</td>
                    <td>${obj.objective}</td>`;

                    // Add checkmark columns for existing scopes
                    if (window.ALL_SCOPES && window.ALL_SCOPES.length > 0) {
                        window.ALL_SCOPES.forEach(scope => {
                            const isInScope = window.SCOPE_DETAILS[scope.id] &&
                                window.SCOPE_DETAILS[scope.id].domains.includes(obj.objective_id);
                            html += `<td style="text-align: center;">${isInScope ? '✓' : ''}</td>`;
                        });
                    }

                    html += `</tr>`;
                });

                html += `
                    </tbody>
                </table>
            </div>`;

                container.innerHTML = html;

                // Interactive counting
                const checkboxes = document.querySelectorAll('.scope-checkbox');

                function updateUI() {
                    let total = 0;
                    checkboxes.forEach(cb => {
                        if (cb.checked) total++;
                    });
                    countEl.textContent = total;
                }

                checkboxes.forEach(cb => {
                    if (window.CURRENT_SCOPE.includes(cb.value)) {
                        cb.checked = true;
                    }
                    cb.addEventListener('change', updateUI);
                });
                updateUI();

                // Handle Check/Uncheck All
                const selectAllCheckbox = document.getElementById('selectAllGamos');
                if (selectAllCheckbox) {
                    selectAllCheckbox.addEventListener('change', function() {
                        const isChecked = this.checked;
                        checkboxes.forEach(cb => {
                            cb.checked = isChecked;
                        });
                        updateUI();
                    });

                    // Optional: uncheck "Select All" if any individual box is unchecked
                    checkboxes.forEach(cb => {
                        cb.addEventListener('change', function() {
                            if (!this.checked) {
                                selectAllCheckbox.checked = false;
                            } else {
                                // Check if all are checked
                                const allChecked = Array.from(checkboxes).every(c => c.checked);
                                selectAllCheckbox.checked = allChecked;
                            }
                        });
                    });

                    // Initial check state
                    const allChecked = Array.from(checkboxes).length > 0 && Array.from(checkboxes).every(c => c
                        .checked);
                    selectAllCheckbox.checked = allChecked;
                }

                // Save
                saveBtn.addEventListener('click', function() {
                    const selected = Array.from(document.querySelectorAll('.scope-checkbox:checked')).map(cb =>
                        cb.value);

                    if (selected.length === 0) {
                        Swal.fire({
                            icon: 'warning',
                            title: 'Belum Ada Objektif Dipilih',
                            text: 'Mohon pilih setidaknya satu objektif.',
                            confirmButtonColor: '#0f2b5c'
                        });
                        return;
                    }

                    const isNewScope = window.editingScopeId === null;
                    const scopeNameInput = document.getElementById('newScopeName');
                    const scopeName = scopeNameInput.value.trim();
                    const actionText = isNewScope ? 'Buat Scope Baru' : 'Perbarui Scope';
                    const confirmText = isNewScope ?
                        `Buat scope "${scopeName}" dengan ${selected.length} objektif?` :
                        `Simpan perubahan pada scope "${scopeName}"?`;

                    if (!scopeName) {
                        Swal.fire({
                            icon: 'warning',
                            title: 'Nama Diperlukan',
                            text: 'Mohon masukkan nama scope.',
                            confirmButtonColor: '#0f2b5c'
                        });
                        return;
                    }

                    Swal.fire({
                        title: actionText,
                        text: confirmText,
                        icon: 'question',
                        showCancelButton: true,
                        confirmButtonColor: '#0f2b5c',
                        cancelButtonColor: '#6c757d',
                        confirmButtonText: 'Ya, Simpan',
                        cancelButtonText: 'Batal'
                    }).then((result) => {
                        if (result.isConfirmed) {
                            performSave(selected);
                        }
                    });
                });

                function performSave(selected) {
                    saveBtn.disabled = true;
                    saveBtn.querySelector('.spinner-border').classList.remove('d-none');

                    // Get scope name
                    const scopeNameInput = document.getElementById('newScopeName');
                    const isNewScope = window.editingScopeId === null;
                    const scopeName = scopeNameInput.value.trim();

                    const payload = isNewScope ? {
                        scopes: selected,
                        nama_scope: scopeName,
                        is_new: true
                    } : {
                        scopes: selected,
                        scope_id: window.editingScopeId,
                        nama_scope: scopeName
                    };

                    fetch(window.UPDATE_SCOPE_URL, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                            },
                            body: JSON.stringify(payload)
                        })
                        .then(response => response.json())
                        .then(data => {
                            if (data.success) {
                                Swal.fire({
                                    icon: 'success',
                                    title: 'Berhasil!',
                                    text: 'Scope berhasil diperbarui.',
                                    confirmButtonColor: '#0f2b5c',
                                    timer: 1500
                                }).then(() => {
                                    window.location.reload();
                                });
                            } else {
                                throw new Error(data.message || 'Terjadi kesalahan');
                            }
                        })
                        .catch(error => {
                            console.error('Error:', error);
                            Swal.fire({
                                icon: 'error',
                                title: 'Gagal',
                                text: 'Gagal memperbarui scope: ' + error.message,
                                confirmButtonColor: '#0f2b5c'
                            });
                            saveBtn.disabled = false;
                            saveBtn.querySelector('.spinner-border').classList.add('d-none');
                        });
                }
            });
        </script>

        @endif

        {{-- Ensure SweetAlert2 is loaded --}}
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

        {{-- Objectives Cards --}}
        @php
            $domainOrderMap = ['EDM' => 1, 'APO' => 2, 'BAI' => 3, 'DSS' => 4, 'MEA' => 5];
            $sortedObjectives = collect($objectives)->sortBy(function ($objective) use ($domainOrderMap) {
                $domain = preg_replace('/\d+/', '', $objective->objective_id);
                $domainRank = $domainOrderMap[$domain] ?? 99;
                return sprintf('%02d_%s', $domainRank, $objective->objective_id);
            });
        @endphp

        <div class="row" id="objectives-container">
            @foreach ($sortedObjectives as $objective)
                @php
                    $domain = preg_replace('/\d+/', '', $objective->objective_id);

                    // PERFORMANCE OPTIMIZATION: Pre-calculate groupings to avoid N+1 filters in loops
                    $practicesByLevel = [];
                    $allLevels = [];

                    foreach ($objective->practices as $practice) {
                        if ($practice->activities) {
                            foreach ($practice->activities as $activity) {
                                $lvl = $activity->capability_lvl;
                                $allLevels[] = $lvl;

                                if (!isset($practicesByLevel[$lvl])) {
                                    $practicesByLevel[$lvl] = [];
                                }

                                $pId = $practice->practice_id;
                                if (!isset($practicesByLevel[$lvl][$pId])) {
                                    $practicesByLevel[$lvl][$pId] = [
                                        'practice' => $practice,
                                        'activities' => [],
                                    ];
                                }
                                $practicesByLevel[$lvl][$pId]['activities'][] = $activity;
                            }
                        }
                    }

                    $uniqueLevels = array_unique($allLevels);
                    sort($uniqueLevels);
                    $minLevel = !empty($uniqueLevels) ? $uniqueLevels[0] : 2;
                    $maxLevel = min(5, !empty($uniqueLevels) ? end($uniqueLevels) : 2); // Cap at 5

                    // Calculate total Level 2 activities for the header stat
                    $totalLevel2Activities = 0;
                    if (isset($practicesByLevel[2])) {
                        foreach ($practicesByLevel[2] as $pData) {
                            $totalLevel2Activities += count($pData['activities']);
                        }
                    }

                    $practiceSummaryRows = [];
                    $practiceSummaryTotals = [
                        2 => 0,
                        3 => 0,
                        4 => 0,
                        5 => 0,
                        'total' => 0,
                    ];

                    foreach ($objective->practices as $practice) {
                        $levelCounts = [
                            2 => 0,
                            3 => 0,
                            4 => 0,
                            5 => 0,
                        ];

                        foreach ($practice->activities ?? [] as $activity) {
                            $rawLevel = (string) ($activity->capability_lvl ?? '');
                            preg_match('/(\d+)/', $rawLevel, $matches);
                            $levelNumber = isset($matches[1]) ? (int) $matches[1] : null;

                            if ($levelNumber !== null && array_key_exists($levelNumber, $levelCounts)) {
                                $levelCounts[$levelNumber]++;
                            }
                        }

                        $practiceTotal = array_sum($levelCounts);
                        if ($practiceTotal === 0) {
                            continue;
                        }

                        foreach ([2, 3, 4, 5] as $levelNumber) {
                            $practiceSummaryTotals[$levelNumber] += $levelCounts[$levelNumber];
                        }
                        $practiceSummaryTotals['total'] += $practiceTotal;

                        $practiceSummaryRows[] = [
                            'practice_id' => trim((string) $practice->practice_id, '"'),
                            'practice_name' => trim((string) $practice->practice_name, '"'),
                            'counts' => $levelCounts,
                            'total' => $practiceTotal,
                        ];
                    }
                @endphp
                <div class="col-12 mb-4 objective-card" id="objective-{{ $objective->objective_id }}"
                    data-domain="{{ $domain }}" data-objective-id="{{ $objective->objective_id }}"
                    data-objective-name="{{ $objective->objective }}">
                    <div class="card shadow-sm h-100">
                        {{-- Card Header --}}
                        <div class="card-header objective-header py-3">
                            @php
                                $domainFullNames = [
                                    'EDM' => 'Evaluate, Direct, and Monitor',
                                    'APO' => 'Align, Plan, and Organize',
                                    'BAI' => 'Build, Acquire, and Implement',
                                    'DSS' => 'Deliver, Service, and Support',
                                    'MEA' => 'Monitor, Evaluate, and Assess',
                                ];
                                $fullDomainName = $domainFullNames[$domain] ?? $domain;
                            @endphp
                            <div class="objective-hero d-flex justify-content-between align-items-start">
                                <div>
                                    <h5 class="objective-title mb-1">{{ $objective->objective_id }} -
                                        <span data-translate>{{ $objective->objective }}</span></h5>
                                    <div class="objective-domain" data-translate>{{ $fullDomainName }}</div>
                                </div>
                                <div class="objective-stats text-end">
                                    <div class="objective-stat" id="objective-stat-{{ $objective->objective_id }}">{{ $totalLevel2Activities }} activities</div>
                                    <div class="d-flex flex-wrap justify-content-end align-items-center gap-2 mt-2">
                                        <span class="gamo-progress-pill gamo-status-not-started gamo-card-progress-badge"
                                            id="gamo-progress-badge-{{ $objective->objective_id }}"
                                            title="{{ $objective->objective_id }}: 0/{{ $totalLevel2Activities }} activity pada level terbuka — Belum Dinilai">
                                            <span class="gamo-progress-dot" aria-hidden="true"></span>
                                            <span class="gamo-progress-code">0/{{ $totalLevel2Activities }}</span>
                                            <span class="gamo-progress-count">Belum Dinilai</span>
                                        </span>
                                        <span class="capability-badge badge-level-1"
                                            id="capability-level-{{ $objective->objective_id }}">
                                            Level <span class="level-number">1</span>
                                        </span>
                                    </div>
                                    @if ($isConfirmationMode)
                                        <button type="button"
                                            class="btn btn-sm btn-success mt-2 btn-confirm-gamo"
                                            data-objective-id="{{ $objective->objective_id }}"
                                            @disabled(! ($confirmationSummary['is_session_open'] ?? false) || ($confirmationSummary['is_final_confirmed'] ?? false))>
                                            <i class="fas fa-check-double me-1"></i>Confirm {{ $objective->objective_id }}
                                        </button>
                                    @endif
                                </div>
                            </div>
                            @if ($objective->objective_description || $objective->objective_purpose)
                                <div class="objective-summary mt-3">
                                    @if ($objective->objective_description)
                                        <div class="summary-column">
                                            <div class="summary-label">Description</div>
                                            <p class="objective-description-text mb-0" data-translate>
                                                {{ $objective->objective_description }}
                                            </p>
                                        </div>
                                    @endif
                                    @if ($objective->objective_purpose)
                                        <div class="summary-column">
                                            <div class="summary-label">Purpose</div>
                                            <p class="objective-purpose-text mb-0" data-translate>
                                                {{ $objective->objective_purpose }}
                                            </p>
                                        </div>
                                    @endif
                                </div>
                            @endif
                        </div>

                        @if (!empty($practiceSummaryRows))
                            <div class="practice-summary-block">
                                <button class="practice-summary-header practice-summary-toggle" type="button"
                                    data-practice-summary-toggle aria-expanded="true"
                                    aria-controls="practice-summary-content-{{ $objective->objective_id }}">
                                    <div>
                                        <div class="practice-summary-title">Practice Summary {{ $objective->objective_id }}</div>
                                    </div>
                                    <i class="fas fa-chevron-up toggle-indicator"></i>
                                </button>
                                <div class="practice-summary-content"
                                    id="practice-summary-content-{{ $objective->objective_id }}">
                                    <div class="table-responsive">
                                        <table class="table table-sm table-bordered mb-0 practice-summary-table">
                                            <thead>
                                                <tr>
                                                    <th rowspan="2" class="align-middle">Practice</th>
                                                    <th colspan="4" class="text-center align-middle">Total of Activities
                                                    </th>
                                                    <th rowspan="2" class="text-center align-middle total-col">Total</th>
                                                </tr>
                                            <tr>
                                                <th class="text-center level-col">LV 2</th>
                                                <th class="text-center level-col">LV 3</th>
                                                <th class="text-center level-col">LV 4</th>
                                                <th class="text-center level-col">LV 5</th>
                                            </tr>
                                            </thead>
                                            <tbody>
                                                @foreach ($practiceSummaryRows as $summaryRow)
                                                    <tr>
                                                        <td class="practice-cell">
                                                            <span
                                                                class="practice-summary-code">{{ $summaryRow['practice_id'] }}</span>
                                                            <span class="practice-summary-name">-
                                                                <span data-translate>{{ $summaryRow['practice_name'] }}</span></span>
                                                        </td>
                                                        @foreach ([2, 3, 4, 5] as $levelNumber)
                                                            <td class="text-center">
                                                                {{ $summaryRow['counts'][$levelNumber] > 0 ? $summaryRow['counts'][$levelNumber] : '-' }}
                                                            </td>
                                                        @endforeach
                                                        <td class="text-center total-col">{{ $summaryRow['total'] }}</td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                            <tfoot>
                                                <tr>
                                                    <td class="fw-bold">Total</td>
                                                    @foreach ([2, 3, 4, 5] as $levelNumber)
                                                        <td class="text-center fw-bold">
                                                            {{ $practiceSummaryTotals[$levelNumber] > 0 ? $practiceSummaryTotals[$levelNumber] : '-' }}
                                                        </td>
                                                    @endforeach
                                                    <td class="text-center fw-bold total-col">
                                                        {{ $practiceSummaryTotals['total'] > 0 ? $practiceSummaryTotals['total'] : '-' }}
                                                    </td>
                                                </tr>
                                                <tr class="practice-summary-metric-row">
                                                    <td class="fw-bold">Index</td>
                                                    @foreach ([2, 3, 4, 5] as $levelNumber)
                                                        <td class="text-center">
                                                            <span class="practice-summary-metric-value"
                                                                id="practice-summary-index-{{ $objective->objective_id }}-{{ $levelNumber }}"></span>
                                                        </td>
                                                    @endforeach
                                                    <td class="text-center"></td>
                                                </tr>
                                                <tr class="practice-summary-metric-row">
                                                    <td class="fw-bold">Rating</td>
                                                    @foreach ([2, 3, 4, 5] as $levelNumber)
                                                        <td class="text-center">
                                                            <span class="practice-summary-metric-value"
                                                                id="practice-summary-level-rating-{{ $objective->objective_id }}-{{ $levelNumber }}"></span>
                                                        </td>
                                                    @endforeach
                                                    <td class="text-center"></td>
                                                </tr>
                                                <tr class="practice-summary-metric-row">
                                                    <td class="fw-bold">Capability</td>
                                                    <td colspan="2" class="text-center">
                                                        <span class="practice-summary-metric-value"
                                                            id="practice-summary-value-{{ $objective->objective_id }}">0,00</span>
                                                    </td>
                                                    <td colspan="2" class="text-center">
                                                        <span class="practice-summary-metric-value"
                                                            id="practice-summary-rating-{{ $objective->objective_id }}">0N</span>
                                                    </td>
                                                    <td class="text-center">
                                                        <span class="practice-summary-metric-value"
                                                            id="practice-summary-level-{{ $objective->objective_id }}">0</span>
                                                    </td>
                                                </tr>
                                            </tfoot>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        @endif

                        {{-- Card Footer with Multi-Level Assessment --}}
                        <div class="card-footer bg-light">
                            @for ($level = $minLevel; $level <= $maxLevel; $level++)
                                @php
                                    $levelActivities = 0;
                                    if (isset($practicesByLevel[$level])) {
                                        foreach ($practicesByLevel[$level] as $pData) {
                                            $levelActivities += count($pData['activities']);
                                        }
                                    }
                                @endphp
                                @if ($levelActivities > 0)
                                    <div class="capability-level-section mb-3" data-level="{{ $level }}">
                                        <div class="level-section-header">
                                            <div class="level-section-info">
                                                <span class="level-pill">Level {{ $level }}</span>
                                                <span class="level-section-subtext">{{ $levelActivities }}
                                                    activities</span>
                                                <span class="gamo-progress-pill gamo-status-not-started level-progress-chip"
                                                    id="level-progress-{{ $objective->objective_id }}-{{ $level }}">
                                                    <span class="gamo-progress-dot" aria-hidden="true"></span>
                                                    <span class="gamo-progress-count">0/{{ $levelActivities }}</span>
                                                </span>
                                            </div>
                                            <div class="level-section-actions">
                                                <span class="capability-score level-score-chip"
                                                    id="level-score-{{ $objective->objective_id }}-{{ $level }}">
                                                    N (0.00)
                                                </span>
                                                <button type="button" class="btn btn-sm reference-toggle-btn"
                                                    data-column-toggle="reference"
                                                    data-objective-id="{{ $objective->objective_id }}"
                                                    data-level="{{ $level }}"
                                                    aria-pressed="true"
                                                    title="Hide reference">
                                                    <i class="fas fa-eye"></i>
                                                    <span class="column-toggle-text">Hide Reference</span>
                                                </button>
                                                @if ($showAuditeeAnswers)
                                                    <button type="button" class="btn btn-sm reference-toggle-btn"
                                                        data-column-toggle="auditee"
                                                        data-objective-id="{{ $objective->objective_id }}"
                                                        data-level="{{ $level }}"
                                                        aria-pressed="false"
                                                        title="Show auditee">
                                                        <i class="fas fa-eye-slash"></i>
                                                        <span class="column-toggle-text">Show Auditee</span>
                                                    </button>
                                                @elseif ($isSelfAssessmentMode)
                                                    <button type="button" class="btn btn-sm reference-toggle-btn"
                                                        data-column-toggle="auditor"
                                                        data-objective-id="{{ $objective->objective_id }}"
                                                        data-level="{{ $level }}"
                                                        aria-pressed="true"
                                                        title="Hide auditor">
                                                        <i class="fas fa-eye"></i>
                                                        <span class="column-toggle-text">Hide Auditor</span>
                                                    </button>
                                                @endif
                                                <button class="btn btn-sm level-toggle-btn toggle-level-details"
                                                    type="button" data-objective-id="{{ $objective->objective_id }}"
                                                    data-level="{{ $level }}"
                                                    data-min-level="{{ $minLevel }}"
                                                    data-required-previous="{{ $level > $minLevel ? 'true' : 'false' }}">
                                                    <i class="fas me-1 fa-chevron-down toggle-icon"></i>
                                                    <span class="toggle-text">Show Assesment</span>
                                                </button>
                                            </div>
                                        </div>

                                        {{-- Assessment Section for this level --}}
                                        <div class="assessment-section mt-3"
                                            id="assessment-{{ $objective->objective_id }}-{{ $level }}"
                                            style="display: none;">

                                            {{-- Activities Assessment for this level --}}
                                            <div class="table-responsive">
                                                <table class="table table-sm table-bordered align-middle assessment-table {{ $showAuditeeAnswers ? 'auditee-hidden' : '' }}">
                                                    <thead>
                                                        <tr>
                                                            <th class="text-center" style="width: 55px;">No</th>
                                                            <th style="width: 130px;">Practice</th>
                                                            <th style="width: 220px;">Practice Name</th>
                                                            <th style="width: 380px;">Activity</th>
                                                            <th style="width: 165px; min-width: 130px;">{{ $isSelfAssessmentMode ? 'Rating Auditee' : 'Rating' }}</th>
                                                            @if ($isSelfAssessmentMode)
                                                                <th class="auditor-column auditor-rating-column text-center" style="width: 150px; min-width: 120px;">Rating Auditor</th>
                                                            @endif
                                                            @if ($showAuditeeAnswers)
                                                                <th class="auditee-answer-column p-0 align-bottom" style="width: 640px; min-width: 600px;">
                                                                    <div class="text-center py-1" style="border-bottom: 1px solid #d5dcf3;">Jawaban Auditee</div>
                                                                    <div class="auditee-subgrid auditee-subgrid-head">
                                                                        <div>Auditee</div>
                                                                        <div class="text-center">Rating</div>
                                                                        <div>Evidence</div>
                                                                        <div>Notes</div>
                                                                        <div class="text-center">Aksi</div>
                                                                    </div>
                                                                </th>
                                                            @endif
                                                            <th class="reference-column-header"
                                                                style="width: 280px; min-width: 220px;">Reference</th>
                                                            <th style="width: 260px;">Evidence</th>
                                                            <th style="width: 340px; min-width: 300px;">Notes</th>
                                                            @if ($isSelfAssessmentMode)
                                                                <th class="auditor-column auditor-note-column" style="width: 300px; min-width: 240px;">Notes Auditor</th>
                                                            @elseif ($isConfirmationMode)
                                                                <th class="confirmation-column" style="width: 340px; min-width: 280px;">Konfirmasi Auditee</th>
                                                            @endif
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        @php
                                                            $activityCounter = 1;
                                                            $practicesForThisLevel = $practicesByLevel[$level] ?? [];
                                                        @endphp
                                                        @foreach ($practicesForThisLevel as $pData)
                                                            @php
                                                                $practice = $pData['practice'];
                                                                $activities = $pData['activities'];
                                                                $practiceReferences = collect($practice->infoflowoutput ?? [])
                                                                    ->map(function ($output) {
                                                                        $description = trim((string) ($output->description ?? ''), '"');
                                                                        $to = trim((string) ($output->to ?? ''), '"');

                                                                        if ($description === '' && $to === '') {
                                                                            return null;
                                                                        }

                                                                        return [
                                                                            'description' => $description,
                                                                            'to' => $to,
                                                                        ];
                                                                    })
                                                                    ->filter()
                                                                    ->unique(fn ($item) => $item['description'] . '|' . $item['to'])
                                                                    ->values();
                                                            @endphp
                                                            @foreach ($activities as $activity)
                                                                <tr class="activity-row">
                                                                    <td class="text-center fw-semibold">
                                                                        {{ $activityCounter }}</td>
                                                                    <td class="practice-code-cell text-center">
                                                                        <span
                                                                            class="practice-code-text">{{ trim($practice->practice_id, '"') }}</span>
                                                                    </td>
                                                                    <td class="practice-name-cell">
                                                                        <div class="fw-semibold" data-translate>
                                                                            {{ trim($practice->practice_name, '"') }}</div>
                                                                    </td>
                                                                    <td class="description-cell">
                                                                        <p class="mb-1 fw-medium" data-translate>
                                                                            {{ trim($activity->description, '"') }}</p>
                                                                    </td>
                                                                    <td class="rating-cell">
                                                                        <select
                                                                            class="form-select form-select-sm activity-rating-select {{ $canManageAssessment ? '' : 'd-none' }}"
                                                                            @disabled(! $canManageAssessment)
                                                                            data-activity-id="{{ $activity->activity_id }}"
                                                                            data-objective-id="{{ $objective->objective_id }}"
                                                                            data-level="{{ $level }}">
                                                                            <option value="">Select Rating</option>
                                                                            <option value="N">None</option>
                                                                            <option value="P">Partially</option>
                                                                            <option value="L">Largely</option>
                                                                            <option value="F">Fully</option>
                                                                        </select>
                                                                        @unless ($canManageAssessment)
                                                                            <span class="activity-rating-display" data-activity-id="{{ $activity->activity_id }}">—</span>
                                                                        @endunless
                                                                    </td>
                                                                    @if ($isSelfAssessmentMode)
                                                                        @php
                                                                            $auditorLevel = $assessorActivityRatings[$activity->activity_id] ?? null;
                                                                            $auditorRatingLabel = $auditorLevel ? ($auditeeRatingLabels[$auditorLevel] ?? $auditorLevel) : null;
                                                                            $auditorRatingClass = match ($auditorLevel) {
                                                                                'F' => 'rating-full',
                                                                                'L' => 'rating-high',
                                                                                'P' => 'rating-medium',
                                                                                'N' => 'rating-low',
                                                                                default => '',
                                                                            };
                                                                        @endphp
                                                                        <td class="auditor-column auditor-rating-cell text-center">
                                                                            @if ($auditorRatingLabel !== null)
                                                                                <span class="activity-rating-display {{ $auditorRatingClass }}">{{ $auditorRatingLabel }}</span>
                                                                            @else
                                                                                <span class="text-muted small">-</span>
                                                                            @endif
                                                                        </td>
                                                                    @endif
                                                                    @if ($showAuditeeAnswers)
                                                                        @php
                                                                            $activityAnswers = $auditeeAnswers[$activity->activity_id] ?? [];
                                                                            $activityConfirmations = $confirmationByActivity[$activity->activity_id] ?? [];
                                                                        @endphp
                                                                        <td class="auditee-answer-column auditee-answer-cell p-0">
                                                                            @if ($activityAnswers === [] && $activityConfirmations === [])
                                                                                <div class="p-2 text-muted small">
                                                                                    {{ isset($auditeeGamoSet[strtoupper((string) $objective->objective_id)]) ? 'Belum ada jawaban' : '-' }}
                                                                                </div>
                                                                            @else
                                                                                <div class="auditee-answer-cell-wrap">
                                                                                @foreach ($activityAnswers as $answer)
                                                                                    @php
                                                                                        $evItems = $answer['evidence'] !== [] ? array_values($answer['evidence']) : [null];
                                                                                        $evRowSpan = count($evItems);
                                                                                    @endphp
                                                                                    <div class="auditee-answer auditee-subgrid">
                                                                                        <div class="auditee-subcell" style="grid-column: 1; grid-row: 1 / span {{ $evRowSpan }};">
                                                                                            <div class="fw-semibold text-truncate" title="{{ $answer['user_name'] }}">{{ $answer['user_name'] }}</div>
                                                                                            @unless ($answer['submitted'])
                                                                                                <div class="text-muted" style="font-size: 0.7rem;">Draft</div>
                                                                                            @endunless
                                                                                            @if ($answer['adopted'])
                                                                                                <div class="text-muted" style="font-size: 0.7rem;">Diadopsi</div>
                                                                                            @endif
                                                                                        </div>
                                                                                        <div class="auditee-subcell text-center fw-bold auditee-rating-cell {{ $answer['level_class'] ?? '' }}"
                                                                                            style="grid-column: 2; grid-row: 1 / span {{ $evRowSpan }};"
                                                                                            title="{{ $auditeeRatingLabels[$answer['level']] ?? 'Belum dirating' }}">{{ $answer['level'] ?? '-' }}</div>
                                                                                        <div class="auditee-subcell" style="grid-column: 4; grid-row: 1 / span {{ $evRowSpan }}; white-space: pre-wrap;">{{ ! empty($answer['notes']) ? $answer['notes'] : '-' }}</div>
                                                                                        @foreach ($evItems as $evIdx => $evTitle)
                                                                                            @php
                                                                                                $evGridRow = $evIdx + 1;
                                                                                                $rowSepClass = $evIdx > 0 ? 'auditee-subrow-sep' : '';
                                                                                            @endphp
                                                                                            <div class="auditee-subcell {{ $rowSepClass }}" style="grid-column: 3; grid-row: {{ $evGridRow }};">
                                                                                                @if ($evTitle !== null)
                                                                                                    @include('assessment.partials.evidence-link-item', ['item' => $evTitle])
                                                                                                @else
                                                                                                    <span class="text-muted">-</span>
                                                                                                @endif
                                                                                            </div>
                                                                                            <div class="auditee-subcell text-center {{ $rowSepClass }}" style="grid-column: 5; grid-row: {{ $evGridRow }};">
                                                                                                <div class="d-inline-flex gap-1 align-items-center justify-content-center flex-wrap">
                                                                                                    @if ($evTitle !== null)
                                                                                                        <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2 auditee-view-btn evidence-detail-trigger"
                                                                                                            data-evidence-title="{{ $evTitle }}"
                                                                                                            title="Lihat detail evidence: {{ $evTitle }}">
                                                                                                            Lihat
                                                                                                        </button>
                                                                                                    @endif
                                                                                                    <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2 auditee-apply-btn"
                                                                                                        data-activity-id="{{ $activity->activity_id }}"
                                                                                                        data-rating="{{ $answer['level'] ?? '' }}"
                                                                                                        data-user-name="{{ $answer['user_name'] }}"
                                                                                                        data-evidence="{{ json_encode($evTitle !== null ? [$evTitle] : []) }}"
                                                                                                        data-evidence-title="{{ $evTitle ?? '' }}"
                                                                                                        data-notes="{{ $answer['notes'] ?? '' }}"
                                                                                                        title="{{ $evTitle !== null ? 'Salin rating, evidence '.$evTitle.', & notes ke form' : 'Salin jawaban '.$answer['user_name'].' ke form' }}">
                                                                                                        Pakai
                                                                                                    </button>
                                                                                                </div>
                                                                                            </div>
                                                                                        @endforeach
                                                                                    </div>
                                                                                @endforeach
                                                                                @if ($activityConfirmations !== [])
                                                                                    <div class="auditee-confirmation-strip p-2 border-top bg-light">
                                                                                        <div class="fw-semibold small text-dark mb-1">Status Konfirmasi:</div>
                                                                                        @foreach ($activityConfirmations as $confirmItem)
                                                                                            <div class="small mb-1">
                                                                                                <span class="fw-semibold">{{ $confirmItem['user_name'] }}</span>:
                                                                                                <span class="badge {{ $confirmItem['status_badge_class'] }}">{{ $confirmItem['status_label'] }}</span>
                                                                                                @if (! empty($confirmItem['objection_note']))
                                                                                                    <div class="text-danger mt-1" style="white-space: pre-wrap;">Keberatan: {{ $confirmItem['objection_note'] }}</div>
                                                                                                @endif
                                                                                            </div>
                                                                                        @endforeach
                                                                                    </div>
                                                                                @endif
                                                                                </div>
                                                                            @endif
                                                                        </td>
                                                                    @endif
                                                                    @if ($loop->first)
                                                                        <td class="reference-cell reference-column-cell"
                                                                            rowspan="{{ max(1, count($activities)) }}">
                                                                            @if ($practiceReferences->isNotEmpty())
                                                                                <ul class="reference-list mb-0">
                                                                                    @foreach ($practiceReferences as $reference)
                                                                                        <li>
                                                                                            <div class="reference-description" data-translate>
                                                                                                {{ $reference['description'] }}</div>
                                                                                            @if ($reference['to'] !== '')
                                                                                                <div class="reference-target">
                                                                                                    To:
                                                                                                    {{ $reference['to'] }}
                                                                                                </div>
                                                                                            @endif
                                                                                        </li>
                                                                                    @endforeach
                                                                                </ul>
                                                                            @else
                                                                                <span class="text-muted small">No reference
                                                                                    available</span>
                                                                            @endif
                                                                        </td>
                                                                    @endif

                                                                    <td class="evidence-cell">
                                                                        <div class="evidence-input-wrapper">
                                                                            <textarea class="form-control form-control-sm assessment-textarea evidence-input d-none"
                                                                                id="evidence_{{ $activity->activity_id }}" name="evidence_{{ $activity->activity_id }}"
                                                                                data-field-type="evidence" data-activity-id="{{ $activity->activity_id }}"
                                                                                data-objective-id="{{ $objective->objective_id }}" data-level="{{ $level }}" rows="2" readonly
                                                                                @disabled(! $canManageAssessment)
                                                                                style="background-color: #f8f9fa;" placeholder="Select evidence from the list..."></textarea>
                                                                            <div class="evidence-display"
                                                                                data-activity-id="{{ $activity->activity_id }}">
                                                                                <span class="text-muted small">No evidence
                                                                                    added</span>
                                                                            </div>
                                                                            @if ($canManageAssessment)
                                                                            <div class="d-flex gap-2 align-items-center">
                                                                                <button type="button"
                                                                                    class="btn btn-outline-secondary btn-sm evidence-modal-trigger"
                                                                                    data-activity-id="{{ $activity->activity_id }}"
                                                                                    data-objective-id="{{ $objective->objective_id }}"
                                                                                    data-level="{{ $level }}">
                                                                                    Pilih Evidence
                                                                                </button>
                                                                                <select
                                                                                    class="form-select form-select-sm evidence-history-select d-none"
                                                                                    data-activity-id="{{ $activity->activity_id }}"
                                                                                    data-objective-id="{{ $objective->objective_id }}"
                                                                                    data-level="{{ $level }}"
                                                                                    data-placeholder="Select saved evidence">
                                                                                    <option value="">Select saved
                                                                                        evidence...</option>
                                                                                </select>
                                                                            </div>
                                                                            @endif
                                                                        </div>
                                                                    </td>

                                                                    <td class="notes-cell">
                                                                        <textarea class="form-control form-control-sm assessment-textarea note-input {{ $canManageAssessment ? '' : 'd-none' }}" id="note_{{ $activity->activity_id }}"
                                                                            @disabled(! $canManageAssessment) @readonly(! $canManageAssessment)
                                                                            name="note_{{ $activity->activity_id }}" data-field-type="note" data-activity-id="{{ $activity->activity_id }}"
                                                                            data-objective-id="{{ $objective->objective_id }}" data-level="{{ $level }}" rows="2"
                                                                            placeholder="Enter additional notes or comments..."></textarea>
                                                                        @unless ($canManageAssessment)
                                                                            <div class="activity-note-display" data-activity-id="{{ $activity->activity_id }}" style="white-space: pre-wrap;">—</div>
                                                                        @endunless
                                                                    </td>
                                                                    @if ($isSelfAssessmentMode)
                                                                        @php
                                                                            $auditorNote = $assessorActivityNotes[$activity->activity_id] ?? null;
                                                                        @endphp
                                                                        <td class="auditor-column auditor-note-column auditor-note-cell">
                                                                            @if ($auditorNote !== null && $auditorNote !== '')
                                                                                <div class="auditor-note-text">{{ $auditorNote }}</div>
                                                                            @else
                                                                                <span class="text-muted small">-</span>
                                                                            @endif
                                                                        </td>
                                                                    @elseif ($isConfirmationMode)
                                                                        @php
                                                                            $confirmRow = $confirmationRows[$activity->activity_id] ?? [
                                                                                'is_rated' => false,
                                                                                'status' => 'pending',
                                                                                'status_label' => 'Pending',
                                                                                'status_badge_class' => 'bg-secondary',
                                                                                'objection_note' => null,
                                                                                'confirmed_at' => null,
                                                                                'can_confirm' => false,
                                                                                'can_object' => false,
                                                                            ];
                                                                        @endphp
                                                                        <td class="confirmation-column confirmation-cell" data-activity-id="{{ $activity->activity_id }}">
                                                                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                                                                                <div>
                                                                                    <span class="badge {{ $confirmRow['status_badge_class'] }} confirmation-row-badge">{{ $confirmRow['status_label'] }}</span>
                                                                                    @if (! empty($confirmRow['confirmed_at']))
                                                                                        <div class="text-muted confirmation-row-time" style="font-size: 0.72rem;">{{ $confirmRow['confirmed_at'] }}</div>
                                                                                    @endif
                                                                                </div>
                                                                                <div class="d-inline-flex gap-1 flex-wrap">
                                                                                    <button type="button"
                                                                                        class="btn btn-sm py-0 px-2 {{ $confirmRow['status'] === 'confirmed' ? 'btn-success' : 'btn-outline-success' }} btn-confirm-activity"
                                                                                        data-activity-id="{{ $activity->activity_id }}"
                                                                                        @disabled(! $confirmRow['can_confirm'])>
                                                                                        Confirm
                                                                                    </button>
                                                                                    <button type="button"
                                                                                        class="btn btn-sm py-0 px-2 {{ $confirmRow['status'] === 'objected' ? 'btn-danger' : 'btn-outline-danger' }} btn-toggle-objection"
                                                                                        data-activity-id="{{ $activity->activity_id }}"
                                                                                        @disabled(! $confirmRow['can_object'])>
                                                                                        Keberatan
                                                                                    </button>
                                                                                </div>
                                                                            </div>
                                                                            @if (! $confirmRow['is_rated'])
                                                                                <div class="small text-muted confirmation-unrated-hint">Belum dinilai Assessor</div>
                                                                            @endif
                                                                            <div class="confirmation-objection-preview small text-danger {{ ! empty($confirmRow['objection_note']) ? '' : 'd-none' }}" style="white-space: pre-wrap;">{{ ! empty($confirmRow['objection_note']) ? 'Keberatan: '.$confirmRow['objection_note'] : '' }}</div>
                                                                            <div class="confirmation-objection-form mt-2 d-none">
                                                                                <textarea class="form-control form-control-sm confirmation-objection-input"
                                                                                    data-activity-id="{{ $activity->activity_id }}"
                                                                                    rows="2"
                                                                                    placeholder="Tulis alasan keberatan atau revisi yang diminta...">{{ $confirmRow['objection_note'] ?? '' }}</textarea>
                                                                                <div class="d-flex justify-content-end gap-1 mt-1">
                                                                                    <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2 btn-cancel-objection" data-activity-id="{{ $activity->activity_id }}">Batal</button>
                                                                                    <button type="button" class="btn btn-danger btn-sm py-0 px-2 btn-submit-objection" data-activity-id="{{ $activity->activity_id }}">Kirim Keberatan</button>
                                                                                </div>
                                                                            </div>
                                                                        </td>
                                                                    @endif
                                                                </tr>
                                                                @php $activityCounter++; @endphp
                                                            @endforeach
                                                        @endforeach
                                                        @if ($activityCounter === 1)
                                                            <tr>
                                                                <td colspan="{{ 8 + ($showAuditeeAnswers ? 1 : 0) + ($isConfirmationMode ? 1 : 0) + ($isSelfAssessmentMode ? 2 : 0) }}" class="text-center text-muted py-4">
                                                                    <i class="fas fa-info-circle me-2"></i>
                                                                    No practices with Level {{ $level }} activities
                                                                    found for assessment.
                                                                </td>
                                                            </tr>
                                                        @endif
                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>
                                    </div>
                                @endif
                            @endfor
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        {{-- No Results Message --}}
        <div id="no-results" class="text-center py-5" style="display: none;">
            <div class="card shadow-sm">
                <div class="card-body py-5">
                    <i class="fas fa-search text-muted mb-3" style="font-size: 3rem;"></i>
                    <h5 class="text-muted">No objectives found</h5>
                    <p class="text-muted">Try selecting a different domain filter.</p>
                </div>
            </div>
        </div>
    </div>

    <!-- Evidence modal -->
    @if ($canManageAssessment)
    <div class="modal fade" id="evidenceModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-xl">
            <div class="modal-content">
                <div class="modal-header">
                    <div>
                        <h5 class="modal-title mb-0">
                            Pilih Evidence
                            <span class="text-muted small fw-normal ms-2" id="evidence-modal-context-badge" style="display: none;"></span>
                        </h5>
                        <div class="small text-muted">Menampilkan evidence assessment ini &amp; daftar Evidence Company.</div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="border rounded-3 p-3 mb-3 bg-light">
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                            <span class="fw-semibold small text-dark">
                                Belum ada dokumen di daftar? Tambahkan evidence baru di sini
                            </span>
                            <div class="d-flex gap-2 flex-wrap">
                                <button type="button" class="btn btn-sm btn-outline-secondary" id="evidence-modal-open-suggest">
                                    Saran Multi-GAMO
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="collapse" data-bs-target="#selfAssessQuickEvidenceCollapse">
                                    Tambah Evidence Baru
                                </button>
                            </div>
                        </div>
                        <div class="collapse mt-3" id="selfAssessQuickEvidenceCollapse">
                            <div class="row g-2 align-items-end">
                                <div class="col-md-4">
                                    <label for="sa_new_evidence_title" class="form-label small mb-1">Judul Dokumen *</label>
                                    <input type="text" id="sa_new_evidence_title" class="form-control form-control-sm" placeholder="Contoh: SOP Tata Kelola TI">
                                </div>
                                <div class="col-md-2">
                                    <label for="sa_new_evidence_no" class="form-label small mb-1">No. Dokumen</label>
                                    <input type="text" id="sa_new_evidence_no" class="form-control form-control-sm" placeholder="SOP-01">
                                </div>
                                <div class="col-md-2">
                                    <label for="sa_new_evidence_grup" class="form-label small mb-1">Grup</label>
                                    <select id="sa_new_evidence_grup" class="form-select form-select-sm">
                                        <option value="">Pilih</option>
                                        <option value="EDM">EDM</option>
                                        <option value="APO">APO</option>
                                        <option value="BAI">BAI</option>
                                        <option value="DSS">DSS</option>
                                        <option value="MEA">MEA</option>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label for="sa_new_evidence_link" class="form-label small mb-1">Link Dokumen</label>
                                    <input type="text" id="sa_new_evidence_link" class="form-control form-control-sm" placeholder="https://...">
                                </div>
                                <div class="col-md-1 d-grid">
                                    <button type="button" id="sa_new_evidence_save_btn" class="btn btn-primary btn-sm">Simpan</button>
                                </div>
                                <div class="col-md-7">
                                    <input type="text" id="sa_new_evidence_summary" class="form-control form-control-sm" placeholder="Deskripsi singkat dokumen (opsional, membantu saran GAMO)...">
                                </div>
                                <div class="col-md-5 d-flex align-items-center">
                                    <div class="form-check mb-0">
                                        <input class="form-check-input" type="checkbox" id="sa_new_evidence_company_master" checked>
                                        <label class="form-check-label small" for="sa_new_evidence_company_master">
                                            Simpan juga ke Evidence Company (lintas assessment)
                                        </label>
                                    </div>
                                </div>
                            </div>
                            <div id="sa_new_evidence_suggest_preview" class="small mt-2"></div>
                            <div id="sa_new_evidence_feedback" class="small mt-2" role="status" aria-live="polite"></div>
                        </div>
                    </div>

                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                        <div class="d-flex flex-wrap align-items-center gap-3">
                            <div class="form-check form-switch mb-0">
                                <input class="form-check-input" type="checkbox" role="switch" id="evidence-modal-filter-gamo">
                                <label class="form-check-label small fw-semibold" for="evidence-modal-filter-gamo">
                                    Hanya yang relevan untuk <span id="evidence-modal-filter-gamo-code">GAMO ini</span>
                                </label>
                            </div>
                            <select class="form-select form-select-sm" id="evidence-modal-source-filter" style="width: auto;">
                                <option value="all">Semua Sumber</option>
                                <option value="company">Evidence Company</option>
                                <option value="assessment">Assessment Ini</option>
                            </select>
                        </div>
                        <span class="small text-muted" id="evidence-modal-selected-count">0 evidence dicentang</span>
                    </div>

                    <div class="table-responsive" style="max-height: 400px; overflow-y: auto;">
                        <table class="table table-sm table-bordered table-hover mb-0" id="evidence-modal-table">
                            <thead>
                                <tr>
                                    <th style="width: 60px;">Pilih</th>
                                    <th class="text-center" style="width: 50px;">No</th>
                                    <th style="min-width: 240px;">Judul Dokumen</th>
                                    <th>No. Dokumen</th>
                                    <th class="text-center">Grup</th>
                                    <th>Tipe</th>
                                    <th class="text-center" style="width: 110px;">Tahun Terbit</th>
                                    <th class="text-center" style="width: 130px;">Tahun Kadaluarsa</th>
                                    <th>Pemilik</th>
                                    <th>Pengesahan</th>
                                    <th class="text-center">Klasifikasi</th>
                                    <th>Ringkasan</th>
                                    <th class="text-center" style="width: 90px;">Saran GAMO</th>
                                </tr>
                                <tr class="table-light">
                                    <th></th>
                                    <th></th>
                                    <th><input type="text" class="form-control form-control-sm"
                                            placeholder="Cari judul" data-filter-field="judul_dokumen"></th>
                                    <th><input type="text" class="form-control form-control-sm"
                                            placeholder="Cari no dok" data-filter-field="no_dokumen"></th>
                                    <th><input type="text" class="form-control form-control-sm"
                                            placeholder="Cari grup" data-filter-field="grup"></th>
                                    <th><input type="text" class="form-control form-control-sm"
                                            placeholder="Cari tipe" data-filter-field="tipe"></th>
                                    <th><input type="text" class="form-control form-control-sm"
                                            placeholder="Cari terbit" data-filter-field="tahun_terbit"></th>
                                    <th><input type="text" class="form-control form-control-sm"
                                            placeholder="Cari kadaluarsa" data-filter-field="tahun_kadaluarsa"></th>
                                    <th><input type="text" class="form-control form-control-sm"
                                            placeholder="Cari pemilik" data-filter-field="pemilik_dokumen"></th>
                                    <th><input type="text" class="form-control form-control-sm"
                                            placeholder="Cari pengesahan" data-filter-field="pengesahan"></th>
                                    <th><input type="text" class="form-control form-control-sm"
                                            placeholder="Cari klasifikasi" data-filter-field="klasifikasi"></th>
                                    <th><input type="text" class="form-control form-control-sm"
                                            placeholder="Cari ringkasan" data-filter-field="summary"></th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody id="evidence-modal-table-body"></tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer justify-content-between">
                    <div class="d-flex align-items-center gap-3">
                        <span id="evidence-modal-page-info" class="text-muted small">page 1 of 1</span>
                        <div class="btn-group btn-group-sm">
                            <button type="button" class="btn btn-outline-secondary" id="evidence-modal-prev">
                                <i class="fas fa-chevron-left"></i>
                            </button>
                            <button type="button" class="btn btn-outline-secondary" id="evidence-modal-next">
                                <i class="fas fa-chevron-right"></i>
                            </button>
                        </div>
                    </div>
                    <div>
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Tutup</button>
                        <button type="button" class="btn btn-primary" id="evidence-modal-apply">Gunakan
                            Evidence</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Upload / Input Evidence & Suggest Multi-GAMO Modal -->
    <div class="modal fade" id="suggestEvidenceModal" tabindex="-1" aria-labelledby="suggestEvidenceModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-xl">
            <div class="modal-content">
                <div class="modal-header">
                    <div>
                        <h5 class="modal-title mb-0" id="suggestEvidenceModalLabel">
                            Input Evidence &amp; Saran GAMO
                        </h5>
                        <div class="small text-muted">Input satu evidence atau pilih dari daftar untuk melihat saran GAMO &amp; activity yang relevan.</div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <ul class="nav nav-tabs mb-3" id="suggestEvidenceTabs" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link active fw-semibold" id="suggest-tab-new-btn" data-bs-toggle="tab" data-bs-target="#suggest-tab-new" type="button" role="tab">
                                Input Evidence Baru
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link fw-semibold" id="suggest-tab-existing-btn" data-bs-toggle="tab" data-bs-target="#suggest-tab-existing" type="button" role="tab">
                                Pilih dari Daftar / Evidence Company
                            </button>
                        </li>
                    </ul>

                    <div class="tab-content mb-3">
                        <div class="tab-pane fade show active" id="suggest-tab-new" role="tabpanel">
                            <div class="card border bg-light">
                                <div class="card-body">
                                    <div class="row g-2">
                                        <div class="col-md-5">
                                            <label for="suggest_new_judul" class="form-label small fw-semibold mb-1">Judul Dokumen *</label>
                                            <input type="text" id="suggest_new_judul" class="form-control form-control-sm" placeholder="Contoh: Risk Register TI / SOP Penanganan Insiden">
                                        </div>
                                        <div class="col-md-4">
                                            <label for="suggest_new_link" class="form-label small fw-semibold mb-1">Link Dokumen (URL)</label>
                                            <input type="text" id="suggest_new_link" class="form-control form-control-sm" placeholder="https://drive.google.com/... atau SharePoint">
                                        </div>
                                        <div class="col-md-3">
                                            <label for="suggest_new_no" class="form-label small fw-semibold mb-1">No. Dokumen</label>
                                            <input type="text" id="suggest_new_no" class="form-control form-control-sm" placeholder="SOP-01 / SK-001">
                                        </div>
                                        <div class="col-md-6">
                                            <label for="suggest_new_summary" class="form-label small fw-semibold mb-1">Deskripsi / Ringkasan</label>
                                            <input type="text" id="suggest_new_summary" class="form-control form-control-sm" placeholder="Ringkasan singkat dokumen untuk meningkatkan akurasi saran GAMO">
                                        </div>
                                        <div class="col-6 col-md-2">
                                            <label for="suggest_new_tipe" class="form-label small fw-semibold mb-1">Tipe</label>
                                            <select id="suggest_new_tipe" class="form-select form-select-sm">
                                                <option value="">Pilih...</option>
                                                <option value="Design">Design</option>
                                                <option value="Implementation">Implementation</option>
                                            </select>
                                        </div>
                                        <div class="col-6 col-md-2">
                                            <label for="suggest_new_tahun" class="form-label small fw-semibold mb-1">Tahun Terbit</label>
                                            <input type="number" id="suggest_new_tahun" class="form-control form-control-sm" min="1900" max="2099" placeholder="{{ date('Y') }}">
                                        </div>
                                        <div class="col-md-2 d-flex align-items-end">
                                            <button type="button" class="btn btn-primary btn-sm w-100" id="suggestModalAnalyzeBtn">
                                                Cari Saran GAMO
                                            </button>
                                        </div>
                                        <div class="col-12 mt-2">
                                            <div class="form-check mb-0">
                                                <input class="form-check-input" type="checkbox" id="suggest_new_company_master" checked>
                                                <label class="form-check-label small" for="suggest_new_company_master">
                                                    Simpan ke <strong>Evidence Company</strong> agar otomatis muncul di seluruh assessment perusahaan ini
                                                </label>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="tab-pane fade" id="suggest-tab-existing" role="tabpanel">
                            <div class="card border bg-light">
                                <div class="card-body">
                                    <div class="row g-2 align-items-center mb-2">
                                        <div class="col-md-8">
                                            <input type="search" id="suggestExistingSearch" class="form-control form-control-sm" placeholder="Cari evidence dari Evidence Company atau Assessment ini...">
                                        </div>
                                        <div class="col-md-4 text-md-end small text-muted" id="suggestSelectedExistingLabel">
                                            Pilih salah satu dokumen di bawah untuk dianalisis
                                        </div>
                                    </div>
                                    <div id="suggestExistingList" class="list-group" style="max-height: 185px; overflow-y: auto;"></div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div id="suggestModalFeedback" class="small mb-2" role="status" aria-live="polite"></div>
                    <div id="suggestModalOutOfScopeHints" class="mb-2"></div>
                    <div id="suggestModalResults" class="d-flex flex-column gap-3">
                        <div class="text-center py-4 text-muted border rounded bg-light small">
                            Masukkan judul atau link dokumen, atau pilih dokumen yang ada untuk melihat saran GAMO &amp; Activity.
                        </div>
                    </div>

                    <div class="mt-3 border rounded p-3 bg-light" id="suggestManualScopeWrapper">
                        <a class="small fw-semibold text-dark text-decoration-none d-flex justify-content-between align-items-center" data-bs-toggle="collapse" href="#suggestManualScopeCollapse" role="button" aria-expanded="false">
                            <span>Tambah Manual dari GAMO Lain di Scope/Penugasan Ini</span>
                            <span class="small text-muted">Pilih</span>
                        </a>
                        <div class="collapse mt-2" id="suggestManualScopeCollapse">
                            <div class="row g-2 align-items-center mb-2">
                                <div class="col-md-6">
                                    <select id="suggestManualObjectiveSelect" class="form-select form-select-sm"></select>
                                </div>
                                <div class="col-md-6 text-md-end">
                                    <button type="button" class="btn btn-sm btn-outline-primary" id="suggestManualAddGamoBtn">
                                        Tampilkan Activity GAMO Ini
                                    </button>
                                </div>
                            </div>
                            <div id="suggestManualObjectiveActivities"></div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer justify-content-between">
                    <div>
                        <span class="small fw-semibold text-muted" id="suggestApplyCountBadge">0 activity dipilih</span>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Tutup</button>
                        <button type="button" class="btn btn-outline-primary" id="suggestApplyOnlyBtn">
                            Terapkan ke Form
                        </button>
                        <button type="button" class="btn btn-primary" id="suggestApplyAndSaveBtn">
                            Simpan &amp; Terapkan Sekarang
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    @endif

    <div class="sticky-action-group">
        @if ($canManageAssessment)
            @if ($isSelfAssessmentMode)
                <button type="button" class="sticky-action-btn btn btn-primary" id="save-assessment"
                    title="Simpan Draft Self-Assessment">
                    <i class="fas fa-save me-2"></i>Simpan Draft
                </button>
                <button type="button" class="sticky-action-btn btn btn-success" id="submit-self-assessment"
                    title="Kirim Self-Assessment ke Assessor">
                    <i class="fas fa-paper-plane me-2"></i>Kirim ke Assessor
                </button>
            @else
                <button type="button" class="sticky-action-btn btn btn-primary" id="save-assessment"
                    title="Save Assessment">
                    <i class="fas fa-save me-2"></i>Save
                </button>
                <button type="button" class="sticky-action-btn btn btn-success" id="btn-finish-assessment"
                    style="display: none;" title="Finish Assessment">
                    <i class="fas fa-check-circle me-2"></i>Finish
                </button>
                <button type="button" class="sticky-action-btn btn btn-warning" id="btn-unlock-assessment"
                    style="display: none;" title="Edit Assessment">
                    <i class="fas fa-edit me-2"></i>Edit
                </button>
            @endif
        @endif
        <a href="{{ $backToAssessmentListUrl ?? route('assessment.index') }}" class="sticky-action-btn btn btn-light" title="Back to List">
            <i class="fas fa-arrow-left me-2"></i>Back
        </a>
        <button type="button" class="sticky-action-btn btn btn-light" id="back-to-top-btn" title="Back to Top">
            <i class="fas fa-arrow-up me-2"></i>Top
        </button>
        <a href="{{ url('/') }}" class="sticky-action-btn btn btn-light" title="Go to Home">
            <i class="fas fa-home me-2"></i>Home
        </a>
    </div>

    @if ($showAuditeeAnswers)
        <div class="modal fade" id="auditeeApplyConfirmModal" tabindex="-1" aria-labelledby="auditeeApplyConfirmTitle" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content border-0 shadow">
                    <div class="modal-header bg-light border-bottom">
                        <h5 class="modal-title fw-bold text-dark mb-0" id="auditeeApplyConfirmTitle">Konfirmasi Pakai Jawaban Auditee</h5>
                        <button type="button" class="btn-close" id="auditeeApplyCloseBtn" aria-label="Tutup"></button>
                    </div>
                    <div class="modal-body">
                        <p class="mb-2 text-dark small" id="auditeeApplyConfirmPrompt">Yakin mau pakai evidence dan rating ini?</p>
                        <div class="p-2 rounded bg-light border small text-dark d-none" id="auditeeApplyConfirmSummary"></div>
                    </div>
                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-outline-secondary btn-sm px-3" id="auditeeApplyCancelBtn">Batal</button>
                        <button type="button" class="btn btn-primary btn-sm px-3" id="auditeeApplyConfirmBtn">Ya, Pakai</button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    @include('assessment.partials.evidence-detail-modal')

    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script>
        // Server-provided manage flag to control editable UI state
        window.CAN_MANAGE_ASSESSMENT = {{ $canManageAssessment ? 'true' : 'false' }};
        window.IS_SELF_ASSESSMENT_MODE = {{ $isSelfAssessmentMode ? 'true' : 'false' }};
        window.SELF_ASSIGNMENT_SUBMITTED = {{ ! empty($selfAssignment) && $selfAssignment->status === \App\Models\SelfAssessmentAssignment::STATUS_SUBMITTED ? 'true' : 'false' }};
        window.IS_CONFIRMATION_MODE = {{ $isConfirmationMode ? 'true' : 'false' }};
        window.HAS_AUDITEE_ANSWERS = {{ $showAuditeeAnswers ? 'true' : 'false' }};
        window.AUDITEE_GAMO_SCORES = @json($showAuditeeAnswers ? ($auditeeBoard['gamo_scores'] ?? []) : []);
        window.ASSESSOR_GAMO_SCORES = @json($isSelfAssessmentMode ? ($assessorGamoScores ?? []) : []);
        window.OTHER_AUDITEE_SUMMARY_ROWS = @json($isSelfAssessmentMode ? ($otherAuditeeSummaryRows ?? []) : []);
        window.ASSESSMENT_SAVE_URL = @json($assessmentSaveUrl ?? route('assessment.save', $evalId));
        window.ASSESSMENT_LOAD_URL = @json($assessmentLoadUrl ?? route('assessment.load', $evalId));
        window.SELF_ASSESSMENT_SUBMIT_URL = @json($selfAssessmentSubmitUrl ?? null);
        window.CONFIRMATION_CONFIRM_URL = @json($confirmationConfirmUrl ?? null);
        window.CONFIRMATION_CONFIRM_ALL_URL = @json($confirmationConfirmAllUrl ?? null);
        window.CONFIRMATION_OBJECT_URL = @json($confirmationObjectUrl ?? null);
        window.SELF_ASSESSMENT_EVIDENCE_STORE_URL = @json($selfAssessmentEvidenceStoreUrl ?? null);
        window.ASSESSMENT_EVIDENCE_STORE_URL = @json($assessmentEvidenceStoreUrl ?? route('assessment.evidence.store', $evalId));
        window.EVIDENCE_SUGGEST_URL = @json($evidenceSuggestUrl ?? route('assessment.evidence.suggest-gamo', $evalId));
        window.ACTIVE_SCOPE_ID = @json($activeScope?->id);
        // Selected domains (GAMO) provided by server — used by the Scope tab
        window.SELECTED_DOMAINS = {!! json_encode($selectedDomains ?? []) !!};
        // Server-provided evidences
        window.SERVER_EVIDENCES = {!! json_encode($evidences ?? []) !!};
        // Target capability map keyed by GAMO (only when assessment year matches Target Capability year)
        window.TARGET_CAPABILITY_MAP = {!! json_encode($targetCapabilityMap ?? []) !!};
        const spiderDiagramClientName = @json($evaluation->organization->organization_name ?? 'N/A');

        // Export spider web diagram as PNG (white background, includes maturity score)
        document.addEventListener('click', (e) => {
            const btn = e.target.closest('#btn-export-diagram-png');
            if (!btn) return;

            const source = document.getElementById('diagramRadarChart');
            if (!source) return;

            const scoreEl = document.getElementById('diagram-maturity-value');
            const scoreLabelEl = document.getElementById('diagram-maturity-label');
            const auditeeBlock = document.getElementById('diagram-auditee-maturity-block');
            const auditeeScoreEl = document.getElementById('diagram-auditee-maturity-value');
            const score = scoreEl ? scoreEl.textContent.trim() : '';
            const auditeeScore = (auditeeBlock && !auditeeBlock.classList.contains('d-none') && auditeeScoreEl)
                ? auditeeScoreEl.textContent.trim()
                : '';
            const scale = source.width / (source.clientWidth || source.width);
            const footer = (score || auditeeScore) ? Math.round(115 * scale) : 0;

            const out = document.createElement('canvas');
            out.width = source.width;
            out.height = source.height + footer;
            const c = out.getContext('2d');
            c.fillStyle = '#ffffff';
            c.fillRect(0, 0, out.width, out.height);
            c.drawImage(source, 0, 0);

            if (score && auditeeScore) {
                c.textAlign = 'center';
                c.fillStyle = '#6c757d';
                c.font = `${16 * scale}px Arial, sans-serif`;
                c.fillText(scoreLabelEl ? scoreLabelEl.textContent.trim() : 'I&T Maturity Score (Assessor)', out.width * 0.34, source.height + 30 * scale);
                c.fillStyle = '#2563eb';
                c.font = `bold ${44 * scale}px Arial, sans-serif`;
                c.fillText(score, out.width * 0.34, source.height + 86 * scale);

                c.fillStyle = '#6c757d';
                c.font = `${16 * scale}px Arial, sans-serif`;
                c.fillText('I&T Maturity Self-Assessment (Tertinggi)', out.width * 0.66, source.height + 30 * scale);
                c.fillStyle = '#7c3aed';
                c.font = `bold ${44 * scale}px Arial, sans-serif`;
                c.fillText(auditeeScore, out.width * 0.66, source.height + 86 * scale);
            } else if (score) {
                c.textAlign = 'center';
                c.fillStyle = '#6c757d';
                c.font = `${18 * scale}px Arial, sans-serif`;
                c.fillText('I&T Maturity Score', out.width / 2, source.height + 30 * scale);
                c.fillStyle = '#2563eb';
                c.font = `bold ${48 * scale}px Arial, sans-serif`;
                c.fillText(score, out.width / 2, source.height + 90 * scale);
            }

            const link = document.createElement('a');
            const safeName = String(spiderDiagramClientName).replace(/[^\w-]+/g, '_');
            link.download = `spider-web-diagram-${safeName}.png`;
            link.href = out.toDataURL('image/png');
            link.click();
        });
        class COBITAssessmentManager {
            constructor(evalId, status = 'draft', canManageAssessment = false) {
                this.assessmentData = {};
                this.levelScores = {};
                this.currentEvalId = evalId;
                this.status = status;
                this.canManageAssessment = (canManageAssessment === true || canManageAssessment === 'true');
                this.evidenceLibrary = new Set();
                this.diagramChartInstance = null;
                this.mergeRecapAuditeeHighest = false;
                this.showAuditeeInDiagram = true;
                this.objectiveCapabilityLevels = {};
                this.activeDomainFilter = 'all';
                this.activeObjectiveFilter = 'all';
                this.domainChartContainer = null;
                this.domainChartWrapper = null;
                this.domainOverviewToggle = null;
                this.domainChartCollapsed = true;
                this.domainChartHasData = false;
                this.domainChartRows = null;
                this.domainChartTitle = null;
                this.domainChartPill = null;
                this.objectiveFilterWrapper = null;
                this.objectiveFilterTabs = null;
                this.gamoTrackerSummary = null;
                this.domainObjectiveMap = {};
                this.allObjectiveItems = [];
                this.objectiveLevelsMeta = {};
                this.objectiveProgressMap = {};
                this.objectiveCards = [];
                this.targetCapabilityMap = window.TARGET_CAPABILITY_MAP || {};
                this.cache = {
                    elements: new Map(),
                    data: new Map()
                };
                this.elementCache = {
                    ratingSelects: new Map(),
                    evidenceInputs: new Map(),
                    noteInputs: new Map()
                };
                this.evidenceModalTableBody = null;
                this.evidenceModalFilterInputs = [];
                this.evidenceModalFilters = {};
                this.currentEvidenceModalExistingValues = [];
                this.evidenceModalData = Array.isArray(window.SERVER_EVIDENCES) ? window.SERVER_EVIDENCES : [];
                this.objectiveDisplayMetrics = {};
                this.assessmentLoaded = false;
                this.isSaving = false;
                this.lastSavedSnapshot = null;
                this.autosaveTimerId = null;

                // Modal Pagination
                this.evidenceModalPagination = {
                    currentPage: 1,
                    itemsPerPage: 50
                };

                // Configuration Variables
                this.config = {
                    levelColors: {
                        0: '#dc3545', // Red
                        1: '#f97316', // Orange
                        2: '#facc15', // Yellow
                        3: '#86efac', // Light Green
                        4: '#15803d', // Green
                        5: '#0f6ad9' // Blue
                    },
                    levelTextColors: {
                        0: '#fff',
                        1: '#fff',
                        2: '#7a5d07',
                        3: '#065f46',
                        4: '#fff',
                        5: '#fff'
                    },
                    domainOrder: ['EDM', 'APO', 'BAI', 'DSS', 'MEA'],
                    domainNames: {
                        'EDM': 'Evaluate, Direct, and Monitor',
                        'APO': 'Align, Plan, and Organize',
                        'BAI': 'Build, Acquire, and Implement',
                        'DSS': 'Deliver, Service, and Support',
                        'MEA': 'Monitor, Evaluate, and Assess'
                    },
                    ratingMap: {
                        'N': 0,
                        'P': 1 / 3,
                        'L': 2 / 3,
                        'F': 1
                    },
                    scoreThresholds: {
                        partial: 0.15,
                        largely: 0.50,
                        fully: 0.85
                    },
                    badgeClasses: ['badge-level-0', 'badge-level-1', 'badge-level-2', 'badge-level-3',
                        'badge-level-4', 'badge-level-5'
                    ],
                    allObjectives: [
                        'EDM01', 'EDM02', 'EDM03', 'EDM04', 'EDM05',
                        'APO01', 'APO02', 'APO03', 'APO04', 'APO05', 'APO06', 'APO07', 'APO08', 'APO09',
                        'APO10', 'APO11', 'APO12', 'APO13', 'APO14',
                        'BAI01', 'BAI02', 'BAI03', 'BAI04', 'BAI05', 'BAI06', 'BAI07', 'BAI08', 'BAI09',
                        'BAI10', 'BAI11',
                        'DSS01', 'DSS02', 'DSS03', 'DSS04', 'DSS05', 'DSS06',
                        'MEA01', 'MEA02', 'MEA03', 'MEA04'
                    ],
                    maxCaps: [
                        4, 5, 4, 4, 4, 5, 4, 5, 4, 5, 5, 4, 5, 4, 5, 5, 5, 5, 5, 5,
                        4, 4, 5, 5, 4, 5, 5, 5, 5, 4, 5, 5, 5, 5, 4, 5, 5, 5, 5, 4
                    ]
                };

                this.currentSessionSelectedEvidence = new Set();

                this.init();
            }

            init() {
                if (!this.canManageAssessment) this.lockInterface();
                this.cacheLoadingElements();
                this.buildElementCache();
                this.initializeEvidenceLibrary();
                this.showLoading('Initializing assessment...', 0);
                this.setupEvidenceModal();
                this.setupSuggestEvidenceModal();

                setTimeout(() => {
                    this.cacheDomainChartElements();
                    this.updateLoadingProgress('Loading components...', 10);

                    this.cacheObjectiveFilterElements();
                    this.updateLoadingProgress('Building domain map...', 20);

                    this.buildDomainObjectiveMap();
                    this.updateLoadingProgress('Setting up filters...', 30);

                    this.setupDomainFiltering();
                    this.updateLoadingProgress('Setting up assessment...', 40);

                    this.setupAssessmentToggles();
                    this.setupReferenceColumnToggles();
                    this.setupColumnResizers();
                    this.updateLoadingProgress('Setting up activity rating...', 50);

                    this.setupActivityRating();
                    this.setupRecapComparisonToggles();
                    if (window.IS_SELF_ASSESSMENT_MODE) {
                        this.setupColumnSwitchToggle('toggle-auditor-column', 'auditor');
                    }
                    if (document.getElementById('auditee-board')) {
                        this.setupAuditeeBoardControls();
                    }
                    if (window.HAS_AUDITEE_ANSWERS) {
                        this.setupAuditeeAnswers();
                    }
                    if (window.IS_CONFIRMATION_MODE) {
                        this.setupConfirmationActions();
                    }
                    this.updateLoadingProgress('Initializing states...', 60);

                    this.initializeDefaultStates();
                    this.updateLoadingProgress('Setting up buttons...', 70);

                    this.setupFinishUnlockButtons();
                    this.checkInitialStatus();
                    this.setupSaveLoadButtons();
                    this.setupAutosave();
                    this.setupExcelExport();
                    this.setupDomainOverviewAccordion();
                    this.setupPracticeSummaryAccordions();
                    this.setupBackToTopButton();
                    this.setupEvidenceListener();
                    this.updateLoadingProgress('Loading assessment data...', 80);

                    this.loadAssessment();
                    this.updateLoadingProgress('Finalizing...', 90);

                    this.refreshEvidenceDropdowns();
                    this.updateLoadingProgress('Complete!', 100);

                    setTimeout(() => this.hideLoading(), 500);
                }, 100);
            }

            initializeEvidenceLibrary() {
                this.evidenceLibrary = new Set();
                if (window.SERVER_EVIDENCES && Array.isArray(window.SERVER_EVIDENCES)) {
                    window.SERVER_EVIDENCES.forEach(ev => {
                        let label = ev.judul_dokumen || '';
                        this.evidenceLibrary.add(label.trim());
                    });
                }
            }

            setupEvidenceModal() {
                this.evidenceModalEl = document.getElementById('evidenceModal');
                this.evidenceModalTableBody = this.evidenceModalEl ? this.evidenceModalEl.querySelector(
                    '#evidence-modal-table-body') : null;
                this.evidenceModalFilterInputs = this.evidenceModalEl ? Array.from(this.evidenceModalEl
                    .querySelectorAll('#evidence-modal-table thead input[data-filter-field]')) : [];
                this.evidenceModalApplyBtn = document.getElementById('evidence-modal-apply');
                this.evidenceModalFilterGamoToggle = document.getElementById('evidence-modal-filter-gamo');
                this.evidenceModalSourceFilter = document.getElementById('evidence-modal-source-filter');
                this.evidenceModalContextBadge = document.getElementById('evidence-modal-context-badge');
                this.evidenceModalFilterGamoCode = document.getElementById('evidence-modal-filter-gamo-code');
                this.evidenceModalSelectedCountEl = document.getElementById('evidence-modal-selected-count');

                // Pagination Elements
                this.evidenceModalPrevBtn = document.getElementById('evidence-modal-prev');
                this.evidenceModalNextBtn = document.getElementById('evidence-modal-next');
                this.evidenceModalPageInfo = document.getElementById('evidence-modal-page-info');

                if (this.evidenceModalEl && window.bootstrap) {
                    this.evidenceModalInstance = bootstrap.Modal.getOrCreateInstance(this.evidenceModalEl);
                }

                if (this.evidenceModalApplyBtn) {
                    this.evidenceModalApplyBtn.addEventListener('click', () => this.applyEvidenceModalSelection());
                }

                if (this.evidenceModalPrevBtn) {
                    this.evidenceModalPrevBtn.addEventListener('click', () => this.changeEvidenceModalPage(-1));
                }

                if (this.evidenceModalNextBtn) {
                    this.evidenceModalNextBtn.addEventListener('click', () => this.changeEvidenceModalPage(1));
                }

                this.evidenceModalFilterGamoToggle?.addEventListener('change', () => {
                    this.evidenceModalPagination.currentPage = 1;
                    this.renderEvidenceModalRows();
                });

                this.evidenceModalSourceFilter?.addEventListener('change', () => {
                    this.evidenceModalPagination.currentPage = 1;
                    this.renderEvidenceModalRows();
                });

                document.getElementById('evidence-modal-open-suggest')?.addEventListener('click', () => {
                    const draftTitle = document.getElementById('sa_new_evidence_title')?.value.trim() || '';
                    const draftNo = document.getElementById('sa_new_evidence_no')?.value.trim() || '';
                    const draftLink = document.getElementById('sa_new_evidence_link')?.value.trim() || '';
                    const draftSummary = document.getElementById('sa_new_evidence_summary')?.value.trim() || '';

                    this.evidenceModalInstance?.hide();
                    this.openSuggestEvidenceModal({
                        mode: 'new',
                        draft: {
                            judul_dokumen: draftTitle,
                            no_dokumen: draftNo,
                            link: draftLink,
                            summary: draftSummary
                        }
                    });
                });

                this.bindEvidenceModalFilters();

                if (this.canManageAssessment) {
                    this.bindSelfAssessmentQuickEvidence();
                }
            }

            bindSelfAssessmentQuickEvidence() {
                const saveBtn = document.getElementById('sa_new_evidence_save_btn');
                const titleInput = document.getElementById('sa_new_evidence_title');
                const noInput = document.getElementById('sa_new_evidence_no');
                const grupSelect = document.getElementById('sa_new_evidence_grup');
                const linkInput = document.getElementById('sa_new_evidence_link');
                const summaryInput = document.getElementById('sa_new_evidence_summary');
                const companyMasterCheckbox = document.getElementById('sa_new_evidence_company_master');
                const suggestPreviewEl = document.getElementById('sa_new_evidence_suggest_preview');
                const feedbackEl = document.getElementById('sa_new_evidence_feedback');

                if (!saveBtn || !titleInput) return;

                let quickSuggestTimer = null;
                const runQuickPreviewSuggest = async () => {
                    if (!suggestPreviewEl || !window.EVIDENCE_SUGGEST_URL) return;
                    const judul = titleInput.value.trim();
                    const summary = summaryInput?.value.trim() || '';
                    const link = linkInput?.value.trim() || '';
                    if (!judul && !summary && !link) {
                        suggestPreviewEl.innerHTML = '';
                        return;
                    }
                    try {
                        const res = await fetch(window.EVIDENCE_SUGGEST_URL, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                            },
                            body: JSON.stringify({
                                mode: window.IS_SELF_ASSESSMENT_MODE ? 'self_assessment' : 'official',
                                scope_id: window.ACTIVE_SCOPE_ID || null,
                                judul_dokumen: judul,
                                no_dokumen: noInput?.value.trim() || '',
                                summary,
                                link,
                                grup: grupSelect?.value || ''
                            })
                        });
                        const json = await res.json();
                        const items = json?.data?.suggestions || [];
                        if (!items.length) {
                            suggestPreviewEl.innerHTML = '';
                            return;
                        }
                        if (grupSelect && !grupSelect.value && items[0]?.domain) {
                            grupSelect.value = items[0].domain;
                        }
                        suggestPreviewEl.innerHTML = `<span class="text-muted me-1">Saran GAMO:</span>` + items.slice(0, 4).map((s) =>
                            `<span class="badge bg-light text-dark border me-1">${this.escapeHtml(s.objective_id)} (${s.score}%)</span>`
                        ).join('') + ` <button type="button" class="btn btn-link btn-sm p-0 ms-2 text-decoration-none" id="sa_quick_apply_multi_link">Terapkan ke semua GAMO disarankan</button>`;

                        document.getElementById('sa_quick_apply_multi_link')?.addEventListener('click', () => {
                            this.evidenceModalInstance?.hide();
                            this.openSuggestEvidenceModal({
                                mode: 'new',
                                draft: {
                                    judul_dokumen: titleInput.value.trim(),
                                    no_dokumen: noInput?.value.trim() || '',
                                    link: linkInput?.value.trim() || '',
                                    summary: summaryInput?.value.trim() || ''
                                }
                            });
                        });
                    } catch (_) {}
                };

                [titleInput, summaryInput, linkInput, noInput].forEach((el) => {
                    el?.addEventListener('input', () => {
                        clearTimeout(quickSuggestTimer);
                        quickSuggestTimer = setTimeout(runQuickPreviewSuggest, 450);
                    });
                });

                saveBtn.addEventListener('click', async () => {
                    const title = titleInput.value.trim();
                    if (!title) {
                        feedbackEl.className = 'small mt-2 text-danger';
                        feedbackEl.textContent = 'Judul dokumen wajib diisi.';
                        titleInput.focus();
                        return;
                    }

                    const storeEndpoint = window.IS_SELF_ASSESSMENT_MODE
                        ? window.SELF_ASSESSMENT_EVIDENCE_STORE_URL
                        : window.ASSESSMENT_EVIDENCE_STORE_URL;
                    if (!storeEndpoint) return;

                    saveBtn.disabled = true;
                    feedbackEl.className = 'small mt-2 text-muted';
                    feedbackEl.textContent = 'Menyimpan evidence...';

                    try {
                        const response = await fetch(storeEndpoint, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                            },
                            body: JSON.stringify({
                                judul_dokumen: title,
                                no_dokumen: noInput?.value.trim() || null,
                                grup: grupSelect?.value || null,
                                link: linkInput?.value.trim() || null,
                                summary: summaryInput?.value.trim() || null,
                                save_as_company_master: Boolean(companyMasterCheckbox?.checked)
                            })
                        });
                        const result = await response.json();
                        if (!response.ok || !result.success || !result.data) {
                            feedbackEl.className = 'small mt-2 text-danger';
                            feedbackEl.textContent = result.message || 'Gagal menambah evidence.';
                            return;
                        }

                        this.evidenceModalData.unshift(result.data);
                        this.evidenceYearMap = null;
                        this.addEvidenceToLibrary(result.data.judul_dokumen, { refresh: true });
                        if (this.currentSessionSelectedEvidence) {
                            this.currentSessionSelectedEvidence.add((result.data.judul_dokumen || '').trim());
                        }
                        this.evidenceModalPagination.currentPage = 1;
                        this.renderEvidenceModalRows();

                        titleInput.value = '';
                        if (noInput) noInput.value = '';
                        if (grupSelect) grupSelect.value = '';
                        if (linkInput) linkInput.value = '';
                        if (summaryInput) summaryInput.value = '';
                        if (suggestPreviewEl) suggestPreviewEl.innerHTML = '';
                        feedbackEl.className = 'small mt-2 text-success';
                        feedbackEl.innerHTML = `Evidence berhasil ditambahkan dan langsung dicentang. <button type="button" class="btn btn-link btn-sm p-0 ms-1 fw-semibold" id="sa_post_save_suggest_btn">Suggest &amp; terapkan ke GAMO lain &rarr;</button>`;
                        document.getElementById('sa_post_save_suggest_btn')?.addEventListener('click', () => {
                            this.evidenceModalInstance?.hide();
                            this.openSuggestEvidenceModal({
                                mode: 'existing',
                                evidence: result.data
                            });
                        });
                    } catch (err) {
                        feedbackEl.className = 'small mt-2 text-danger';
                        feedbackEl.textContent = 'Terjadi kesalahan jaringan saat menyimpan evidence.';
                    } finally {
                        saveBtn.disabled = false;
                    }
                });
            }

            bindEvidenceModalFilters() {
                this.evidenceModalFilterInputs.forEach((input) => {
                    const field = input.getAttribute('data-filter-field');
                    if (!field) return;
                    if (this.evidenceModalFilters[field]) {
                        input.value = this.evidenceModalFilters[field];
                    }
                    input.addEventListener('input', (event) => {
                        this.evidenceModalFilters[field] = event.target.value || '';
                        this.evidenceModalPagination.currentPage = 1; // Reset to page 1 on filter
                        this.renderEvidenceModalRows();
                    });
                });
            }

            doesEvidenceMatchObjective(item, objectiveId) {
                if (!item || !objectiveId) return false;
                const upperObj = String(objectiveId).toUpperCase();
                const refGamos = Array.isArray(item.reference_gamos) ? item.reference_gamos.map((g) => String(g).toUpperCase()) : [];
                if (refGamos.includes(upperObj)) return true;

                const domain = upperObj.replace(/\d+$/, '');
                const groups = String(item.grup || '').toUpperCase().split(',').map((g) => g.trim()).filter(Boolean);
                if (groups.includes(domain)) return true;

                const text = `${item.judul_dokumen || ''} ${item.summary || ''} ${item.no_dokumen || ''} ${item.link || ''}`.toUpperCase();
                return text.includes(upperObj);
            }

            getFilteredEvidenceModalList() {
                if (!Array.isArray(this.evidenceModalData) || !this.evidenceModalData.length) {
                    return [];
                }

                let list = this.evidenceModalData;

                const sourceFilter = this.evidenceModalSourceFilter?.value || 'all';
                if (sourceFilter !== 'all') {
                    list = list.filter((item) => (item.source_scope || (item.eval_id ? 'assessment' : 'company')) === sourceFilter);
                }

                if (this.evidenceModalFilterGamoToggle?.checked && this.currentEvidenceModalObjectiveId) {
                    list = list.filter((item) => this.doesEvidenceMatchObjective(item, this.currentEvidenceModalObjectiveId));
                }

                const filters = Object.entries(this.evidenceModalFilters || {}).filter(([, value]) => value && value
                    .toString().trim());
                if (filters.length) {
                    list = list.filter((item) => {
                        return filters.every(([field, value]) => {
                            const hay = [
                                item[field] ?? '',
                                field === 'judul_dokumen' ? (item.reference_gamos || []).join(' ') : ''
                            ].join(' ').toLowerCase();
                            return hay.includes(value.toLowerCase());
                        });
                    });
                }

                return list;
            }

            formatEvidenceLabel(item) {
                if (!item) return '';
                return (item.judul_dokumen || '').trim() || '-';
            }

            updateEvidenceModalSelectedCount() {
                if (this.evidenceModalSelectedCountEl) {
                    this.evidenceModalSelectedCountEl.textContent = `${this.currentSessionSelectedEvidence.size} evidence dicentang`;
                }
            }

            renderEvidenceModalRows() {
                if (!this.evidenceModalTableBody) return;
                this.evidenceModalTableBody.innerHTML = '';
                this.updateEvidenceModalSelectedCount();

                const list = this.getFilteredEvidenceModalList();

                // Calculate pagination
                const totalItems = list.length;
                const totalPages = Math.max(1, Math.ceil(totalItems / this.evidenceModalPagination.itemsPerPage));

                // Ensure current page is valid
                if (this.evidenceModalPagination.currentPage > totalPages) {
                    this.evidenceModalPagination.currentPage = totalPages;
                }
                if (this.evidenceModalPagination.currentPage < 1) {
                    this.evidenceModalPagination.currentPage = 1;
                }

                // Update UI controls
                if (this.evidenceModalPageInfo) {
                    this.evidenceModalPageInfo.textContent =
                        `page ${this.evidenceModalPagination.currentPage} of ${totalPages} (${totalItems} items)`;
                }
                if (this.evidenceModalPrevBtn) {
                    this.evidenceModalPrevBtn.disabled = this.evidenceModalPagination.currentPage <= 1;
                }
                if (this.evidenceModalNextBtn) {
                    this.evidenceModalNextBtn.disabled = this.evidenceModalPagination.currentPage >= totalPages;
                }

                if (!list.length) {
                    const emptyRow = document.createElement('tr');
                    emptyRow.innerHTML =
                        '<td colspan="13" class="text-center text-muted py-4">Belum ada evidence yang sesuai.</td>';
                    this.evidenceModalTableBody.appendChild(emptyRow);
                    return;
                }

                // Slice data for current page
                const startIndex = (this.evidenceModalPagination.currentPage - 1) * this.evidenceModalPagination
                    .itemsPerPage;
                const endIndex = startIndex + this.evidenceModalPagination.itemsPerPage;
                const displayList = list.slice(startIndex, endIndex);

                displayList.forEach((item, index) => {
                    const rawLabel = this.formatEvidenceLabel(item);
                    const safeLabel = this.escapeHtml(rawLabel);
                    const isChecked = this.currentSessionSelectedEvidence.has(rawLabel);
                    const isCompanySource = (item.source_scope || (item.eval_id === null ? 'company' : 'assessment')) === 'company';
                    const refGamos = Array.isArray(item.reference_gamos) ? item.reference_gamos : [];
                    const matchesCurrentGamo = this.doesEvidenceMatchObjective(item, this.currentEvidenceModalObjectiveId);
                    const tr = document.createElement('tr');
                    const globalIndex = startIndex + index + 1;

                    const metaParts = [isCompanySource ? 'Company' : 'Assessment'];
                    if (matchesCurrentGamo && this.currentEvidenceModalObjectiveId) {
                        metaParts.push(`Cocok ${this.currentEvidenceModalObjectiveId}`);
                    }
                    if (refGamos.length) {
                        metaParts.push(`Ref: ${refGamos.slice(0, 3).join(', ')}`);
                    }

                    tr.innerHTML = `
                <td class="text-center align-middle">
                    <input type="checkbox" class="form-check-input" data-raw-label="${safeLabel}" id="evidence-modal-checkbox-${startIndex + index}" ${isChecked ? 'checked' : ''}>
                </td>
                <td class="text-center align-middle">${globalIndex}</td>
                <td class="align-middle">
                    <div class="fw-semibold">${this.escapeHtml(item.judul_dokumen || '-')}</div>
                    <div class="small text-muted">${this.escapeHtml(metaParts.join(' · '))}</div>
                </td>
                <td class="align-middle">${this.escapeHtml(item.no_dokumen || '-')}</td>
                <td class="text-center align-middle">${this.escapeHtml(item.grup || '-')}</td>
                <td class="align-middle">${this.escapeHtml(item.tipe || '-')}</td>
                <td class="text-center align-middle">${this.escapeHtml(item.tahun_terbit || '-')}</td>
                <td class="text-center align-middle">${this.escapeHtml(item.tahun_kadaluarsa || '-')}</td>
                <td class="align-middle">${this.escapeHtml(item.pemilik_dokumen || '-')}</td>
                <td class="align-middle">${this.escapeHtml(item.pengesahan || '-')}</td>
                <td class="text-center align-middle">${this.escapeHtml(item.klasifikasi || '-')}</td>
                <td class="align-middle">${this.escapeHtml(item.summary || '-')}</td>
                <td class="text-center align-middle">
                    <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" data-modal-row-suggest title="Lihat saran GAMO untuk evidence ini">
                        Saran
                    </button>
                </td>
            `;

                    const checkbox = tr.querySelector('.form-check-input');
                    checkbox.addEventListener('change', (e) => {
                        if (e.target.checked) {
                            this.currentSessionSelectedEvidence.add(rawLabel);
                        } else {
                            this.currentSessionSelectedEvidence.delete(rawLabel);
                        }
                        this.updateEvidenceModalSelectedCount();
                    });

                    tr.querySelector('[data-modal-row-suggest]')?.addEventListener('click', () => {
                        this.evidenceModalInstance?.hide();
                        this.openSuggestEvidenceModal({
                            mode: 'existing',
                            evidence: item
                        });
                    });

                    this.evidenceModalTableBody.appendChild(tr);
                });
            }

            changeEvidenceModalPage(direction) {
                const next = this.evidenceModalPagination.currentPage + direction;
                if (next < 1) return;
                this.evidenceModalPagination.currentPage = next;
                this.renderEvidenceModalRows();
            }

            openEvidenceModal(activityId) {
                if (!this.evidenceModalTableBody || !this.evidenceModalInstance) {
                    return;
                }

                this.currentEvidenceModalActivityId = activityId;
                const triggerBtn = document.querySelector(`.evidence-modal-trigger[data-activity-id="${activityId}"]`);
                const objectiveId = triggerBtn?.getAttribute('data-objective-id') || this.getActivityMeta(activityId)?.objectiveId || '';
                const level = triggerBtn?.getAttribute('data-level') || '';
                this.currentEvidenceModalObjectiveId = objectiveId;

                if (this.evidenceModalContextBadge) {
                    if (objectiveId) {
                        this.evidenceModalContextBadge.textContent = level ? `${objectiveId} · Level ${level}` : objectiveId;
                        this.evidenceModalContextBadge.style.display = 'inline-block';
                    } else {
                        this.evidenceModalContextBadge.style.display = 'none';
                    }
                }
                if (this.evidenceModalFilterGamoCode) {
                    this.evidenceModalFilterGamoCode.textContent = objectiveId || 'GAMO ini';
                }

                this.currentSessionSelectedEvidence = new Set(this.getExistingEvidenceValues(activityId));
                this.evidenceModalPagination.currentPage = 1;
                this.renderEvidenceModalRows();
                this.evidenceModalInstance.show();
            }

            applyEvidenceModalSelection() {
                const activityId = this.currentEvidenceModalActivityId;
                if (!activityId || !this.evidenceModalTableBody) {
                    return;
                }

                const checked = Array.from(this.currentSessionSelectedEvidence).filter(Boolean);

                const textarea = this.elementCache.evidenceInputs.get(activityId);
                if (textarea) {
                    textarea.value = checked.join('\n');
                    textarea.dispatchEvent(new Event('input', {
                        bubbles: true
                    }));
                    this.updateEvidenceDisplay(activityId, textarea.value);
                }

                if (this.evidenceModalInstance) {
                    this.evidenceModalInstance.hide();
                }
            }

            getExistingEvidenceValues(activityId) {
                const textarea = this.elementCache.evidenceInputs.get(activityId);
                if (!textarea || !textarea.value) {
                    return [];
                }
                return textarea.value.split('\n').map(v => v.trim()).filter(Boolean);
            }

            buildScopeActivityCatalog() {
                const byObjective = new Map();
                document.querySelectorAll('.evidence-input[data-activity-id]').forEach((textarea) => {
                    const activityId = String(textarea.dataset.activityId || '');
                    const objectiveId = String(textarea.dataset.objectiveId || '').toUpperCase();
                    const level = parseInt(textarea.dataset.level || '0', 10);
                    if (!activityId || !objectiveId) return;

                    const row = textarea.closest('tr.activity-row');
                    const practiceId = row?.querySelector('.practice-code-text')?.textContent.trim() || '';
                    const description = row?.querySelector('.description-cell p')?.textContent.trim() || '';

                    if (!byObjective.has(objectiveId)) {
                        byObjective.set(objectiveId, []);
                    }
                    byObjective.get(objectiveId).push({
                        activity_id: Number(activityId),
                        practice_id: practiceId,
                        capability_lvl: level,
                        description
                    });
                });
                return byObjective;
            }

            setupSuggestEvidenceModal() {
                this.suggestModalEl = document.getElementById('suggestEvidenceModal');
                if (!this.suggestModalEl || !window.bootstrap) return;

                this.suggestModalInstance = bootstrap.Modal.getOrCreateInstance(this.suggestModalEl);
                this.suggestSelectedActivities = new Set();
                this.suggestActiveExistingEvidence = null;
                this.suggestActiveMode = 'new';
                this.suggestLastData = null;

                const judulInput = document.getElementById('suggest_new_judul');
                const noInput = document.getElementById('suggest_new_no');
                const linkInput = document.getElementById('suggest_new_link');
                const summaryInput = document.getElementById('suggest_new_summary');
                const analyzeBtn = document.getElementById('suggestModalAnalyzeBtn');
                const existingSearch = document.getElementById('suggestExistingSearch');
                const manualSelect = document.getElementById('suggestManualObjectiveSelect');
                const manualBtn = document.getElementById('suggestManualAddGamoBtn');

                // Populate manual GAMO dropdown from rendered cards
                if (manualSelect) {
                    const options = Array.from(document.querySelectorAll('.objective-card')).map((card) => ({
                        id: card.getAttribute('data-objective-id') || '',
                        name: card.getAttribute('data-objective-name') || ''
                    })).filter((o) => o.id);
                    manualSelect.innerHTML = options.map((o) =>
                        `<option value="${this.escapeHtml(o.id)}">${this.escapeHtml(o.id)} — ${this.escapeHtml(o.name)}</option>`
                    ).join('');
                }

                let modalSuggestTimer = null;
                [judulInput, summaryInput, linkInput, noInput].forEach((el) => {
                    el?.addEventListener('input', () => {
                        clearTimeout(modalSuggestTimer);
                        modalSuggestTimer = setTimeout(() => {
                            if (this.suggestActiveMode === 'new') {
                                this.runModalSuggestGamo();
                            }
                        }, 450);
                    });
                });

                analyzeBtn?.addEventListener('click', () => this.runModalSuggestGamo());

                document.getElementById('suggest-tab-new-btn')?.addEventListener('shown.bs.tab', () => {
                    this.suggestActiveMode = 'new';
                    this.suggestActiveExistingEvidence = null;
                });
                document.getElementById('suggest-tab-existing-btn')?.addEventListener('shown.bs.tab', () => {
                    this.suggestActiveMode = 'existing';
                    this.renderSuggestExistingList(existingSearch?.value || '');
                });

                existingSearch?.addEventListener('input', () => {
                    this.renderSuggestExistingList(existingSearch.value || '');
                });

                manualBtn?.addEventListener('click', () => {
                    const objId = manualSelect?.value || '';
                    if (objId) this.renderManualObjectiveActivities(objId);
                });

                document.getElementById('suggestApplyOnlyBtn')?.addEventListener('click', () => this.applySuggestModalSelection(false));
                document.getElementById('suggestApplyAndSaveBtn')?.addEventListener('click', () => this.applySuggestModalSelection(true));

                this.suggestModalEl.addEventListener('show.bs.modal', () => {
                    this.renderSuggestExistingList(existingSearch?.value || '');
                    this.updateSuggestApplyCount();
                });
            }

            openSuggestEvidenceModal(options = {}) {
                if (!this.suggestModalInstance) return;

                this.suggestSelectedActivities.clear();
                this.suggestLastData = null;
                const feedback = document.getElementById('suggestModalFeedback');
                if (feedback) feedback.innerHTML = '';

                if (options.mode === 'existing' && options.evidence) {
                    this.suggestActiveMode = 'existing';
                    this.suggestActiveExistingEvidence = options.evidence;
                    const existingTabBtn = document.getElementById('suggest-tab-existing-btn');
                    if (existingTabBtn && window.bootstrap) {
                        bootstrap.Tab.getOrCreateInstance(existingTabBtn).show();
                    }
                    const labelEl = document.getElementById('suggestSelectedExistingLabel');
                    if (labelEl) labelEl.textContent = `Terpilih: ${options.evidence.judul_dokumen || '-'}`;
                    this.suggestModalInstance.show();
                    this.runModalSuggestGamo();
                    return;
                }

                this.suggestActiveMode = 'new';
                this.suggestActiveExistingEvidence = null;
                const newTabBtn = document.getElementById('suggest-tab-new-btn');
                if (newTabBtn && window.bootstrap) {
                    bootstrap.Tab.getOrCreateInstance(newTabBtn).show();
                }

                if (options.draft) {
                    document.getElementById('suggest_new_judul').value = options.draft.judul_dokumen || '';
                    document.getElementById('suggest_new_no').value = options.draft.no_dokumen || '';
                    document.getElementById('suggest_new_link').value = options.draft.link || '';
                    document.getElementById('suggest_new_summary').value = options.draft.summary || '';
                }

                this.suggestModalInstance.show();
                if (options.draft && (options.draft.judul_dokumen || options.draft.summary || options.draft.link)) {
                    this.runModalSuggestGamo();
                }
            }

            renderSuggestExistingList(searchTerm = '') {
                const listEl = document.getElementById('suggestExistingList');
                if (!listEl) return;

                const needle = searchTerm.trim().toLowerCase();
                const items = (this.evidenceModalData || []).filter((item) => {
                    if (!needle) return true;
                    const hay = `${item.judul_dokumen || ''} ${item.no_dokumen || ''} ${item.grup || ''} ${item.summary || ''}`.toLowerCase();
                    return hay.includes(needle);
                }).slice(0, 60);

                if (!items.length) {
                    listEl.innerHTML = '<div class="list-group-item text-muted small text-center py-3">Tidak ada evidence yang cocok.</div>';
                    return;
                }

                listEl.innerHTML = items.map((item) => {
                    const isActive = this.suggestActiveExistingEvidence && Number(this.suggestActiveExistingEvidence.id) === Number(item.id);
                    const isCompany = (item.source_scope || (item.eval_id === null ? 'company' : 'assessment')) === 'company';
                    return `<button type="button" class="list-group-item list-group-item-action py-2 ${isActive ? 'active' : ''}" data-suggest-existing-id="${item.id}">
                        <div class="d-flex justify-content-between align-items-center gap-2">
                            <span class="fw-semibold small text-truncate">${this.escapeHtml(item.judul_dokumen || '-')}</span>
                            <span class="small ${isActive ? 'text-white-50' : 'text-muted'}">${isCompany ? 'Company' : 'Assessment'}</span>
                        </div>
                        ${item.no_dokumen || item.grup ? `<div class="small ${isActive ? 'text-white-50' : 'text-muted'}">${this.escapeHtml([item.no_dokumen, item.grup].filter(Boolean).join(' · '))}</div>` : ''}
                    </button>`;
                }).join('');

                listEl.querySelectorAll('[data-suggest-existing-id]').forEach((btn) => {
                    btn.addEventListener('click', () => {
                        const chosen = (this.evidenceModalData || []).find((e) => Number(e.id) === Number(btn.dataset.suggestExistingId));
                        if (!chosen) return;
                        this.suggestActiveExistingEvidence = chosen;
                        const labelEl = document.getElementById('suggestSelectedExistingLabel');
                        if (labelEl) labelEl.textContent = `Terpilih: ${chosen.judul_dokumen || '-'}`;
                        this.renderSuggestExistingList(searchTerm);
                        this.runModalSuggestGamo();
                    });
                });
            }

            collectCurrentAttachedMap() {
                const map = {};
                this.elementCache.evidenceInputs.forEach((textarea, activityId) => {
                    const vals = (textarea.value || '').split('\n').map((v) => v.trim()).filter(Boolean);
                    if (vals.length) {
                        map[activityId] = vals;
                    }
                });
                return map;
            }

            async runModalSuggestGamo() {
                if (!window.EVIDENCE_SUGGEST_URL) return;
                const resultsEl = document.getElementById('suggestModalResults');
                const hintsEl = document.getElementById('suggestModalOutOfScopeHints');
                const feedbackEl = document.getElementById('suggestModalFeedback');
                if (!resultsEl) return;

                let payload = {
                    mode: window.IS_SELF_ASSESSMENT_MODE ? 'self_assessment' : 'official',
                    scope_id: window.ACTIVE_SCOPE_ID || null,
                    attached_map: this.collectCurrentAttachedMap()
                };

                if (this.suggestActiveMode === 'existing') {
                    if (!this.suggestActiveExistingEvidence) return;
                    payload.evidence_id = this.suggestActiveExistingEvidence.id;
                } else {
                    const judul = document.getElementById('suggest_new_judul')?.value.trim() || '';
                    const noDok = document.getElementById('suggest_new_no')?.value.trim() || '';
                    const link = document.getElementById('suggest_new_link')?.value.trim() || '';
                    const summary = document.getElementById('suggest_new_summary')?.value.trim() || '';
                    const tipe = document.getElementById('suggest_new_tipe')?.value || '';

                    if (!judul && !summary && !link) {
                        resultsEl.innerHTML = '<div class="text-center py-4 text-muted border rounded bg-light small">Masukkan judul, deskripsi, atau link dokumen terlebih dahulu.</div>';
                        return;
                    }
                    payload = { ...payload, judul_dokumen: judul, no_dokumen: noDok, link, summary, tipe };
                }

                resultsEl.innerHTML = '<div class="text-center py-4 text-muted border rounded bg-light"><span class="spinner-border spinner-border-sm me-2"></span>Menganalisis GAMO &amp; activity yang relevan...</div>';
                if (hintsEl) hintsEl.innerHTML = '';
                if (feedbackEl) feedbackEl.innerHTML = '';

                try {
                    const response = await fetch(window.EVIDENCE_SUGGEST_URL, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                        },
                        body: JSON.stringify(payload)
                    });
                    const result = await response.json();
                    if (!response.ok || !result.success) {
                        throw new Error(result.message || 'Gagal menganalisis saran GAMO.');
                    }

                    this.suggestLastData = result.data;
                    this.suggestSelectedActivities.clear();

                    const outHints = result.data?.out_of_scope_hints || [];
                    if (hintsEl && outHints.length) {
                        hintsEl.innerHTML = `<div class="border rounded bg-light py-2 px-3 small text-muted mb-0">
                            <strong>GAMO lain yang cocok (di luar scope/penugasan):</strong> ${outHints.map((h) => `${this.escapeHtml(h.objective_id)} (${h.score}%)`).join(', ')}.
                        </div>`;
                    }

                    const suggestions = result.data?.suggestions || [];
                    if (!suggestions.length) {
                        resultsEl.innerHTML = '<div class="alert alert-warning mb-0 small">Belum ditemukan GAMO yang spesifik di dalam scope/penugasan ini dari kata kunci tersebut. Anda tetap dapat menambahkan kata kunci lebih detail atau memilih GAMO manual di bawah.</div>';
                        this.updateSuggestApplyCount();
                        return;
                    }

                    resultsEl.innerHTML = suggestions.map((gamo, idx) => {
                        const activities = Array.isArray(gamo.matched_activities) ? gamo.matched_activities : [];
                        const reasons = Array.isArray(gamo.reasons) ? gamo.reasons.join(' · ') : '';
                        const refs = Array.isArray(gamo.matched_references) ? gamo.matched_references : [];

                        // Pre-select recommended activities for the strongest GAMO(s)
                        if (idx < 2 && gamo.score >= 55) {
                            activities.forEach((act) => {
                                if (act.recommended && !act.already_attached) {
                                    this.suggestSelectedActivities.add(String(act.activity_id));
                                }
                            });
                        }

                        const activitiesHtml = activities.length
                            ? activities.map((act) => {
                                const actKey = String(act.activity_id);
                                const isChecked = this.suggestSelectedActivities.has(actKey);
                                return `<label class="list-group-item d-flex align-items-start gap-2 py-2" style="cursor:pointer;">
                                    <input class="form-check-input mt-1 flex-shrink-0" type="checkbox" data-suggest-activity-cb="${actKey}" data-gamo="${this.escapeHtml(gamo.objective_id)}" ${isChecked ? 'checked' : ''}>
                                    <div class="flex-grow-1 small">
                                        <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                            <span class="fw-semibold text-dark">${this.escapeHtml(act.practice_id)}</span>
                                            <span class="badge bg-light text-dark border">Level ${act.capability_lvl}</span>
                                            ${act.recommended ? '<span class="badge bg-light text-dark border">Direkomendasikan</span>' : ''}
                                            ${act.already_attached ? '<span class="badge bg-light text-muted border">Sudah Terpasang</span>' : ''}
                                        </div>
                                        <div class="text-dark">${this.escapeHtml(act.description)}</div>
                                    </div>
                                </label>`;
                            }).join('')
                            : '<div class="p-3 small text-muted">Tidak ada activity pada GAMO ini di tampilan saat ini.</div>';

                        return `<div class="card border shadow-sm">
                            <div class="card-header bg-white py-2 d-flex flex-wrap justify-content-between align-items-center gap-2">
                                <div>
                                    <span class="badge bg-light text-dark border me-1">${this.escapeHtml(gamo.objective_id)} · ${gamo.score}%</span>
                                    <strong class="text-dark">${this.escapeHtml(gamo.objective_name)}</strong>
                                    ${reasons ? `<div class="small text-muted mt-1">${this.escapeHtml(reasons)}</div>` : ''}
                                    ${refs.length ? `<div class="small text-muted mt-1">Ref cocok: ${refs.map((r) => this.escapeHtml(r.nama_dokumen)).join(', ')}</div>` : ''}
                                </div>
                                <div class="d-flex gap-1 flex-shrink-0">
                                    <button type="button" class="btn btn-sm btn-outline-secondary" data-suggest-select-gamo="${this.escapeHtml(gamo.objective_id)}">Pilih Semua</button>
                                    <button type="button" class="btn btn-sm btn-outline-secondary" data-suggest-clear-gamo="${this.escapeHtml(gamo.objective_id)}">Kosongkan</button>
                                </div>
                            </div>
                            <div class="list-group list-group-flush" style="max-height: 220px; overflow-y: auto;">
                                ${activitiesHtml}
                            </div>
                        </div>`;
                    }).join('');

                    this.bindSuggestActivityCheckboxes(resultsEl);
                    this.updateSuggestApplyCount();
                } catch (err) {
                    resultsEl.innerHTML = `<div class="alert alert-danger mb-0 small">${this.escapeHtml(err.message)}</div>`;
                }
            }

            renderManualObjectiveActivities(objectiveId) {
                const container = document.getElementById('suggestManualObjectiveActivities');
                if (!container) return;

                const catalog = this.buildScopeActivityCatalog();
                const items = catalog.get(String(objectiveId).toUpperCase()) || [];
                if (!items.length) {
                    container.innerHTML = '<div class="small text-muted">Tidak ada activity ditemukan untuk GAMO ini.</div>';
                    return;
                }

                container.innerHTML = `<div class="list-group" style="max-height: 200px; overflow-y: auto;">
                    ${items.map((act) => {
                        const actKey = String(act.activity_id);
                        const checked = this.suggestSelectedActivities.has(actKey) ? 'checked' : '';
                        return `<label class="list-group-item d-flex align-items-start gap-2 py-2" style="cursor:pointer;">
                            <input class="form-check-input mt-1 flex-shrink-0" type="checkbox" data-suggest-activity-cb="${actKey}" data-gamo="${this.escapeHtml(objectiveId)}" ${checked}>
                            <div class="small">
                                <span class="fw-semibold text-dark">${this.escapeHtml(act.practice_id)}</span>
                                <span class="badge bg-light text-dark border ms-1">Level ${act.capability_lvl}</span>
                                <div class="text-dark mt-1">${this.escapeHtml(act.description)}</div>
                            </div>
                        </label>`;
                    }).join('')}
                </div>`;
                this.bindSuggestActivityCheckboxes(container);
            }

            bindSuggestActivityCheckboxes(scopeEl) {
                scopeEl.querySelectorAll('[data-suggest-activity-cb]').forEach((cb) => {
                    cb.addEventListener('change', () => {
                        const id = cb.dataset.suggestActivityCb;
                        if (cb.checked) this.suggestSelectedActivities.add(id);
                        else this.suggestSelectedActivities.delete(id);
                        // Sync identical checkboxes if same activity shown in manual panel
                        document.querySelectorAll(`[data-suggest-activity-cb="${id}"]`).forEach((other) => {
                            other.checked = cb.checked;
                        });
                        this.updateSuggestApplyCount();
                    });
                });

                scopeEl.querySelectorAll('[data-suggest-select-gamo]').forEach((btn) => {
                    btn.addEventListener('click', () => {
                        const gamo = btn.dataset.suggestSelectGamo;
                        scopeEl.querySelectorAll(`[data-suggest-activity-cb][data-gamo="${gamo}"]`).forEach((cb) => {
                            cb.checked = true;
                            this.suggestSelectedActivities.add(cb.dataset.suggestActivityCb);
                        });
                        this.updateSuggestApplyCount();
                    });
                });

                scopeEl.querySelectorAll('[data-suggest-clear-gamo]').forEach((btn) => {
                    btn.addEventListener('click', () => {
                        const gamo = btn.dataset.suggestClearGamo;
                        scopeEl.querySelectorAll(`[data-suggest-activity-cb][data-gamo="${gamo}"]`).forEach((cb) => {
                            cb.checked = false;
                            this.suggestSelectedActivities.delete(cb.dataset.suggestActivityCb);
                        });
                        this.updateSuggestApplyCount();
                    });
                });
            }

            updateSuggestApplyCount() {
                const badge = document.getElementById('suggestApplyCountBadge');
                if (badge) {
                    badge.textContent = `${this.suggestSelectedActivities.size} activity dipilih`;
                }
            }

            async applySuggestModalSelection(saveImmediately = false) {
                const feedbackEl = document.getElementById('suggestModalFeedback');
                const selectedActivityIds = Array.from(this.suggestSelectedActivities);

                if (!selectedActivityIds.length) {
                    if (feedbackEl) {
                        feedbackEl.className = 'small mb-2 text-danger';
                        feedbackEl.textContent = 'Pilih minimal 1 activity pada GAMO yang disarankan atau dari panel GAMO manual.';
                    }
                    return;
                }

                const applyBtn = saveImmediately
                    ? document.getElementById('suggestApplyAndSaveBtn')
                    : document.getElementById('suggestApplyOnlyBtn');
                const originalHtml = applyBtn?.innerHTML || '';
                if (applyBtn) {
                    applyBtn.disabled = true;
                    applyBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Memproses...';
                }

                try {
                    let evidenceTitle = '';

                    if (this.suggestActiveMode === 'existing') {
                        if (!this.suggestActiveExistingEvidence) {
                            throw new Error('Pilih evidence dari daftar terlebih dahulu.');
                        }
                        evidenceTitle = (this.suggestActiveExistingEvidence.judul_dokumen || '').trim();
                    } else {
                        const judul = document.getElementById('suggest_new_judul')?.value.trim() || '';
                        if (!judul) {
                            throw new Error('Judul dokumen wajib diisi.');
                        }

                        const storeEndpoint = window.IS_SELF_ASSESSMENT_MODE
                            ? window.SELF_ASSESSMENT_EVIDENCE_STORE_URL
                            : window.ASSESSMENT_EVIDENCE_STORE_URL;
                        if (!storeEndpoint) {
                            throw new Error('Endpoint penyimpanan evidence tidak tersedia.');
                        }

                        const checkedGamos = new Set();
                        document.querySelectorAll('[data-suggest-activity-cb]:checked').forEach((cb) => {
                            if (cb.dataset.gamo) checkedGamos.add(cb.dataset.gamo);
                        });
                        const suggestedGroups = Array.from(checkedGamos)
                            .map((g) => g.replace(/\d+$/, ''))
                            .filter((v, i, a) => v && a.indexOf(v) === i)
                            .join(', ');

                        const refIds = [];
                        (this.suggestLastData?.suggestions || []).forEach((gamo) => {
                            if (checkedGamos.has(gamo.objective_id) && Array.isArray(gamo.matched_references) && gamo.matched_references.length) {
                                refIds.push(Number(gamo.matched_references[0].id));
                            }
                        });

                        const storeRes = await fetch(storeEndpoint, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                            },
                            body: JSON.stringify({
                                judul_dokumen: judul,
                                no_dokumen: document.getElementById('suggest_new_no')?.value.trim() || null,
                                link: document.getElementById('suggest_new_link')?.value.trim() || null,
                                summary: document.getElementById('suggest_new_summary')?.value.trim() || null,
                                tipe: document.getElementById('suggest_new_tipe')?.value || null,
                                tahun_terbit: document.getElementById('suggest_new_tahun')?.value || null,
                                grup: suggestedGroups || null,
                                save_as_company_master: Boolean(document.getElementById('suggest_new_company_master')?.checked),
                                ...(refIds.length ? { reference_ids: Array.from(new Set(refIds)) } : {})
                            })
                        });
                        const storeJson = await storeRes.json();
                        if (!storeRes.ok || !storeJson.success || !storeJson.data) {
                            throw new Error(storeJson.message || 'Gagal menyimpan evidence baru.');
                        }

                        this.evidenceModalData.unshift(storeJson.data);
                        this.evidenceYearMap = null;
                        this.addEvidenceToLibrary(storeJson.data.judul_dokumen, { refresh: true });
                        evidenceTitle = (storeJson.data.judul_dokumen || '').trim();
                    }

                    if (!evidenceTitle) {
                        throw new Error('Judul evidence kosong.');
                    }

                    const touchedGamos = new Set();
                    selectedActivityIds.forEach((activityId) => {
                        const textarea = this.elementCache.evidenceInputs.get(String(activityId))
                            || document.getElementById(`evidence_${activityId}`);
                        if (!textarea) return;

                        const existing = this.getExistingEvidenceValues(String(activityId));
                        const existsLower = new Set(existing.map((v) => v.toLowerCase()));
                        if (!existsLower.has(evidenceTitle.toLowerCase())) {
                            existing.push(evidenceTitle);
                        }
                        textarea.value = existing.join('\n');
                        textarea.dispatchEvent(new Event('input', { bubbles: true }));
                        this.updateEvidenceDisplay(String(activityId), textarea.value);

                        if (textarea.dataset.objectiveId) {
                            touchedGamos.add(textarea.dataset.objectiveId);
                        }
                    });

                    // Clear draft inputs if newly created
                    if (this.suggestActiveMode === 'new') {
                        ['suggest_new_judul', 'suggest_new_no', 'suggest_new_link', 'suggest_new_summary'].forEach((id) => {
                            const el = document.getElementById(id);
                            if (el) el.value = '';
                        });
                    }

                    this.suggestModalInstance?.hide();

                    if (saveImmediately) {
                        await this.saveAssessment(false);
                    } else {
                        const gamoList = Array.from(touchedGamos).join(', ');
                        const saveLabel = window.IS_SELF_ASSESSMENT_MODE ? 'Simpan Draft' : 'Save';
                        this.showNotification(
                            `Evidence <strong>${this.escapeHtml(evidenceTitle)}</strong> diterapkan ke <strong>${selectedActivityIds.length}</strong> activity (${this.escapeHtml(gamoList)}). Klik <strong>${saveLabel}</strong> untuk menyimpan permanen.`,
                            'success'
                        );
                    }
                } catch (err) {
                    if (feedbackEl) {
                        feedbackEl.className = 'small mb-2 text-danger';
                        feedbackEl.textContent = err.message;
                    }
                } finally {
                    if (applyBtn) {
                        applyBtn.disabled = false;
                        applyBtn.innerHTML = originalHtml;
                    }
                }
            }

            initializeDefaultStates() {
                const objectiveCards = document.querySelectorAll('.objective-card');
                objectiveCards.forEach(card => {
                    const objectiveId = card.getAttribute('data-objective-id');
                    if (!this.objectiveCapabilityLevels[objectiveId]) {
                        this.objectiveCapabilityLevels[objectiveId] = 1;
                    }
                    const levelSections = card.querySelectorAll('.capability-level-section');

                    levelSections.forEach(section => {
                        const level = parseInt(section.getAttribute('data-level'));
                        this.initializeLevelScore(objectiveId, level);
                        this.updateLevelDisplay(objectiveId, level);
                        this.checkLevelLock(objectiveId, level);
                    });

                    // Update overall objective capability level
                    this.updateObjectiveCapabilityLevel(objectiveId);
                });

                this.updateAllGamoProgressUI();
            }

            resetAssessmentFields() {
                this.levelScores = {};
                this.objectiveCapabilityLevels = {};
                this.objectiveDisplayMetrics = {};
                this.initializeEvidenceLibrary();

                if (this.elementCache.ratingSelects) {
                    this.elementCache.ratingSelects.forEach(select => {
                        select.value = '';
                        select.classList.remove('rating-full', 'rating-high', 'rating-medium', 'rating-low');
                    });
                }

                if (this.elementCache.evidenceInputs) {
                    this.elementCache.evidenceInputs.forEach(textarea => {
                        textarea.value = '';
                    });
                }

                if (this.elementCache.noteInputs) {
                    this.elementCache.noteInputs.forEach(textarea => {
                        textarea.value = '';
                    });
                }

                this.initializeDefaultStates();
            }

            initializeLevelScore(objectiveId, level) {
                if (!this.levelScores[objectiveId]) {
                    this.levelScores[objectiveId] = {};
                }
                if (!this.levelScores[objectiveId][level]) {
                    this.levelScores[objectiveId][level] = {
                        letter: 'N',
                        score: 0.00,
                        activities: {},
                        evidence: {},
                        notes: {}
                    };
                }
            }

            setupSaveLoadButtons() {
                const saveBtn = document.getElementById('save-assessment');
                const submitBtn = document.getElementById('submit-self-assessment');
                const loadBtn = document.getElementById('load-assessment');

                if (saveBtn) {
                    saveBtn.addEventListener('click', () => this.saveAssessment(false));
                }

                if (submitBtn) {
                    submitBtn.addEventListener('click', async () => {
                        const confirmed = await this.confirmAction({
                            title: 'Kirim Self-Assessment ke Assessor?',
                            text: 'Status penugasan akan berubah menjadi Submitted dan siap ditinjau Assessor.',
                            icon: 'question',
                            confirmButtonText: 'Ya, kirim sekarang',
                            cancelButtonText: 'Batal'
                        });
                        if (confirmed) {
                            this.saveAssessment(true);
                        }
                    });
                }

                if (loadBtn) {
                    loadBtn.addEventListener('click', () => this.loadAssessment(true));
                }
            }

            cacheLoadingElements() {
                this.loadingOverlay = document.getElementById('loading-overlay');
                this.loadingText = document.getElementById('loading-text');
                this.loadingProgressBar = document.getElementById('loading-progress-bar');
                this.loadingPercentage = document.getElementById('loading-percentage');
                this.cornerLoading = document.getElementById('corner-loading');
                this.cornerLoadingText = document.getElementById('corner-loading-text');
                this.cornerProgressBar = document.getElementById('corner-progress-bar');
                this.cornerLoadingPercentage = document.getElementById('corner-loading-percentage');
            }

            buildElementCache() {
                // Cache all rating selects once
                document.querySelectorAll('.activity-rating-select').forEach(el => {
                    this.elementCache.ratingSelects.set(el.dataset.activityId, el);
                });

                // Cache all evidence inputs
                document.querySelectorAll('.evidence-input').forEach(el => {
                    this.elementCache.evidenceInputs.set(el.dataset.activityId, el);
                });

                // Cache all note inputs
                document.querySelectorAll('.note-input').forEach(el => {
                    this.elementCache.noteInputs.set(el.dataset.activityId, el);
                });
            }

            showLoading(message = 'Loading...', percentage = 0) {
                if (this.loadingOverlay) {
                    this.loadingOverlay.style.display = 'flex';
                    if (this.loadingText) this.loadingText.textContent = message;
                    if (this.loadingProgressBar) this.loadingProgressBar.style.width = percentage + '%';
                    if (this.loadingPercentage) this.loadingPercentage.textContent = Math.round(percentage) + '%';
                }
            }

            setupExcelExport() {
                const button = document.getElementById('export-assessment-excel');
                if (!button) return;

                button.addEventListener('click', async (event) => {
                    event.preventDefault();
                    if (button.getAttribute('aria-disabled') === 'true') return;
                    button.setAttribute('aria-disabled', 'true');
                    const progressContainer = this.loadingProgressBar?.parentElement;
                    if (progressContainer) progressContainer.hidden = true;
                    if (this.loadingPercentage) this.loadingPercentage.hidden = true;
                    this.showLoading('Preparing Excel...', 0);

                    try {
                        const response = await fetch(button.href, { headers: { 'Accept': 'application/json' } });
                        const contentType = response.headers.get('content-type') || '';
                        if (!response.ok || !contentType.includes('spreadsheetml.sheet')) {
                            let message = 'Export gagal. Silakan coba lagi.';
                            if (contentType.includes('application/json')) {
                                const result = await response.json();
                                message = result.message || message;
                            }
                            throw new Error(message);
                        }
                        const blob = await response.blob();
                        const disposition = response.headers.get('content-disposition') || '';
                        const filename = disposition.match(/filename="?([^";]+)"?/i)?.[1] || 'Assessment.xlsx';
                        const download = document.createElement('a');
                        const objectUrl = URL.createObjectURL(blob);
                        download.href = objectUrl;
                        download.download = filename;
                        document.body.appendChild(download);
                        download.click();
                        download.remove();
                        setTimeout(() => URL.revokeObjectURL(objectUrl), 1000);
                    } catch (error) {
                        this.showNotification(this.escapeHtml(error.message || 'Export gagal. Silakan coba lagi.'), 'error');
                    } finally {
                        this.hideLoading();
                        button.removeAttribute('aria-disabled');
                        setTimeout(() => {
                            if (progressContainer) progressContainer.hidden = false;
                            if (this.loadingPercentage) this.loadingPercentage.hidden = false;
                        }, 300);
                    }
                });
            }

            updateLoadingProgress(message, percentage) {
                if (this.loadingText) this.loadingText.textContent = message;
                if (this.loadingProgressBar) this.loadingProgressBar.style.width = percentage + '%';
                if (this.loadingPercentage) this.loadingPercentage.textContent = Math.round(percentage) + '%';
            }

            hideLoading() {
                if (this.loadingOverlay) {
                    this.loadingOverlay.style.opacity = '0';
                    setTimeout(() => {
                        this.loadingOverlay.style.display = 'none';
                        this.loadingOverlay.style.opacity = '1';
                    }, 300);
                }
            }

            showCornerLoading(message = 'Loading...', percentage = 0) {
                if (this.cornerLoading) {
                    this.cornerLoading.style.display = 'flex';
                    this.cornerLoading.classList.add('show');
                    if (this.cornerLoadingText) this.cornerLoadingText.textContent = message;
                    if (this.cornerProgressBar) this.cornerProgressBar.style.width = percentage + '%';
                    if (this.cornerLoadingPercentage) this.cornerLoadingPercentage.textContent = Math.round(
                        percentage) + '%';
                }
            }

            updateCornerProgress(message, percentage) {
                if (this.cornerLoadingText) this.cornerLoadingText.textContent = message;
                if (this.cornerProgressBar) this.cornerProgressBar.style.width = percentage + '%';
                if (this.cornerLoadingPercentage) this.cornerLoadingPercentage.textContent = Math.round(percentage) +
                    '%';
            }

            hideCornerLoading() {
                if (this.cornerLoading) {
                    this.cornerLoading.classList.remove('show');
                    setTimeout(() => {
                        this.cornerLoading.style.display = 'none';
                    }, 400);
                }
            }

            cacheDomainChartElements() {
                this.domainChartWrapper = document.getElementById('domain-overview-wrapper');
                this.domainChartContainer = document.getElementById('domain-level-overview');
                this.domainChartRows = document.getElementById('domain-level-rows');
                this.domainChartTitle = document.getElementById('domain-level-title');
                this.domainChartPill = document.getElementById('domain-level-pill');
                this.domainOverviewToggle = document.getElementById('domain-overview-toggle');
                this.domainChartTable = document.querySelector('.domain-level-table');
                this.recapStandaloneRow = document.getElementById('recap-standalone-row');
                this.recapStandaloneWrapper = document.getElementById('recap-standalone-wrapper');
                this.recapStandaloneBody = document.getElementById('recap-standalone-body');
                this.diagramStandaloneRow = document.getElementById('diagram-standalone-row');
                this.diagramStandaloneWrapper = document.getElementById('diagram-standalone-wrapper');
                this.diagramStandaloneBody = document.getElementById('diagram-standalone-body');
            }

            cacheObjectiveFilterElements() {
                this.objectiveFilterWrapper = document.getElementById('objective-filter-wrapper');
                this.objectiveFilterTabs = document.getElementById('objective-filter-tabs');
                this.gamoTrackerSummary = document.getElementById('gamo-tracker-summary');
            }

            buildDomainObjectiveMap() {
                this.objectiveCards = Array.from(document.querySelectorAll('.objective-card'));
                this.domainObjectiveMap = {};
                this.allObjectiveItems = [];
                this.objectiveLevelsMeta = {};
                this.objectiveProgressMap = {};

                const domainOrder = this.config.domainOrder || ['EDM', 'APO', 'BAI', 'DSS', 'MEA'];
                const domainRank = (domain) => {
                    const idx = domainOrder.indexOf(domain);
                    return idx === -1 ? domainOrder.length : idx;
                };

                this.objectiveCards.forEach(card => {
                    const domain = card.getAttribute('data-domain');
                    const objectiveId = card.getAttribute('data-objective-id');
                    const objectiveName = card.getAttribute('data-objective-name') || objectiveId;

                    if (!domain || !objectiveId) {
                        return;
                    }

                    const item = {
                        id: objectiveId,
                        domain,
                        name: objectiveName
                    };

                    if (!this.domainObjectiveMap[domain]) {
                        this.domainObjectiveMap[domain] = [];
                    }

                    this.domainObjectiveMap[domain].push(item);
                    this.allObjectiveItems.push(item);

                    const levels = Array.from(card.querySelectorAll('.capability-level-section'))
                        .map(section => {
                            const level = parseInt(section.getAttribute('data-level'), 10);
                            const total = section.querySelectorAll('.activity-rating-select').length;
                            return Number.isFinite(level) ? { level, total } : null;
                        })
                        .filter(Boolean)
                        .sort((a, b) => a.level - b.level);

                    this.objectiveLevelsMeta[objectiveId] = levels;
                });

                Object.keys(this.domainObjectiveMap).forEach(domainKey => {
                    this.domainObjectiveMap[domainKey].sort((a, b) => a.id.localeCompare(b.id, undefined, {
                        numeric: true
                    }));
                });

                this.allObjectiveItems.sort((a, b) => {
                    const rankDiff = domainRank(a.domain) - domainRank(b.domain);
                    if (rankDiff !== 0) {
                        return rankDiff;
                    }
                    return a.id.localeCompare(b.id, undefined, { numeric: true });
                });
            }

            getProgressStatusMeta(rated, total) {
                const safeTotal = Math.max(0, Number(total) || 0);
                const safeRated = Math.max(0, Number(rated) || 0);
                const percent = safeTotal > 0 ? Math.round(Math.min(100, (safeRated / safeTotal) * 100)) : 0;

                if (safeTotal > 0 && safeRated >= safeTotal) {
                    return {
                        status: 'complete',
                        statusLabel: 'Selesai',
                        statusClass: 'gamo-status-complete',
                        percent
                    };
                }
                if (safeRated > 0) {
                    return {
                        status: 'in_progress',
                        statusLabel: 'Sebagian',
                        statusClass: 'gamo-status-in-progress',
                        percent
                    };
                }
                return {
                    status: 'not_started',
                    statusLabel: 'Belum Dinilai',
                    statusClass: 'gamo-status-not-started',
                    percent
                };
            }

            calculateObjectiveProgress(objectiveId) {
                const levelsMeta = this.objectiveLevelsMeta?.[objectiveId] || [];
                if (!levelsMeta.length) {
                    return {
                        objectiveId,
                        rated: 0,
                        total: 0,
                        allTotal: 0,
                        unlockedLevels: [],
                        perLevel: {},
                        ...this.getProgressStatusMeta(0, 0)
                    };
                }

                let unlocked = true;
                let unlockedRated = 0;
                let unlockedTotal = 0;
                let allTotal = 0;
                const unlockedLevels = [];
                const perLevel = {};

                levelsMeta.forEach(({ level, total }, index) => {
                    allTotal += total;
                    if (index > 0 && level !== levelsMeta[index - 1].level + 1) {
                        unlocked = false;
                    }

                    const levelData = this.levelScores[objectiveId]?.[level];
                    const rated = Object.keys(levelData?.activities || {}).length;
                    const letter = levelData?.letter || 'N';
                    const isLocked = index > 0 && !unlocked;

                    perLevel[level] = {
                        level,
                        total,
                        rated: isLocked ? 0 : rated,
                        locked: isLocked
                    };

                    if (isLocked) {
                        return;
                    }

                    unlockedLevels.push(level);
                    unlockedTotal += total;
                    unlockedRated += rated;
                    unlocked = letter === 'F';
                });

                return {
                    objectiveId,
                    rated: unlockedRated,
                    total: unlockedTotal,
                    allTotal,
                    unlockedLevels,
                    perLevel,
                    ...this.getProgressStatusMeta(unlockedRated, unlockedTotal)
                };
            }

            buildProgressTooltip(objectiveId, progress) {
                const levelsText = progress.unlockedLevels.length
                    ? `Level ${progress.unlockedLevels.join(', ')}`
                    : 'Level terbuka';
                return `${objectiveId}: ${progress.rated}/${progress.total} activity (${progress.percent}%) pada ${levelsText} — ${progress.statusLabel}`;
            }

            canShowProgressCheckMark(status) {
                if (window.IS_SELF_ASSESSMENT_MODE) {
                    return Boolean(window.SELF_ASSIGNMENT_SUBMITTED);
                }

                return status === 'complete';
            }

            applyProgressPillState(element, code, progress, { countSuffix = '', showStatusText = false, showCheckMark = null } = {}) {
                if (!element || !progress) {
                    return;
                }
                element.classList.remove('gamo-status-not-started', 'gamo-status-in-progress', 'gamo-status-complete');
                element.classList.add(progress.statusClass);

                const codeEl = element.querySelector('.gamo-progress-code');
                const countEl = element.querySelector('.gamo-progress-count');
                const hasCheck = showCheckMark !== null
                    ? Boolean(showCheckMark)
                    : this.canShowProgressCheckMark(progress.status);
                const checkMark = hasCheck ? ' ✓' : '';

                if (showStatusText) {
                    if (codeEl) {
                        codeEl.textContent = `${progress.rated}/${progress.total}`;
                    }
                    if (countEl) {
                        countEl.textContent = `${progress.statusLabel} (${progress.percent}%)${checkMark}`;
                    }
                } else {
                    if (codeEl && code) {
                        codeEl.textContent = code;
                    }
                    if (countEl) {
                        countEl.textContent = `${progress.rated}/${progress.total}${countSuffix}${checkMark}`;
                    }
                }

                const tooltip = this.buildProgressTooltip(code || progress.objectiveId, progress);
                element.setAttribute('title', tooltip);
                element.setAttribute('aria-label', tooltip);
            }

            updateObjectiveProgress(objectiveId, { skipAggregateRefresh = false } = {}) {
                if (!objectiveId) {
                    return null;
                }
                const progress = this.calculateObjectiveProgress(objectiveId);
                this.objectiveProgressMap[objectiveId] = progress;

                const cardBadge = document.getElementById(`gamo-progress-badge-${objectiveId}`);
                if (cardBadge) {
                    this.applyProgressPillState(cardBadge, objectiveId, progress, { showStatusText: true });
                }

                const statEl = document.getElementById(`objective-stat-${objectiveId}`);
                if (statEl) {
                    statEl.textContent = progress.allTotal > progress.total
                        ? `${progress.total} activities terbuka · ${progress.allTotal} total`
                        : `${progress.total} activities`;
                }

                Object.values(progress.perLevel).forEach(lvlStat => {
                    const chip = document.getElementById(`level-progress-${objectiveId}-${lvlStat.level}`);
                    if (!chip) return;
                    chip.classList.remove('gamo-status-not-started', 'gamo-status-in-progress', 'gamo-status-complete');
                    const countEl = chip.querySelector('.gamo-progress-count');
                    if (lvlStat.locked) {
                        chip.classList.add('gamo-status-not-started');
                        if (countEl) countEl.textContent = 'Terkunci';
                        chip.setAttribute('title', `Level ${lvlStat.level} terkunci sampai level sebelumnya mencapai Fully (F)`);
                    } else {
                        const lvlMeta = this.getProgressStatusMeta(lvlStat.rated, lvlStat.total);
                        chip.classList.add(lvlMeta.statusClass);
                        const allowLvlCheck = !window.IS_SELF_ASSESSMENT_MODE || Boolean(window.SELF_ASSIGNMENT_SUBMITTED);
                        const suffix = (allowLvlCheck && lvlMeta.status === 'complete') ? ' ✓' : '';
                        if (countEl) countEl.textContent = `${lvlStat.rated}/${lvlStat.total}${suffix}`;
                        chip.setAttribute('title', `Level ${lvlStat.level}: ${lvlStat.rated}/${lvlStat.total} activity dinilai (${lvlMeta.percent}%)`);
                    }
                });

                document.querySelectorAll(`[data-gamo-badge="${objectiveId}"]`).forEach(badge => {
                    this.applyProgressPillState(badge, objectiveId, progress);
                });

                if (this.objectiveFilterTabs) {
                    const tabBtn = this.objectiveFilterTabs.querySelector(`.objective-filter-tab[data-objective="${objectiveId}"]`);
                    if (tabBtn) {
                        this.applyProgressPillState(tabBtn, objectiveId, progress);
                    }
                }

                if (!skipAggregateRefresh) {
                    this.updateGamoTrackerSummary();
                    if (window.IS_SELF_ASSESSMENT_MODE) {
                        this.syncPeerSelfBoard();
                    }
                }

                return progress;
            }

            updateAllGamoProgressUI() {
                (this.allObjectiveItems || []).forEach(item => {
                    this.updateObjectiveProgress(item.id, { skipAggregateRefresh: true });
                });
                this.updateGamoTrackerSummary();
                if (window.IS_SELF_ASSESSMENT_MODE) {
                    this.syncPeerSelfBoard();
                }
            }

            summarizeDomainItems(items) {
                let totalGamos = items.length;
                let completedGamos = 0;
                let startedGamos = 0;
                let ratedActivities = 0;
                let totalActivities = 0;

                items.forEach(item => {
                    const progress = this.objectiveProgressMap[item.id] || this.calculateObjectiveProgress(item.id);
                    ratedActivities += progress.rated;
                    totalActivities += progress.total;
                    if (progress.status === 'complete') {
                        completedGamos++;
                    } else if (progress.status === 'in_progress') {
                        startedGamos++;
                    }
                });

                let statusClass = 'gamo-status-not-started';
                if (totalGamos > 0 && completedGamos >= totalGamos) {
                    statusClass = 'gamo-status-complete';
                } else if (completedGamos > 0 || startedGamos > 0 || ratedActivities > 0) {
                    statusClass = 'gamo-status-in-progress';
                }

                return {
                    totalGamos,
                    completedGamos,
                    startedGamos,
                    ratedActivities,
                    totalActivities,
                    statusClass
                };
            }

            updateGamoTrackerSummary() {
                if (!this.gamoTrackerSummary) {
                    return;
                }
                const domain = this.activeDomainFilter;
                if (domain === 'recap' || domain === 'diagram') {
                    return;
                }
                const items = domain === 'all'
                    ? (this.allObjectiveItems || [])
                    : (this.domainObjectiveMap[domain] || []);
                const summary = this.summarizeDomainItems(items);
                const scopeLabel = domain === 'all' ? 'GAMO' : `GAMO ${domain}`;
                this.gamoTrackerSummary.textContent = `Progres ${scopeLabel}: ${summary.completedGamos}/${summary.totalGamos} selesai · ${summary.ratedActivities}/${summary.totalActivities} activity`;
            }

            renderObjectiveFilterTabs(domain) {
                if (!this.objectiveFilterWrapper || !this.objectiveFilterTabs) {
                    return;
                }

                const objectives = domain === 'all'
                    ? (this.allObjectiveItems || [])
                    : (this.domainObjectiveMap[domain] || []);

                if (domain === 'recap' || domain === 'diagram' || objectives.length === 0) {
                    this.objectiveFilterWrapper.style.display = 'none';
                    this.objectiveFilterTabs.innerHTML = '';
                    this.activeObjectiveFilter = 'all';
                    return;
                }

                this.objectiveFilterWrapper.style.display = 'block';
                this.activeObjectiveFilter = 'all';

                const allLabel = domain === 'all'
                    ? `Semua (${objectives.length})`
                    : `Semua ${this.escapeHtml(domain)} (${objectives.length})`;

                const tabsHtml = [
                    `<button type="button" class="objective-filter-tab objective-filter-tab-all active" data-objective="all" role="tab" aria-selected="true" tabindex="0">
                        ${allLabel}
                    </button>`
                ];

                objectives.forEach(obj => {
                    const safeCode = this.escapeHtml(obj.id);
                    const progress = this.objectiveProgressMap[obj.id] || this.calculateObjectiveProgress(obj.id);
                    this.objectiveProgressMap[obj.id] = progress;
                    const tooltip = this.escapeHtml(this.buildProgressTooltip(obj.id, progress));
                    const checkMark = this.canShowProgressCheckMark(progress.status) ? ' ✓' : '';
                    tabsHtml.push(`
                        <button type="button"
                            class="objective-filter-tab gamo-progress-pill ${progress.statusClass}"
                            data-objective="${safeCode}"
                            role="tab"
                            aria-selected="false"
                            tabindex="-1"
                            title="${tooltip}"
                            aria-label="${tooltip}">
                            <span class="gamo-progress-dot" aria-hidden="true"></span>
                            <span class="gamo-progress-code">${safeCode}</span>
                            <span class="gamo-progress-count">${progress.rated}/${progress.total}${checkMark}</span>
                        </button>
                    `);
                });

                this.objectiveFilterTabs.innerHTML = tabsHtml.join('');
                const buttons = Array.from(this.objectiveFilterTabs.querySelectorAll('.objective-filter-tab'));

                const activateTab = (button) => {
                    buttons.forEach(btn => {
                        const isSelected = btn === button;
                        btn.classList.toggle('active', isSelected);
                        btn.setAttribute('aria-selected', isSelected ? 'true' : 'false');
                        btn.setAttribute('tabindex', isSelected ? '0' : '-1');
                    });
                    button.scrollIntoView({ block: 'nearest', inline: 'nearest' });
                    const objectiveId = button.getAttribute('data-objective');
                    this.applyObjectiveFilter(objectiveId);
                };

                buttons.forEach((button, index) => {
                    button.addEventListener('click', () => activateTab(button));
                    button.addEventListener('keydown', (event) => {
                        let nextIndex = null;
                        if (event.key === 'ArrowRight') nextIndex = (index + 1) % buttons.length;
                        else if (event.key === 'ArrowLeft') nextIndex = (index - 1 + buttons.length) % buttons.length;
                        else if (event.key === 'Home') nextIndex = 0;
                        else if (event.key === 'End') nextIndex = buttons.length - 1;
                        if (nextIndex !== null) {
                            event.preventDefault();
                            buttons[nextIndex].focus();
                            activateTab(buttons[nextIndex]);
                        }
                    });
                });

                this.updateGamoTrackerSummary();
            }

            applyObjectiveFilter(objectiveId) {
                this.activeObjectiveFilter = objectiveId || 'all';
                this.updateObjectiveVisibility();
            }

            jumpToObjective(objectiveId) {
                const targetId = String(objectiveId || '').trim().toUpperCase();
                if (!targetId) return;

                const card = this.objectiveCards.find(c => (c.getAttribute('data-objective-id') || '').toUpperCase() === targetId)
                    || document.querySelector(`.objective-card[data-objective-id="${targetId}"]`);
                if (!card) return;

                const domain = card.getAttribute('data-domain') || 'all';
                const domainTabs = document.querySelectorAll('.domain-tab');

                if (this.activeDomainFilter === 'recap' || this.activeDomainFilter === 'diagram'
                    || (this.activeDomainFilter !== 'all' && this.activeDomainFilter !== domain)) {
                    this.activeDomainFilter = domain;
                    domainTabs.forEach(btn => {
                        btn.classList.toggle('active', btn.getAttribute('data-domain') === domain);
                    });
                    this.renderObjectiveFilterTabs(domain);
                    this.updateDomainChart(domain);
                }

                this.activeObjectiveFilter = targetId;
                if (this.objectiveFilterTabs) {
                    const filterButtons = Array.from(this.objectiveFilterTabs.querySelectorAll('.objective-filter-tab'));
                    filterButtons.forEach(btn => {
                        const isMatch = (btn.getAttribute('data-objective') || '').toUpperCase() === targetId;
                        btn.classList.toggle('active', isMatch);
                        btn.setAttribute('aria-selected', isMatch ? 'true' : 'false');
                        btn.setAttribute('tabindex', isMatch ? '0' : '-1');
                        if (isMatch) {
                            btn.scrollIntoView({ block: 'nearest', inline: 'nearest' });
                        }
                    });
                }

                this.updateObjectiveVisibility();

                const toolbar = document.getElementById('assessment-toolbar');
                const offset = (toolbar ? toolbar.offsetHeight : 80) + 96;
                const top = Math.max(0, card.getBoundingClientRect().top + window.scrollY - offset);
                window.scrollTo({ top, behavior: 'smooth' });
            }

            updateObjectiveVisibility() {
                const cards = this.objectiveCards.length ? this.objectiveCards : Array.from(document.querySelectorAll(
                    '.objective-card'));
                const noResultsDiv = document.getElementById('no-results');
                let visibleCount = 0;

                if (this.activeDomainFilter === 'recap' || this.activeDomainFilter === 'diagram') {
                    cards.forEach(card => {
                        card.style.display = 'none';
                    });
                    if (noResultsDiv) {
                        noResultsDiv.style.display = 'none';
                    }
                    return;
                }

                cards.forEach(card => {
                    const cardDomain = card.getAttribute('data-domain');
                    const cardObjective = card.getAttribute('data-objective-id');
                    const matchesDomain = this.activeDomainFilter === 'all' ||
                        this.activeDomainFilter === 'recap' ||
                        this.activeDomainFilter === 'diagram' ||
                        cardDomain === this.activeDomainFilter;
                    const matchesObjective = this.activeObjectiveFilter === 'all' || cardObjective === this
                        .activeObjectiveFilter;

                    if (matchesDomain && matchesObjective) {
                        card.style.display = 'block';
                        visibleCount++;
                    } else {
                        card.style.display = 'none';
                    }
                });

                if (noResultsDiv) {
                    noResultsDiv.style.display = visibleCount === 0 ? 'block' : 'none';
                }
            }

            setupDomainOverviewAccordion() {
                if (!this.domainOverviewToggle) {
                    return;
                }
                this.domainOverviewToggle.addEventListener('click', () => {
                    this.domainChartCollapsed = !this.domainChartCollapsed;
                    this.updateDomainOverviewVisibility();
                });
            }

            setupPracticeSummaryAccordions() {
                const toggleButtons = document.querySelectorAll('[data-practice-summary-toggle]');
                toggleButtons.forEach((button) => {
                    button.addEventListener('click', () => {
                        const summaryBlock = button.closest('.practice-summary-block');
                        const summaryContent = summaryBlock ? summaryBlock.querySelector('.practice-summary-content') :
                            null;
                        if (!summaryBlock || !summaryContent) {
                            return;
                        }

                        const isExpanded = button.getAttribute('aria-expanded') !== 'false';
                        summaryBlock.classList.toggle('collapsed', isExpanded);
                        summaryContent.style.display = isExpanded ? 'none' : 'block';
                        button.setAttribute('aria-expanded', isExpanded ? 'false' : 'true');
                    });
                });
            }

            getColumnToggleConfig(columnKey) {
                const map = {
                    auditee: { label: 'Auditee', hiddenClass: 'auditee-hidden', switchId: 'toggle-auditee-column' },
                    auditor: { label: 'Auditor', hiddenClass: 'auditor-hidden', switchId: 'toggle-auditor-column' },
                    reference: { label: 'Reference', hiddenClass: 'reference-hidden', switchId: null },
                };
                return map[columnKey] || map.reference;
            }

            syncColumnToggleButton(button, columnKey, isHidden) {
                const { label: labelText } = this.getColumnToggleConfig(columnKey);
                const icon = button.querySelector('i');
                const label = button.querySelector('.column-toggle-text, .reference-toggle-text');
                if (icon) {
                    icon.classList.toggle('fa-eye', !isHidden);
                    icon.classList.toggle('fa-eye-slash', isHidden);
                }
                button.setAttribute('aria-pressed', isHidden ? 'false' : 'true');
                button.setAttribute('title', `${isHidden ? 'Show' : 'Hide'} ${labelText.toLowerCase()}`);
                if (label) {
                    label.textContent = `${isHidden ? 'Show' : 'Hide'} ${labelText}`;
                }
            }

            setupReferenceColumnToggles() {
                document.querySelectorAll('[data-column-toggle], [data-reference-toggle]').forEach((button) => {
                    button.addEventListener('click', () => {
                        const columnKey = button.getAttribute('data-column-toggle') || 'reference';
                        const { hiddenClass, switchId } = this.getColumnToggleConfig(columnKey);
                        const objectiveId = button.getAttribute('data-objective-id');
                        const level = button.getAttribute('data-level');
                        const assessmentSection = objectiveId && level
                            ? document.getElementById(`assessment-${objectiveId}-${level}`)
                            : button.closest('.capability-level-section')?.querySelector('.assessment-section');
                        const table = assessmentSection ? assessmentSection.querySelector('.assessment-table') : null;
                        if (!table) {
                            return;
                        }

                        const isHidden = table.classList.toggle(hiddenClass);
                        this.syncColumnToggleButton(button, columnKey, isHidden);
                        this.syncResizedTableWidth(table);
                        if (switchId) {
                            const switchEl = document.getElementById(switchId);
                            if (switchEl) {
                                switchEl.checked = Array.from(document.querySelectorAll('.assessment-table'))
                                    .some((tbl) => !tbl.classList.contains(hiddenClass));
                            }
                        }
                    });
                });
            }

            setupColumnSwitchToggle(switchId, columnKey) {
                const toggle = document.getElementById(switchId);
                if (!toggle) {
                    return;
                }
                const { hiddenClass } = this.getColumnToggleConfig(columnKey);
                toggle.addEventListener('change', () => {
                    const hideAll = !toggle.checked;
                    document.querySelectorAll('.assessment-table').forEach((table) => {
                        table.classList.toggle(hiddenClass, hideAll);
                        this.syncResizedTableWidth(table);
                    });
                    document.querySelectorAll(`[data-column-toggle="${columnKey}"]`).forEach((btn) => {
                        this.syncColumnToggleButton(btn, columnKey, hideAll);
                    });
                });
            }

            syncResizedTableWidth(table) {
                if (!table || table.style.tableLayout !== 'fixed') {
                    return;
                }
                const visibleThs = Array.from(table.querySelectorAll('thead th')).filter((th) => th.offsetParent !== null);
                const totalWidth = visibleThs.reduce((sum, th) => sum + th.getBoundingClientRect().width, 0);
                if (totalWidth > 0) {
                    table.style.width = `${Math.round(totalWidth)}px`;
                    table.style.minWidth = `${Math.round(totalWidth)}px`;
                }
            }

            bindColumnDragHandle(handle, onStart, onMove) {
                handle.addEventListener('pointerdown', (event) => {
                    if (event.button !== 0) return;
                    event.preventDefault();
                    event.stopPropagation();

                    const startX = event.clientX;
                    const state = onStart();
                    document.body.classList.add('is-col-resizing');

                    const handleMove = (moveEvent) => {
                        onMove(moveEvent.clientX - startX, state);
                    };
                    const handleUp = () => {
                        document.body.classList.remove('is-col-resizing');
                        window.removeEventListener('pointermove', handleMove);
                        window.removeEventListener('pointerup', handleUp);
                    };

                    window.addEventListener('pointermove', handleMove);
                    window.addEventListener('pointerup', handleUp);
                });
            }

            setupColumnResizers() {
                const lockTableWidths = (table, headerCells) => {
                    const visibleThs = headerCells.filter((cell) => cell.offsetParent !== null);
                    const widths = visibleThs.map((cell) => cell.getBoundingClientRect().width);
                    visibleThs.forEach((cell, idx) => {
                        cell.style.width = `${widths[idx]}px`;
                        cell.style.minWidth = `${widths[idx]}px`;
                    });
                    const totalW = widths.reduce((sum, w) => sum + w, 0);
                    table.style.tableLayout = 'fixed';
                    table.style.width = `${totalW}px`;
                    table.style.minWidth = `${totalW}px`;
                    return totalW;
                };

                document.querySelectorAll('.assessment-table').forEach((table) => {
                    const headerCells = Array.from(table.querySelectorAll('thead th'));

                    headerCells.forEach((th) => {
                        const handle = document.createElement('span');
                        handle.className = 'col-resize-handle';
                        handle.setAttribute('aria-hidden', 'true');
                        th.appendChild(handle);

                        this.bindColumnDragHandle(
                            handle,
                            () => ({
                                startTableW: lockTableWidths(table, headerCells),
                                startThW: th.getBoundingClientRect().width
                            }),
                            (deltaX, state) => {
                                const nextW = Math.max(55, Math.round(state.startThW + deltaX));
                                const nextTableW = Math.round(state.startTableW + (nextW - state.startThW));
                                th.style.width = `${nextW}px`;
                                th.style.minWidth = `${nextW}px`;
                                table.style.width = `${nextTableW}px`;
                                table.style.minWidth = `${nextTableW}px`;
                            }
                        );
                    });

                    const auditeeTh = table.querySelector('th.auditee-answer-column');
                    const subHeaderCells = Array.from(table.querySelectorAll('.auditee-subgrid-head > div'));
                    if (auditeeTh && subHeaderCells.length > 0) {
                        subHeaderCells.forEach((subCell, idx) => {
                            const subHandle = document.createElement('span');
                            subHandle.className = 'col-resize-handle col-resize-handle-sub';
                            subHandle.setAttribute('aria-hidden', 'true');
                            subCell.appendChild(subHandle);

                            this.bindColumnDragHandle(
                                subHandle,
                                () => ({
                                    startTableW: lockTableWidths(table, headerCells),
                                    subWidths: subHeaderCells.map((el) => el.getBoundingClientRect().width),
                                    startThW: auditeeTh.getBoundingClientRect().width
                                }),
                                (deltaX, state) => {
                                    const updatedSub = [...state.subWidths];
                                    const startSubW = updatedSub[idx];
                                    const nextSubW = Math.max(48, Math.round(startSubW + deltaX));
                                    updatedSub[idx] = nextSubW;
                                    const nextThW = Math.max(240, Math.round(state.startThW + (nextSubW - startSubW)));
                                    const nextTableW = Math.round(state.startTableW + (nextThW - state.startThW));

                                    table.style.setProperty('--auditee-cols', updatedSub.map((w) => `${w}px`).join(' '));
                                    auditeeTh.style.width = `${nextThW}px`;
                                    auditeeTh.style.minWidth = `${nextThW}px`;
                                    table.style.width = `${nextTableW}px`;
                                    table.style.minWidth = `${nextTableW}px`;
                                }
                            );
                        });
                    }
                });
            }

            updateDomainOverviewVisibility() {
                if (!this.domainChartWrapper || !this.domainChartContainer || !this.domainOverviewToggle) {
                    return;
                }
                if (!this.domainChartHasData) {
                    this.domainChartWrapper.style.display = 'none';
                    return;
                }
                this.domainChartWrapper.style.display = 'block';
                if (this.domainChartCollapsed) {
                    this.domainChartWrapper.classList.add('collapsed');
                    this.domainChartContainer.style.display = 'none';
                    this.domainOverviewToggle.setAttribute('aria-expanded', 'false');
                } else {
                    this.domainChartWrapper.classList.remove('collapsed');
                    this.domainChartContainer.style.display = 'block';
                    this.domainOverviewToggle.setAttribute('aria-expanded', 'true');
                }
            }

            setupBackToTopButton() {
                const backToTopBtn = document.getElementById('back-to-top-btn');
                if (!backToTopBtn) {
                    return;
                }
                backToTopBtn.addEventListener('click', () => {
                    window.scrollTo({
                        top: 0,
                        behavior: 'smooth'
                    });
                });
            }

            setupEvidenceListener() {
                document.addEventListener('evidenceAdded', (e) => {
                    if (e.detail && e.detail.judul_dokumen) {
                        const evidenceText = e.detail.judul_dokumen;
                        this.addEvidenceToLibrary(evidenceText, {
                            refresh: true
                        });
                    }
                });
            }

            buildAssessmentPayload() {
                const fieldPayload = this.collectFieldData();

                return {
                    assessmentData: this.levelScores,
                    notes: fieldPayload.notes,
                    evidence: fieldPayload.evidence,
                    evidenceNames: fieldPayload.evidenceNames
                };
            }

            setupAutosave() {
                if (!this.canManageAssessment || this.autosaveTimerId) {
                    return;
                }

                this.autosaveTimerId = window.setInterval(() => {
                    if (!this.canManageAssessment || !this.assessmentLoaded || this.status === 'finished' || this.isSaving) {
                        return;
                    }
                    const currentSnapshot = JSON.stringify(this.buildAssessmentPayload());
                    if (currentSnapshot === this.lastSavedSnapshot) {
                        return;
                    }
                    this.saveAssessment(false, { silent: true });
                }, 30000);
            }

            async saveAssessment(submitSelfAssessment = false, { silent = false } = {}) {
                if (!this.canManageAssessment || this.status === 'finished' || this.isSaving) return;

                const serialized = JSON.stringify(this.buildAssessmentPayload());
                this.isSaving = true;

                if (!silent) {
                    this.showLoading(submitSelfAssessment ? 'Submitting self-assessment...' : 'Collecting assessment data...', 0);
                }

                try {
                    if (!silent) {
                        await new Promise(resolve => setTimeout(resolve, 100));
                        this.updateLoadingProgress('Building payload...', 40);
                        this.updateLoadingProgress('Saving to server...', 60);
                    }

                    const targetUrl = (submitSelfAssessment && window.SELF_ASSESSMENT_SUBMIT_URL)
                        ? window.SELF_ASSESSMENT_SUBMIT_URL
                        : (window.ASSESSMENT_SAVE_URL || `/assessment/${this.currentEvalId}/save`);

                    const response = await fetch(targetUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute(
                                'content')
                        },
                        body: serialized
                    });

                    if (!silent) {
                        this.updateLoadingProgress('Processing response...', 90);
                    }
                    const result = await response.json();

                    if (response.ok) {
                        this.lastSavedSnapshot = serialized;
                        if (window.IS_SELF_ASSESSMENT_MODE) {
                            window.SELF_ASSIGNMENT_SUBMITTED = result.status === 'submitted';
                            if (result.status_label) {
                                const pill = document.getElementById('self-assessment-status-pill');
                                if (pill) {
                                    pill.textContent = result.status_label;
                                    pill.className = `badge ${result.status === 'submitted' ? 'bg-success' : 'bg-warning text-dark'} px-3 py-2 rounded-pill`;
                                }
                                const boardStatusBadge = document.querySelector('[data-peer-self-status-badge]');
                                if (boardStatusBadge) {
                                    boardStatusBadge.textContent = result.status_label;
                                    boardStatusBadge.className = `badge rounded-pill ${result.status === 'submitted' ? 'bg-success' : 'bg-warning text-dark'}`;
                                }
                            }
                            this.updateAllGamoProgressUI();
                        }
                        if (silent) {
                            const timeLabel = new Date().toLocaleTimeString('id-ID', {
                                hour: '2-digit',
                                minute: '2-digit'
                            });
                            this.showNotification(`Tersimpan otomatis (${timeLabel})`, 'success', {
                                id: 'autosave-notification',
                                duration: 3500
                            });
                        } else {
                            this.updateLoadingProgress('Saved successfully!', 100);
                            setTimeout(() => {
                                this.hideLoading();
                                this.showNotification(result.message || 'Assessment saved successfully!', 'success');
                            }, 500);
                        }
                    } else {
                        if (!silent) this.hideLoading();
                        this.showNotification(
                            silent ? 'Autosave gagal, silakan simpan manual.' : (result.message || 'Failed to save assessment'),
                            'error',
                            silent ? { id: 'autosave-notification', duration: 5000 } : {}
                        );
                    }
                } catch (error) {
                    console.error('Save error:', error);
                    if (!silent) this.hideLoading();
                    this.showNotification(
                        silent ? 'Autosave gagal, periksa koneksi Anda.' : 'Failed to save assessment',
                        'error',
                        silent ? { id: 'autosave-notification', duration: 5000 } : {}
                    );
                } finally {
                    this.isSaving = false;
                }
            }

            async loadAssessment(triggeredManually = false) {
                const showLoadingFn = triggeredManually ? this.showLoading.bind(this) : this.showCornerLoading.bind(
                    this);
                const updateProgressFn = triggeredManually ? this.updateLoadingProgress.bind(this) : this
                    .updateCornerProgress.bind(this);
                const hideLoadingFn = triggeredManually ? this.hideLoading.bind(this) : this.hideCornerLoading.bind(
                    this);

                showLoadingFn('Fetching assessment data...', 5);

                try {
                    updateProgressFn('Requesting data from server...', 15);

                    const loadUrl = window.ASSESSMENT_LOAD_URL || `/assessment/${this.currentEvalId}/load`;
                    const response = await fetch(loadUrl, {
                        method: 'GET',
                        headers: {
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute(
                                'content')
                        }
                    });

                    const result = await response.json();

                    if (!response.ok || !result.data) {
                        hideLoadingFn();
                        if (triggeredManually) {
                            this.showNotification(result.message || 'Failed to load assessment', 'error');
                        }
                        return;
                    }

                    const data = result.data;
                    updateProgressFn('Resetting assessment fields...', 30);
                    this.resetAssessmentFields();

                    const aggregatedEvidence = {};
                    const aggregatedNotes = {};
                    const payloadKeys = new Set();
                    if (data.notes) {
                        Object.keys(data.notes).forEach(key => payloadKeys.add(key));
                    }
                    if (data.evidence) {
                        Object.keys(data.evidence).forEach(key => payloadKeys.add(key));
                    }

                    payloadKeys.forEach(activityId => {
                        const parsed = this.parseNotePayload(
                            data.notes ? data.notes[activityId] : null,
                            data.evidence ? data.evidence[activityId] : null
                        );
                        if (parsed.evidence !== undefined) {
                            aggregatedEvidence[activityId] = parsed.evidence || '';
                        }
                        if (parsed.note !== undefined) {
                            aggregatedNotes[activityId] = parsed.note || '';
                        }
                    });
                    const activityEntries = data.activityData ? Object.entries(data.activityData) : [];

                    activityEntries.forEach(([activityId, entry]) => {
                        const parsed = this.parseNotePayload(entry.notes, entry.evidence);
                        if (parsed.evidence !== undefined) {
                            aggregatedEvidence[activityId] = parsed.evidence || '';
                        }
                        if (parsed.note !== undefined) {
                            aggregatedNotes[activityId] = parsed.note || '';
                        }
                    });

                    updateProgressFn('Applying evidence and notes...', 55);
                    Object.entries(aggregatedEvidence).forEach(([activityId, evidenceValue]) => {
                        const textarea = this.elementCache.evidenceInputs.get(activityId);
                        if (textarea) {
                            textarea.value = evidenceValue || '';
                            this.updateEvidenceDisplay(activityId, evidenceValue || '');
                        }
                        const meta = this.getActivityMeta(activityId);
                        if (meta) {
                            this.setActivityEvidence(meta.objectiveId, meta.level, activityId, evidenceValue ||
                                '');
                        }
                        this.addEvidenceToLibrary(evidenceValue, {
                            refresh: false
                        });
                    });

                    Object.entries(aggregatedNotes).forEach(([activityId, noteValue]) => {
                        const textarea = this.elementCache.noteInputs.get(activityId);
                        if (textarea) {
                            textarea.value = noteValue || '';
                        }
                        const meta = this.getActivityMeta(activityId);
                        if (meta) {
                            this.setActivityNote(meta.objectiveId, meta.level, activityId, noteValue || '');
                        }
                    });

                    updateProgressFn('Building evidence dropdowns...', 70);
                    await this.refreshEvidenceDropdowns();

                    updateProgressFn('Applying ratings...', 85);
                    activityEntries.forEach(([activityId, entry]) => {
                        const objectiveId = entry.objective_id;
                        const capabilityLevel = entry.capability_lvl;
                        const levelAchieved = entry.level_achieved;
                        const ratingSelect = this.elementCache.ratingSelects.get(activityId);

                        if (ratingSelect) {
                            ratingSelect.value = levelAchieved || '';
                        }

                        if (objectiveId && capabilityLevel) {
                            this.setActivityRating(objectiveId, capabilityLevel, activityId, levelAchieved);
                            if (entry.evidence) {
                                this.setActivityEvidence(objectiveId, capabilityLevel, activityId, entry
                                    .evidence);
                            }
                            if (entry.notes) {
                                this.setActivityNote(objectiveId, capabilityLevel, activityId, entry.notes);
                            }
                        }

                        this.updateActivityScore(activityId, levelAchieved);
                    });

                    updateProgressFn('Finalizing calculations...', 95);
                    await this.updateAllCalculationsParallel();

                    updateProgressFn('Complete!', 100);
                    hideLoadingFn();

                    this.updateReadOnlyDisplays();
                    this.syncAuditeeApplyButtons();

                    // Keep read-only access locked after data is loaded.
                    if (!this.canManageAssessment) {
                        this.setActionButtonsDisabled(true);
                        this.lockInterface();
                    }

                    this.assessmentLoaded = true;
                    this.lastSavedSnapshot = JSON.stringify(this.buildAssessmentPayload());

                    if (triggeredManually) {
                        this.showNotification('Assessment loaded successfully!', 'success');
                    }
                } catch (error) {
                    console.error('Load error:', error);
                    hideLoadingFn();
                    if (triggeredManually) {
                        this.showNotification('Failed to load assessment', 'error');
                    }
                }
            }

            async populateAssessmentDataParallel(data) {
                this.levelScores = {};
                this.objectiveCapabilityLevels = {};
                this.objectiveDisplayMetrics = {};
                this.initializeEvidenceLibrary();

                const allSelects = document.querySelectorAll('.activity-rating-select');
                const allTextareas = document.querySelectorAll('.assessment-textarea');
                const chunkSize = 25; // Smaller chunks = more responsive

                // Clear rating selects in small chunks to keep the UI responsive
                for (let i = 0; i < allSelects.length; i += chunkSize) {
                    const chunk = Array.from(allSelects).slice(i, i + chunkSize);
                    chunk.forEach(select => select.value = '');
                    await new Promise(resolve => requestAnimationFrame(() => setTimeout(resolve, 0)));
                }

                // Clear textareas in small chunks
                for (let i = 0; i < allTextareas.length; i += chunkSize) {
                    const chunk = Array.from(allTextareas).slice(i, i + chunkSize);
                    chunk.forEach(textarea => textarea.value = '');
                    await new Promise(resolve => requestAnimationFrame(() => setTimeout(resolve, 0)));
                }

                this.updateCornerProgress('Initializing scores...', 55);
                const objectiveCards = document.querySelectorAll('.objective-card');
                for (const card of objectiveCards) {
                    const objectiveId = card.getAttribute('data-objective-id');
                    const levelSections = card.querySelectorAll('.capability-level-section');

                    levelSections.forEach(section => {
                        const level = parseInt(section.getAttribute('data-level'));
                        this.initializeLevelScore(objectiveId, level);

                        const activityInputs = section.querySelectorAll('.activity-rating-select');
                        activityInputs.forEach(input => {
                            const activityId = input.getAttribute('data-activity-id');
                            this.levelScores[objectiveId][level].activities[activityId] = 0;
                        });
                    });
                    await new Promise(resolve => requestAnimationFrame(() => setTimeout(resolve, 0)));
                }

                this.updateCornerProgress('Loading notes and evidence...', 65);
                if (data.notes || data.evidence) {
                    const activityIds = new Set();
                    if (data.notes) Object.keys(data.notes).forEach(id => activityIds.add(id));
                    if (data.evidence) Object.keys(data.evidence).forEach(id => activityIds.add(id));

                    const activityIdsArray = Array.from(activityIds);
                    for (let i = 0; i < activityIdsArray.length; i += chunkSize) {
                        const chunk = activityIdsArray.slice(i, i + chunkSize);

                        chunk.forEach(activityId => {
                            const parsedNotes = this.parseNotePayload(
                                data.notes ? data.notes[activityId] : null,
                                data.evidence ? data.evidence[activityId] : null
                            );

                            // Use cached elements instead of querySelector
                            const evidenceField = this.elementCache.evidenceInputs.get(activityId);
                            const noteField = this.elementCache.noteInputs.get(activityId);
                            if (evidenceField) {
                                evidenceField.value = parsedNotes.evidence || '';
                                this.updateEvidenceDisplay(activityId, parsedNotes.evidence || '');
                            }
                            if (noteField) noteField.value = parsedNotes.note || '';
                            this.addEvidenceToLibrary(parsedNotes.evidence, {
                                refresh: false
                            });
                        });

                        await new Promise(resolve => requestAnimationFrame(() => setTimeout(resolve, 0)));
                    }
                }

                this.updateCornerProgress('Loading activity ratings...', 75);
                if (data.activityData) {
                    const activityIds = Object.keys(data.activityData);
                    const totalActivities = activityIds.length;

                    for (let i = 0; i < activityIds.length; i += chunkSize) {
                        const chunk = activityIds.slice(i, i + chunkSize);

                        chunk.forEach(activityId => {
                            const activityData = data.activityData[activityId];
                            const levelAchieved = activityData.level_achieved;
                            const capabilityLevel = activityData.capability_lvl;
                            const objectiveId = activityData.objective_id;

                            const ratingSelect = document.querySelector(
                                `select.activity-rating-select[data-activity-id="${activityId}"]`);
                            if (ratingSelect && objectiveId && capabilityLevel) {
                                ratingSelect.value = levelAchieved;

                                if (this.levelScores[objectiveId] && this.levelScores[objectiveId][
                                        capabilityLevel
                                    ]) {
                                    this.levelScores[objectiveId][capabilityLevel].activities[activityId] = this
                                        .getRatingValue(levelAchieved);

                                    if (activityData.notes || activityData.evidence) {
                                        const parsedNotes = this.parseNotePayload(activityData.notes,
                                            activityData.evidence);
                                        this.levelScores[objectiveId][capabilityLevel].evidence[activityId] =
                                            parsedNotes.evidence || '';
                                        this.levelScores[objectiveId][capabilityLevel].notes[activityId] =
                                            parsedNotes.note || '';
                                        this.addEvidenceToLibrary(parsedNotes.evidence, {
                                            refresh: false
                                        });
                                    }

                                    this.updateActivityScore(activityId, levelAchieved);
                                }
                            }
                        });

                        const progress = 75 + Math.round((i / totalActivities) * 15);
                        this.updateCornerProgress(
                            `Loading: ${Math.min(i + chunk.length, totalActivities)}/${totalActivities} activities`,
                            progress);

                        await new Promise(resolve => requestAnimationFrame(() => setTimeout(resolve, 0)));
                    }
                }

                this.updateCornerProgress('Refreshing dropdowns...', 92);
                await this.refreshEvidenceDropdownsParallel();

                this.updateCornerProgress('Calculating scores...', 96);
                await this.updateAllCalculationsParallel();
            }

            async populateAssessmentData(data) {
                this.levelScores = {};
                this.objectiveCapabilityLevels = {};
                this.objectiveDisplayMetrics = {};
                this.initializeEvidenceLibrary();

                const allSelects = document.querySelectorAll('.activity-rating-select');
                const allTextareas = document.querySelectorAll('.assessment-textarea');
                const chunkSize = 100;

                // Clear fields in chunks to avoid blocking the UI
                for (let i = 0; i < allSelects.length; i += chunkSize) {
                    const chunk = Array.from(allSelects).slice(i, i + chunkSize);
                    chunk.forEach(select => select.value = '');
                    if (i % 200 === 0) {
                        await new Promise(resolve => setTimeout(resolve, 0));
                    }
                }

                for (let i = 0; i < allTextareas.length; i += chunkSize) {
                    const chunk = Array.from(allTextareas).slice(i, i + chunkSize);
                    chunk.forEach(textarea => textarea.value = '');
                    if (i % 200 === 0) {
                        await new Promise(resolve => setTimeout(resolve, 0));
                    }
                }

                const objectiveCards = document.querySelectorAll('.objective-card');
                objectiveCards.forEach(card => {
                    const objectiveId = card.getAttribute('data-objective-id');
                    const levelSections = card.querySelectorAll('.capability-level-section');

                    levelSections.forEach(section => {
                        const level = parseInt(section.getAttribute('data-level'));
                        this.initializeLevelScore(objectiveId, level);

                        const activityInputs = section.querySelectorAll('.activity-rating-select');
                        const activityIds = new Set();
                        activityInputs.forEach(input => {
                            const activityId = input.getAttribute('data-activity-id');
                            activityIds.add(activityId);
                        });

                        activityIds.forEach(activityId => {
                            this.levelScores[objectiveId][level].activities[activityId] = 0;
                        });
                    });
                });

                if (data.notes) {
                    const activityIds = new Set();
                    Object.keys(data.notes).forEach(id => activityIds.add(id));

                    activityIds.forEach(activityId => {
                        const parsedNotes = this.parseNotePayload(
                            data.notes ? data.notes[activityId] : null,
                            null // No evidence field anymore
                        );

                        const noteField = document.querySelector(
                            `textarea.note-input[data-activity-id="${activityId}"]`);
                        if (noteField) {
                            noteField.value = parsedNotes.note || '';
                        }
                    });
                }

                if (data.activityData) {
                    const activityIds = Object.keys(data.activityData);
                    const totalActivities = activityIds.length;
                    const chunkSize = 50;

                    for (let i = 0; i < activityIds.length; i += chunkSize) {
                        const chunk = activityIds.slice(i, i + chunkSize);

                        chunk.forEach(activityId => {
                            const activityData = data.activityData[activityId];
                            const levelAchieved = activityData.level_achieved;
                            const capabilityLevel = activityData.capability_lvl;
                            const objectiveId = activityData.objective_id;

                            const ratingSelect = document.querySelector(
                                `select.activity-rating-select[data-activity-id="${activityId}"]`);
                            if (ratingSelect && objectiveId && capabilityLevel) {
                                ratingSelect.value = levelAchieved;

                                if (this.levelScores[objectiveId] && this.levelScores[objectiveId][
                                        capabilityLevel
                                    ]) {
                                    this.levelScores[objectiveId][capabilityLevel].activities[activityId] = this
                                        .getRatingValue(levelAchieved);

                                    if (activityData.notes) {
                                        const parsedNotes = this.parseNotePayload(activityData.notes,
                                            null); // No evidence field anymore
                                        this.levelScores[objectiveId][capabilityLevel].notes[activityId] =
                                            parsedNotes.note || '';
                                    }

                                    this.updateActivityScore(activityId, levelAchieved);
                                }
                            }
                        });

                        const progress = 70 + Math.round((i / totalActivities) * 20);
                        this.updateLoadingProgress(`Loading activities: ${i + chunk.length}/${totalActivities}`,
                            progress);

                        await new Promise(resolve => setTimeout(resolve, 0));
                    }
                }

                this.updateLoadingProgress('Refreshing dropdowns...', 92);
                await this.refreshEvidenceDropdowns();

                this.updateLoadingProgress('Calculating scores...', 96);
                await this.updateAllCalculations();
            }

            async updateAllCalculationsParallel() {
                const objectiveCards = document.querySelectorAll('.objective-card');
                const cardsArray = Array.from(objectiveCards);

                for (let i = 0; i < cardsArray.length; i++) {
                    const card = cardsArray[i];
                    const objectiveId = card.getAttribute('data-objective-id');
                    const levelSections = card.querySelectorAll('.capability-level-section');

                    levelSections.forEach(section => {
                        const level = parseInt(section.getAttribute('data-level'));
                        this.updateLevelCapability(objectiveId, level);
                        this.checkLevelLock(objectiveId, level);
                    });

                    this.updateObjectiveCapabilityLevel(objectiveId);

                    // Yield every 3 objectives for smoother interaction
                    if (i % 3 === 0) {
                        await new Promise(resolve => requestAnimationFrame(() => setTimeout(resolve, 0)));
                    }
                }

                this.updateAllGamoProgressUI();
                this.updateDomainChart(this.activeDomainFilter);
            }

            async updateAllCalculations() {
                const objectiveCards = document.querySelectorAll('.objective-card');
                const cardsArray = Array.from(objectiveCards);

                for (let i = 0; i < cardsArray.length; i++) {
                    const card = cardsArray[i];
                    const objectiveId = card.getAttribute('data-objective-id');
                    const levelSections = card.querySelectorAll('.capability-level-section');

                    levelSections.forEach(section => {
                        const level = parseInt(section.getAttribute('data-level'));
                        this.updateLevelCapability(objectiveId, level);
                        this.checkLevelLock(objectiveId, level);
                    });

                    // Update overall objective capability level
                    this.updateObjectiveCapabilityLevel(objectiveId);

                    // Yield setiap 5 objectives
                    if (i % 5 === 0) {
                        await new Promise(resolve => setTimeout(resolve, 0));
                    }
                }

                this.updateAllGamoProgressUI();
                this.updateDomainChart(this.activeDomainFilter);
            }

            collectFieldData() {
                const notes = {};
                const evidence = {};
                const evidenceNames = {};

                document.querySelectorAll('.assessment-textarea[data-activity-id]').forEach(field => {
                    const activityId = field.getAttribute('data-activity-id');
                    const fieldType = field.getAttribute('data-field-type');
                    const value = field.value.trim();

                    if (!value) {
                        return;
                    }

                    if (fieldType === 'note') {
                        notes[activityId] = value;
                    } else {
                        evidence[activityId] = value;
                        // Build evidenceNames array: Split by newline and trim each line
                        evidenceNames[activityId] = value.split('\n')
                            .map(line => line.trim())
                            .filter(item => item.length > 0);
                    }
                });

                return {
                    notes,
                    evidence,
                    evidenceNames
                };
            }

            escapeHtml(value) {
                if (value === null || value === undefined) {
                    return '';
                }
                return String(value)
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#039;');
            }

            showNotification(message, type = 'info', { id = null, duration = 5000 } = {}) {
                if (id) {
                    document.getElementById(id)?.remove();
                }

                const notification = document.createElement('div');
                if (id) {
                    notification.id = id;
                }
                notification.className =
                    `alert alert-${type === 'error' ? 'danger' : type} alert-dismissible fade show position-fixed`;
                notification.style.cssText = 'top: 20px; right: 20px; z-index: 9999; min-width: 300px;';
                notification.innerHTML = `
            ${message}
            <button type="button" class="btn-close" aria-label="Close"></button>
        `;
                notification.querySelector('.btn-close')?.addEventListener('click', () => notification.remove());

                document.body.appendChild(notification);

                setTimeout(() => {
                    if (notification.parentNode) {
                        notification.remove();
                    }
                }, duration);
            }

            setupDomainFiltering() {
                const filterButtons = document.querySelectorAll('.domain-tab');
                this.objectiveCards = this.objectiveCards.length ? this.objectiveCards : Array.from(document
                    .querySelectorAll('.objective-card'));
                filterButtons.forEach(button => {
                    button.addEventListener('click', () => {
                        filterButtons.forEach(btn => btn.classList.remove('active'));
                        button.classList.add('active');

                        const selectedDomain = button.getAttribute('data-domain');
                        this.activeDomainFilter = selectedDomain;
                        this.activeObjectiveFilter = 'all';
                        this.renderObjectiveFilterTabs(selectedDomain);
                        this.updateObjectiveVisibility();
                        this.updateDomainChart(selectedDomain);
                    });
                });

                this.renderObjectiveFilterTabs(this.activeDomainFilter);
                this.updateObjectiveVisibility();

                document.addEventListener('click', (event) => {
                    const jumpBtn = event.target.closest('.js-jump-gamo-btn[data-jump-gamo]');
                    if (!jumpBtn) return;
                    this.jumpToObjective(jumpBtn.getAttribute('data-jump-gamo'));
                });
            }

            setupAssessmentToggles() {
                const toggleButtons = document.querySelectorAll('.toggle-level-details');

                toggleButtons.forEach(button => {
                    button.addEventListener('click', () => {
                        const objectiveId = button.getAttribute('data-objective-id');
                        const level = button.getAttribute('data-level');
                        const assessmentSection = document.getElementById(
                            `assessment-${objectiveId}-${level}`);
                        const icon = button.querySelector('.toggle-icon');
                        const text = button.querySelector('.toggle-text');

                        if (text.textContent === 'Locked') {
                            return;
                        }

                        if (assessmentSection.style.display === 'none' || !assessmentSection.style
                            .display) {
                            assessmentSection.style.display = 'block';
                            assessmentSection.style.animation = 'slideDown 0.3s ease-out';
                            icon.classList.remove('fa-chevron-down');
                            icon.classList.add('fa-chevron-up');
                            text.textContent = 'Hide Assessment';
                        } else {
                            assessmentSection.style.display = 'none';
                            icon.classList.remove('fa-chevron-up');
                            icon.classList.add('fa-chevron-down');
                            text.textContent = 'Show Assesment';
                        }
                    });
                });
            }

            setupActivityRating() {
                const ratingInputs = document.querySelectorAll('.activity-rating-select');
                const noteTextareas = document.querySelectorAll('.note-input');

                ratingInputs.forEach(select => {
                    select.addEventListener('change', () => {
                        const activityId = select.getAttribute('data-activity-id');
                        const objectiveId = select.getAttribute('data-objective-id');
                        const level = parseInt(select.getAttribute('data-level'));
                        const rating = select.value;

                        if (rating) {
                            this.setActivityRating(objectiveId, level, activityId, rating);
                            this.updateActivityScore(activityId, rating);
                        } else {
                            this.clearActivityRating(objectiveId, level, activityId);
                            this.updateActivityScore(activityId, null);
                        }
                        this.updateLevelCapability(objectiveId, level);
                        this.checkAllLevelLocks(objectiveId);
                        this.updateObjectiveProgress(objectiveId);
                    });
                });

                noteTextareas.forEach(textarea => {
                    textarea.addEventListener('input', () => {
                        const activityId = textarea.getAttribute('data-activity-id');
                        const objectiveId = textarea.getAttribute('data-objective-id');
                        const level = parseInt(textarea.getAttribute('data-level'));
                        const note = textarea.value;

                        this.setActivityNote(objectiveId, level, activityId, note);
                    });
                });

                // Evidence Inputs (Hidden but updated by modal)
                const evidenceTextareas = document.querySelectorAll('.evidence-input');
                evidenceTextareas.forEach(textarea => {
                    textarea.addEventListener('input', () => {
                        const activityId = textarea.getAttribute('data-activity-id');
                        const objectiveId = textarea.getAttribute('data-objective-id');
                        const level = parseInt(textarea.getAttribute('data-level'));
                        const evidence = textarea.value;

                        this.setActivityEvidence(objectiveId, level, activityId, evidence);
                    });
                });

                // Evidence Dropdowns (History) - Click triggers modal
                const evidenceSelects = document.querySelectorAll('.evidence-history-select');
                evidenceSelects.forEach(select => {
                    select.addEventListener('click', (e) => {
                        e.preventDefault();
                        const activityId = select.getAttribute('data-activity-id');
                        this.openEvidenceModal(activityId);
                    });
                    // Prevent actual selection change, act as button
                    select.addEventListener('change', (e) => {
                        e.preventDefault();
                        select.value = '';
                    });
                });

                const modalTriggers = document.querySelectorAll('.evidence-modal-trigger');
                modalTriggers.forEach(btn => {
                    btn.addEventListener('click', () => {
                        const activityId = btn.getAttribute('data-activity-id');
                        this.openEvidenceModal(activityId);
                    });
                });
            }

            setupAuditeeBoardControls() {
                const boardBody = document.getElementById('auditee-board-body');
                const boardToggle = document.getElementById('auditee-board-toggle');
                if (boardBody && boardToggle) {
                    const storageKey = 'assessment.auditeeBoardCollapsed';
                    const syncToggle = (expanded) => {
                        boardBody.classList.toggle('show', expanded);
                        boardToggle.setAttribute('aria-expanded', expanded ? 'true' : 'false');
                        const icon = boardToggle.querySelector('i');
                        const label = boardToggle.querySelector('span');
                        if (icon) {
                            icon.className = `fas ${expanded ? 'fa-chevron-up' : 'fa-chevron-down'} me-1`;
                        }
                        if (label) {
                            label.textContent = expanded ? 'Sembunyikan' : 'Tampilkan';
                        } else {
                            boardToggle.textContent = expanded ? 'Sembunyikan' : 'Tampilkan';
                        }
                    };
                    syncToggle(localStorage.getItem(storageKey) !== '1');
                    boardToggle.addEventListener('click', (event) => {
                        event.preventDefault();
                        const nextExpanded = !boardBody.classList.contains('show');
                        localStorage.setItem(storageKey, nextExpanded ? '0' : '1');
                        syncToggle(nextExpanded);
                    });
                }

                const viewTabs = Array.from(document.querySelectorAll('.auditee-view-tab[data-auditee-view]'));
                const perUserPanel = document.getElementById('auditee-panel-per-user');
                const matrixPanel = document.getElementById('auditee-panel-gamo-matrix');
                if (viewTabs.length && perUserPanel && matrixPanel) {
                    const viewStorageKey = 'assessment.auditeeBoardView';
                    const applyView = (viewName) => {
                        const isMatrix = viewName === 'gamo-matrix';
                        perUserPanel.hidden = isMatrix;
                        matrixPanel.hidden = !isMatrix;
                        viewTabs.forEach((tab) => {
                            const selected = tab.getAttribute('data-auditee-view') === (isMatrix ? 'gamo-matrix' : 'per-auditee');
                            tab.classList.toggle('active', selected);
                            tab.setAttribute('aria-selected', selected ? 'true' : 'false');
                            tab.setAttribute('tabindex', selected ? '0' : '-1');
                        });
                    };

                    const savedView = localStorage.getItem(viewStorageKey);
                    applyView(savedView === 'gamo-matrix' ? 'gamo-matrix' : 'per-auditee');

                    viewTabs.forEach((tab, index) => {
                        tab.addEventListener('click', () => {
                            const nextView = tab.getAttribute('data-auditee-view') || 'per-auditee';
                            localStorage.setItem(viewStorageKey, nextView);
                            applyView(nextView);
                        });
                        tab.addEventListener('keydown', (event) => {
                            let nextIndex = null;
                            if (event.key === 'ArrowRight') nextIndex = (index + 1) % viewTabs.length;
                            else if (event.key === 'ArrowLeft') nextIndex = (index - 1 + viewTabs.length) % viewTabs.length;
                            else if (event.key === 'Home') nextIndex = 0;
                            else if (event.key === 'End') nextIndex = viewTabs.length - 1;
                            if (nextIndex !== null) {
                                event.preventDefault();
                                const targetTab = viewTabs[nextIndex];
                                const nextView = targetTab.getAttribute('data-auditee-view') || 'per-auditee';
                                localStorage.setItem(viewStorageKey, nextView);
                                applyView(nextView);
                                targetTab.focus();
                            }
                        });
                    });
                }
            }

            syncPeerSelfBoard() {
                const selfRow = document.querySelector('[data-peer-self-row]');
                if (!selfRow) {
                    return;
                }

                const isSelfSubmitted = Boolean(window.SELF_ASSIGNMENT_SUBMITTED);
                let totalRated = 0;
                let totalActivities = 0;
                let selfCompletedGamos = 0;
                const selfProgressByGamo = {};

                selfRow.querySelectorAll('[data-peer-self-pill]').forEach((pill) => {
                    const objId = pill.getAttribute('data-peer-self-pill');
                    if (!objId) return;
                    const progress = this.objectiveProgressMap[objId] || this.calculateObjectiveProgress(objId);
                    const boardStatus = isSelfSubmitted
                        ? 'complete'
                        : (progress.rated > 0 ? 'in_progress' : 'not_started');
                    const boardMeta = boardStatus === 'complete'
                        ? { status: 'complete', statusLabel: 'Submitted', statusClass: 'gamo-status-complete' }
                        : boardStatus === 'in_progress'
                            ? { status: 'in_progress', statusLabel: 'Draft', statusClass: 'gamo-status-in-progress' }
                            : { status: 'not_started', statusLabel: 'Belum Dinilai', statusClass: 'gamo-status-not-started' };
                    const boardProgress = { ...progress, ...boardMeta };

                    selfProgressByGamo[objId] = boardProgress;
                    totalRated += progress.rated;
                    totalActivities += progress.total;
                    if (boardStatus === 'complete') {
                        selfCompletedGamos++;
                    }
                    this.applyProgressPillState(pill, objId, boardProgress, { showCheckMark: isSelfSubmitted });
                });

                const summaryPercent = totalActivities > 0
                    ? Math.round(Math.min(100, (totalRated / totalActivities) * 100))
                    : 0;
                const textEl = selfRow.querySelector('[data-peer-self-summary-text]');
                if (textEl) textEl.textContent = `${totalRated} / ${totalActivities} activity`;
                const pctEl = selfRow.querySelector('[data-peer-self-summary-percent]');
                if (pctEl) pctEl.textContent = `${summaryPercent}%`;
                const progressBarWrap = selfRow.querySelector('[data-peer-self-summary-progressbar]');
                if (progressBarWrap) progressBarWrap.setAttribute('aria-valuenow', String(summaryPercent));
                const barEl = selfRow.querySelector('[data-peer-self-summary-bar]');
                if (barEl) {
                    barEl.style.width = `${summaryPercent}%`;
                    barEl.classList.remove('bg-success', 'bg-warning', 'bg-secondary');
                    barEl.classList.add(
                        isSelfSubmitted || (totalActivities > 0 && totalRated >= totalActivities)
                            ? 'bg-success'
                            : (totalRated > 0 ? 'bg-warning' : 'bg-secondary')
                    );
                }

                document.querySelectorAll('[data-peer-self-matrix-cell]').forEach((cellEl) => {
                    const objId = cellEl.getAttribute('data-peer-self-matrix-cell');
                    const progress = selfProgressByGamo[objId];
                    if (!progress) return;
                    const userName = cellEl.getAttribute('data-peer-self-user') || '';
                    const pill = cellEl.querySelector('.gamo-matrix-pill');
                    if (!pill) return;

                    pill.classList.remove('gamo-status-not-started', 'gamo-status-in-progress', 'gamo-status-complete');
                    pill.classList.add(progress.statusClass);

                    const indicator = pill.querySelector('.gamo-matrix-indicator');
                    if (indicator) {
                        if (progress.status === 'complete') {
                            indicator.textContent = '✓';
                        } else {
                            indicator.innerHTML = '<span class="gamo-progress-dot"></span>';
                        }
                    }

                    const countEl = pill.querySelector('.gamo-progress-count');
                    if (countEl) {
                        countEl.textContent = `${progress.rated}/${progress.total}`;
                    }

                    const levelsText = progress.unlockedLevels.length
                        ? `Level ${progress.unlockedLevels.join(', ')}`
                        : 'Level terbuka';
                    const tip = progress.status === 'complete'
                        ? `${userName} · ${objId}: Submitted (${progress.rated}/${progress.total} activity pada ${levelsText})`
                        : progress.status === 'in_progress'
                            ? `${userName} · ${objId}: Draft (${progress.rated}/${progress.total} activity, ${progress.percent}% pada ${levelsText})`
                            : `${userName} · ${objId}: Belum dimulai (0/${progress.total} activity pada ${levelsText})`;
                    pill.setAttribute('title', tip);
                    pill.setAttribute('aria-label', tip);
                });

                let completedGamosAnyUser = 0;
                document.querySelectorAll('[data-peer-matrix-total-row]').forEach((totalCell) => {
                    const objId = totalCell.getAttribute('data-peer-matrix-total-row');
                    const otherCompleted = Number(totalCell.getAttribute('data-other-completed') || 0);
                    const otherPartial = Number(totalCell.getAttribute('data-other-partial') || 0);
                    const rowAssigned = Number(totalCell.getAttribute('data-row-assigned') || 0);
                    const selfAssigned = totalCell.getAttribute('data-self-assigned') === '1';
                    const selfStatus = selfAssigned && selfProgressByGamo[objId]
                        ? selfProgressByGamo[objId].status
                        : null;

                    const completed = otherCompleted + (selfStatus === 'complete' ? 1 : 0);
                    const partial = otherPartial + (selfStatus === 'in_progress' ? 1 : 0);
                    if (completed > 0) {
                        completedGamosAnyUser++;
                    }
                    if (!selfAssigned || rowAssigned === 0) {
                        return;
                    }

                    const wrap = totalCell.firstElementChild;
                    if (!wrap) return;
                    const countColor = completed === rowAssigned
                        ? 'text-success'
                        : (completed > 0 || partial > 0 ? 'text-dark' : 'text-muted');
                    const tip = `${objId}: ${completed} submitted, ${partial} draft dari ${rowAssigned} user ditugaskan`;
                    wrap.setAttribute('title', tip);
                    wrap.innerHTML = `<span><span class="fw-bold ${countColor}">${completed}</span><span class="text-muted small">/${rowAssigned}</span></span>`;
                });

                const summaryCompletedEl = document.querySelector('[data-peer-self-matrix-completed-gamos]');
                if (summaryCompletedEl) {
                    summaryCompletedEl.textContent = String(completedGamosAnyUser);
                }

                const footerUserEl = document.querySelector('[data-peer-self-matrix-footer-user] [data-footer-completed]');
                if (footerUserEl) {
                    footerUserEl.textContent = String(selfCompletedGamos);
                }

                const footerTotalEl = document.querySelector('[data-peer-self-matrix-footer-total]');
                if (footerTotalEl) {
                    const otherTotalCompleted = Number(footerTotalEl.getAttribute('data-other-total-completed') || 0);
                    footerTotalEl.textContent = String(otherTotalCompleted + selfCompletedGamos);
                }
            }

            setupAuditeeAnswers() {
                this.setupColumnSwitchToggle('toggle-auditee-column', 'auditee');

                document.addEventListener('click', (event) => {
                    const button = event.target.closest('.auditee-apply-btn');
                    if (!button) {
                        return;
                    }
                    if (button.classList.contains('is-applied')) {
                        this.clearAuditeeAnswer(button);
                    } else {
                        this.applyAuditeeAnswer(button);
                    }
                });

                const syncFromTarget = (target) => {
                    const activityId = target?.getAttribute?.('data-activity-id');
                    if (activityId && (
                        target.classList.contains('activity-rating-select')
                        || target.classList.contains('evidence-input')
                        || target.classList.contains('note-input')
                    )) {
                        this.syncAuditeeApplyButtons(activityId);
                    }
                };
                document.addEventListener('change', (event) => syncFromTarget(event.target));
                document.addEventListener('input', (event) => syncFromTarget(event.target));
            }

            setupRecapComparisonToggles() {
                ['toggle-recap-auditee', 'toggle-recap-assessor', 'toggle-recap-other-auditees'].forEach((toggleId) => {
                    const toggleEl = document.getElementById(toggleId);
                    if (!toggleEl) {
                        return;
                    }
                    toggleEl.addEventListener('change', () => {
                        if (this.activeDomainFilter === 'recap' || this.activeDomainFilter === 'scope') {
                            this.updateDomainChart(this.activeDomainFilter);
                        }
                    });
                });

                const highestMergeBtn = document.getElementById('btn-recap-auditee-highest');
                if (highestMergeBtn) {
                    highestMergeBtn.addEventListener('click', () => {
                        this.mergeRecapAuditeeHighest = !this.mergeRecapAuditeeHighest;
                        highestMergeBtn.setAttribute('aria-pressed', this.mergeRecapAuditeeHighest ? 'true' : 'false');
                        highestMergeBtn.classList.toggle('active', this.mergeRecapAuditeeHighest);
                        if (this.activeDomainFilter === 'recap' || this.activeDomainFilter === 'scope') {
                            this.updateDomainChart(this.activeDomainFilter);
                        }
                    });
                }

                const diagramAuditeeBtn = document.getElementById('btn-diagram-toggle-auditee');
                if (diagramAuditeeBtn) {
                    diagramAuditeeBtn.addEventListener('click', () => {
                        this.showAuditeeInDiagram = !this.showAuditeeInDiagram;
                        diagramAuditeeBtn.setAttribute('aria-pressed', this.showAuditeeInDiagram ? 'true' : 'false');
                        diagramAuditeeBtn.classList.toggle('active', this.showAuditeeInDiagram);
                        if (this.activeDomainFilter === 'diagram') {
                            this.updateDomainChart('diagram');
                        }
                    });
                }
            }

            setupConfirmationActions() {
                const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';

                const applyConfirmationRow = (activityId, row) => {
                    const cell = document.querySelector(`.confirmation-cell[data-activity-id="${activityId}"]`);
                    if (!cell || !row) {
                        return;
                    }

                    const badge = cell.querySelector('.confirmation-row-badge');
                    if (badge) {
                        badge.className = `badge ${row.status_badge_class || 'bg-secondary'} confirmation-row-badge`;
                        badge.textContent = row.status_label || 'Pending';
                    }

                    let timeEl = cell.querySelector('.confirmation-row-time');
                    if (row.confirmed_at) {
                        if (!timeEl) {
                            timeEl = document.createElement('div');
                            timeEl.className = 'text-muted confirmation-row-time';
                            timeEl.style.fontSize = '0.72rem';
                            badge?.parentElement?.appendChild(timeEl);
                        }
                        timeEl.textContent = row.confirmed_at;
                    } else if (timeEl) {
                        timeEl.remove();
                    }

                    const confirmBtn = cell.querySelector('.btn-confirm-activity');
                    if (confirmBtn) {
                        confirmBtn.disabled = !row.can_confirm;
                        confirmBtn.classList.toggle('btn-success', row.status === 'confirmed');
                        confirmBtn.classList.toggle('btn-outline-success', row.status !== 'confirmed');
                    }

                    const objectBtn = cell.querySelector('.btn-toggle-objection');
                    if (objectBtn) {
                        objectBtn.disabled = !row.can_object;
                        objectBtn.classList.toggle('btn-danger', row.status === 'objected');
                        objectBtn.classList.toggle('btn-outline-danger', row.status !== 'objected');
                    }

                    const previewEl = cell.querySelector('.confirmation-objection-preview');
                    if (previewEl) {
                        if (row.objection_note) {
                            previewEl.textContent = `Keberatan: ${row.objection_note}`;
                            previewEl.classList.remove('d-none');
                        } else {
                            previewEl.textContent = '';
                            previewEl.classList.add('d-none');
                        }
                    }

                    const formEl = cell.querySelector('.confirmation-objection-form');
                    if (formEl) {
                        formEl.classList.add('d-none');
                    }
                };

                const applyConfirmationSummary = (summary) => {
                    if (!summary) {
                        return;
                    }

                    const progressEl = document.getElementById('confirmation-progress-text');
                    if (progressEl) {
                        progressEl.innerHTML = `Progres konfirmasi: <strong>${summary.confirmed_count} / ${summary.rated_count}</strong> activity ternilai`;
                    }

                    const objectedPill = document.getElementById('confirmation-objected-pill');
                    if (objectedPill) {
                        objectedPill.textContent = `${summary.objected_count} keberatan`;
                        objectedPill.classList.toggle('d-none', !(summary.objected_count > 0));
                    }

                    const statusPill = document.getElementById('confirmation-status-pill');
                    if (statusPill) {
                        statusPill.className = `badge ${summary.confirmation_status_badge_class || 'bg-secondary'} px-3 py-2 rounded-pill`;
                        statusPill.textContent = summary.confirmation_status_label || 'Menunggu Konfirmasi';
                    }

                    const canBulk = Boolean(summary.is_session_open && !summary.is_final_confirmed && summary.rated_count > 0);
                    const confirmAllBtn = document.getElementById('btn-confirm-all-activities');
                    if (confirmAllBtn) {
                        confirmAllBtn.disabled = !canBulk;
                    }
                    document.querySelectorAll('.btn-confirm-gamo').forEach((btn) => {
                        btn.disabled = !canBulk;
                    });

                    const banner = document.getElementById('confirmation-banner');
                    if (banner && summary.is_final_confirmed) {
                        banner.classList.remove('alert-primary');
                        banner.classList.add('alert-success');
                    }

                    if (summary.is_final_confirmed) {
                        document.querySelectorAll('.btn-confirm-activity, .btn-toggle-objection').forEach((btn) => {
                            btn.disabled = true;
                        });
                        document.querySelectorAll('.confirmation-objection-form').forEach((form) => {
                            form.classList.add('d-none');
                        });
                    }
                };

                const postConfirmation = async (url, payload) => {
                    const response = await fetch(url, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrfToken
                        },
                        body: JSON.stringify(payload)
                    });
                    const body = await response.json().catch(() => ({}));
                    if (!response.ok || !body.success) {
                        throw new Error(body.message || 'Gagal memproses konfirmasi.');
                    }
                    return body;
                };

                document.addEventListener('click', async (event) => {
                    const confirmBtn = event.target.closest('.btn-confirm-activity');
                    if (confirmBtn && !confirmBtn.disabled && window.CONFIRMATION_CONFIRM_URL) {
                        const activityId = confirmBtn.dataset.activityId;
                        confirmBtn.disabled = true;
                        try {
                            const res = await postConfirmation(window.CONFIRMATION_CONFIRM_URL, { activity_id: Number(activityId) });
                            Object.entries(res.data?.updated_rows || {}).forEach(([id, row]) => applyConfirmationRow(id, row));
                            applyConfirmationSummary(res.data?.summary);
                            this.showNotification(res.message || 'Nilai berhasil dikonfirmasi.', 'success');
                        } catch (error) {
                            confirmBtn.disabled = false;
                            this.showNotification(error.message, 'error');
                        }
                        return;
                    }

                    const toggleObjBtn = event.target.closest('.btn-toggle-objection');
                    if (toggleObjBtn && !toggleObjBtn.disabled) {
                        const cell = toggleObjBtn.closest('.confirmation-cell');
                        const form = cell?.querySelector('.confirmation-objection-form');
                        if (form) {
                            form.classList.toggle('d-none');
                            if (!form.classList.contains('d-none')) {
                                form.querySelector('.confirmation-objection-input')?.focus();
                            }
                        }
                        return;
                    }

                    const cancelObjBtn = event.target.closest('.btn-cancel-objection');
                    if (cancelObjBtn) {
                        cancelObjBtn.closest('.confirmation-objection-form')?.classList.add('d-none');
                        return;
                    }

                    const submitObjBtn = event.target.closest('.btn-submit-objection');
                    if (submitObjBtn && window.CONFIRMATION_OBJECT_URL) {
                        const cell = submitObjBtn.closest('.confirmation-cell');
                        const activityId = submitObjBtn.dataset.activityId;
                        const textarea = cell?.querySelector('.confirmation-objection-input');
                        const note = (textarea?.value || '').trim();
                        if (!note) {
                            this.showNotification('Catatan keberatan wajib diisi.', 'warning');
                            textarea?.focus();
                            return;
                        }
                        submitObjBtn.disabled = true;
                        try {
                            const res = await postConfirmation(window.CONFIRMATION_OBJECT_URL, {
                                activity_id: Number(activityId),
                                objection_note: note
                            });
                            Object.entries(res.data?.updated_rows || {}).forEach(([id, row]) => applyConfirmationRow(id, row));
                            applyConfirmationSummary(res.data?.summary);
                            this.showNotification(res.message || 'Keberatan dikirim.', 'info');
                        } catch (error) {
                            this.showNotification(error.message, 'error');
                        } finally {
                            submitObjBtn.disabled = false;
                        }
                        return;
                    }

                    const bulkBtn = event.target.closest('#btn-confirm-all-activities, .btn-confirm-gamo');
                    if (bulkBtn && !bulkBtn.disabled && window.CONFIRMATION_CONFIRM_ALL_URL) {
                        const objectiveId = bulkBtn.dataset.objectiveId || null;
                        const confirmed = await this.confirmAction({
                            title: objectiveId ? `Confirm semua activity ${objectiveId}?` : 'Confirm All penilaian Assessor?',
                            text: 'Hanya activity yang sudah diberi rating oleh Assessor yang akan dikonfirmasi. Activity yang belum dinilai akan dilewati.',
                            icon: 'question',
                            confirmButtonText: 'Ya, Confirm'
                        });
                        if (!confirmed) {
                            return;
                        }
                        bulkBtn.disabled = true;
                        try {
                            const res = await postConfirmation(window.CONFIRMATION_CONFIRM_ALL_URL, {
                                objective_id: objectiveId,
                                include_objected: false
                            });
                            Object.entries(res.data?.updated_rows || {}).forEach(([id, row]) => applyConfirmationRow(id, row));
                            applyConfirmationSummary(res.data?.summary);
                            this.showNotification(res.message || 'Konfirmasi massal berhasil.', 'success');
                        } catch (error) {
                            this.showNotification(error.message, 'error');
                        } finally {
                            bulkBtn.disabled = false;
                        }
                    }
                });
            }

            setAuditeeApplyButtonState(button, applied) {
                button.classList.toggle('is-applied', applied);
                button.textContent = applied ? 'Clear' : 'Pakai';
                if (!button.dataset.applyTitle) {
                    button.dataset.applyTitle = button.getAttribute('title') || '';
                }
                button.setAttribute(
                    'title',
                    applied ? 'Hapus/batalkan isian ini dari form resmi' : button.dataset.applyTitle
                );
            }

            parseAuditeeButtonEvidence(button) {
                try {
                    const parsed = JSON.parse(button.dataset.evidence || '[]');
                    return (Array.isArray(parsed) ? parsed : [])
                        .map(item => String(item).trim())
                        .filter(Boolean);
                } catch (error) {
                    return [];
                }
            }

            syncAuditeeApplyButtons(targetActivityId = null) {
                if (!window.HAS_AUDITEE_ANSWERS) {
                    return;
                }
                const selector = targetActivityId
                    ? `.auditee-apply-btn[data-activity-id="${targetActivityId}"]`
                    : '.auditee-apply-btn';

                document.querySelectorAll(selector).forEach((button) => {
                    const activityId = button.dataset.activityId;
                    if (!activityId) {
                        return;
                    }
                    const cleanEvidence = this.parseAuditeeButtonEvidence(button);
                    const rating = (button.dataset.rating || '').trim();
                    const notes = (button.dataset.notes || '').trim();

                    const select = this.elementCache.ratingSelects.get(activityId)
                        || document.querySelector(`select.activity-rating-select[data-activity-id="${activityId}"]`);
                    const noteTextarea = this.elementCache.noteInputs.get(activityId)
                        || document.getElementById(`note_${activityId}`);

                    const currentRating = (select?.value || '').trim();
                    const currentNotes = (noteTextarea?.value || '').trim();
                    const existingEvKeys = new Set(
                        this.getExistingEvidenceValues(activityId).map(v => this.normalizeEvidenceKey(v))
                    );

                    let applied = false;
                    if (cleanEvidence.length > 0) {
                        applied = cleanEvidence.every(item => existingEvKeys.has(this.normalizeEvidenceKey(item)));
                    } else if (rating || notes) {
                        applied = (!rating || currentRating === rating) && (!notes || currentNotes.includes(notes));
                    }

                    this.setAuditeeApplyButtonState(button, applied);
                });
            }

            confirmAuditeeApply({ auditeeName, ratingLabel, evidenceTitle, notePreview }) {
                const modalEl = document.getElementById('auditeeApplyConfirmModal');
                const promptEl = document.getElementById('auditeeApplyConfirmPrompt');
                const summaryEl = document.getElementById('auditeeApplyConfirmSummary');
                const confirmBtn = document.getElementById('auditeeApplyConfirmBtn');
                const cancelBtn = document.getElementById('auditeeApplyCancelBtn');
                const closeBtn = document.getElementById('auditeeApplyCloseBtn');

                const summaryRows = [];
                if (ratingLabel) {
                    summaryRows.push(`<div>Rating: <strong>${this.escapeHtml(ratingLabel)}</strong></div>`);
                }
                if (evidenceTitle) {
                    summaryRows.push(`<div>Evidence: <strong>${this.escapeHtml(evidenceTitle)}</strong></div>`);
                }
                if (notePreview) {
                    summaryRows.push(`<div>Notes: ${this.escapeHtml(notePreview)}</div>`);
                }

                const targetParts = [];
                if (evidenceTitle) targetParts.push('evidence');
                if (ratingLabel) targetParts.push('rating');
                if (!targetParts.length && notePreview) targetParts.push('catatan');
                const targetText = targetParts.length ? targetParts.join(' dan ') : 'jawaban';
                const plainPrompt = `Yakin mau pakai ${targetText} ini dari ${auditeeName} ke penilaian resmi?`;

                if (!modalEl || !confirmBtn) {
                    return this.confirmAction({
                        title: 'Konfirmasi Pakai Jawaban Auditee',
                        text: plainPrompt,
                        icon: 'question',
                        confirmButtonText: 'Ya, Pakai',
                        cancelButtonText: 'Batal'
                    });
                }

                if (promptEl) {
                    promptEl.innerHTML = `Yakin mau pakai ${this.escapeHtml(targetText)} ini dari <strong>${this.escapeHtml(auditeeName)}</strong> ke penilaian resmi?`;
                }
                if (summaryEl) {
                    if (summaryRows.length) {
                        summaryEl.innerHTML = summaryRows.join('');
                        summaryEl.classList.remove('d-none');
                    } else {
                        summaryEl.innerHTML = '';
                        summaryEl.classList.add('d-none');
                    }
                }

                return new Promise((resolve) => {
                    let settled = false;
                    const ModalClass = window.bootstrap?.Modal;
                    const modalInstance = ModalClass ? ModalClass.getOrCreateInstance(modalEl) : null;

                    const cleanup = () => {
                        confirmBtn.removeEventListener('click', onConfirm);
                        cancelBtn?.removeEventListener('click', onCancel);
                        closeBtn?.removeEventListener('click', onCancel);
                        modalEl.removeEventListener('hidden.bs.modal', onHidden);
                    };

                    const finish = (accepted) => {
                        if (settled) return;
                        settled = true;
                        cleanup();
                        resolve(accepted);
                    };

                    const closeModal = () => {
                        if (modalInstance) {
                            modalInstance.hide();
                        } else {
                            modalEl.classList.remove('show');
                            modalEl.style.display = 'none';
                            modalEl.setAttribute('aria-hidden', 'true');
                        }
                    };

                    const onConfirm = () => {
                        finish(true);
                        closeModal();
                    };

                    const onCancel = () => {
                        finish(false);
                        closeModal();
                    };

                    const onHidden = () => finish(false);

                    confirmBtn.addEventListener('click', onConfirm);
                    cancelBtn?.addEventListener('click', onCancel);
                    closeBtn?.addEventListener('click', onCancel);
                    modalEl.addEventListener('hidden.bs.modal', onHidden);

                    if (modalInstance) {
                        modalInstance.show();
                    } else {
                        modalEl.style.display = 'block';
                        modalEl.classList.add('show');
                        modalEl.removeAttribute('aria-hidden');
                    }
                });
            }

            // Copies one auditee's suggestion into the official form after confirmation. Nothing is saved until Save.
            async applyAuditeeAnswer(button) {
                const activityId = button.dataset.activityId;
                const rating = (button.dataset.rating || '').trim();
                const cleanEvidence = this.parseAuditeeButtonEvidence(button);
                const incomingNote = (button.dataset.notes || '').trim();
                const evidenceTitle = (button.dataset.evidenceTitle || '').trim();
                const auditeeName = (button.dataset.userName || 'auditee').trim();

                const select = this.elementCache.ratingSelects.get(activityId)
                    || document.querySelector(`select.activity-rating-select[data-activity-id="${activityId}"]`);
                if (!this.canManageAssessment || this.status === 'finished' || !select || select.disabled) {
                    this.showNotification('Form sedang terkunci. Jawaban auditee tidak dapat diterapkan.', 'warning');
                    return;
                }

                const ratingLabels = { N: 'N (None)', P: 'P (Partially)', L: 'L (Largely)', F: 'F (Fully)' };
                const notePreview = incomingNote
                    ? (incomingNote.length > 100 ? `${incomingNote.slice(0, 100)}...` : incomingNote)
                    : '';

                const confirmed = await this.confirmAuditeeApply({
                    auditeeName,
                    ratingLabel: rating ? (ratingLabels[rating] || rating) : '',
                    evidenceTitle,
                    notePreview
                });
                if (!confirmed) {
                    return;
                }

                if (rating && select.value !== rating) {
                    button._prevRating = select.value || '';
                    select.value = rating;
                    select.dispatchEvent(new Event('change', { bubbles: true }));
                }

                const textarea = this.elementCache.evidenceInputs.get(activityId)
                    || document.getElementById(`evidence_${activityId}`);
                if (textarea && cleanEvidence.length) {
                    const merged = Array.from(new Set([...this.getExistingEvidenceValues(activityId), ...cleanEvidence]));
                    textarea.value = merged.join('\n');
                    textarea.dispatchEvent(new Event('input', { bubbles: true }));
                    this.updateEvidenceDisplay(activityId, textarea.value);
                }

                const noteTextarea = this.elementCache.noteInputs.get(activityId)
                    || document.getElementById(`note_${activityId}`);
                if (noteTextarea && incomingNote) {
                    const currentNote = noteTextarea.value.trim();
                    if (!currentNote) {
                        noteTextarea.value = incomingNote;
                    } else if (!currentNote.includes(incomingNote)) {
                        noteTextarea.value = `${noteTextarea.value.trimEnd()}\n${incomingNote}`;
                    }
                    noteTextarea.dispatchEvent(new Event('input', { bubbles: true }));
                }

                this.syncAuditeeApplyButtons(activityId);
                const appliedTarget = evidenceTitle
                    ? `Evidence <strong>${this.escapeHtml(evidenceTitle)}</strong> dari <strong>${this.escapeHtml(auditeeName)}</strong>`
                    : `Jawaban <strong>${this.escapeHtml(auditeeName)}</strong>`;
                this.showNotification(
                    `${appliedTarget} diterapkan ke form. Klik <strong>Save</strong> untuk menyimpan nilai resmi.`,
                    'success'
                );
            }

            // Reverts an applied auditee suggestion from the official form while keeping entries used by other applied rows.
            clearAuditeeAnswer(button) {
                const activityId = button.dataset.activityId;
                const rating = (button.dataset.rating || '').trim();
                const cleanEvidence = this.parseAuditeeButtonEvidence(button);
                const incomingNote = (button.dataset.notes || '').trim();

                const select = this.elementCache.ratingSelects.get(activityId)
                    || document.querySelector(`select.activity-rating-select[data-activity-id="${activityId}"]`);
                if (!this.canManageAssessment || this.status === 'finished' || !select || select.disabled) {
                    this.showNotification('Form sedang terkunci. Isian tidak dapat dihapus.', 'warning');
                    return;
                }

                const siblingApplied = Array.from(
                    document.querySelectorAll(`.auditee-apply-btn.is-applied[data-activity-id="${activityId}"]`)
                ).filter(el => el !== button);

                const siblingEvKeys = new Set(
                    siblingApplied.flatMap(el => this.parseAuditeeButtonEvidence(el).map(v => this.normalizeEvidenceKey(v)))
                );
                const removeEvKeys = new Set(
                    cleanEvidence
                        .map(v => this.normalizeEvidenceKey(v))
                        .filter(key => key && !siblingEvKeys.has(key))
                );

                const textarea = this.elementCache.evidenceInputs.get(activityId)
                    || document.getElementById(`evidence_${activityId}`);
                if (textarea && removeEvKeys.size > 0) {
                    const remainingEv = this.getExistingEvidenceValues(activityId)
                        .filter(val => !removeEvKeys.has(this.normalizeEvidenceKey(val)));
                    textarea.value = remainingEv.join('\n');
                    textarea.dispatchEvent(new Event('input', { bubbles: true }));
                    this.updateEvidenceDisplay(activityId, textarea.value);
                }

                const siblingHasNote = incomingNote !== ''
                    && siblingApplied.some(el => (el.dataset.notes || '').trim() === incomingNote);
                const noteTextarea = this.elementCache.noteInputs.get(activityId)
                    || document.getElementById(`note_${activityId}`);
                if (noteTextarea && incomingNote && !siblingHasNote) {
                    const currentNote = noteTextarea.value.trim();
                    if (currentNote === incomingNote) {
                        noteTextarea.value = '';
                    } else if (currentNote.includes(incomingNote)) {
                        noteTextarea.value = noteTextarea.value
                            .replace(incomingNote, '')
                            .split('\n')
                            .map(line => line.trimEnd())
                            .filter((line, idx, arr) => !(line === '' && (idx === 0 || arr[idx - 1] === '')))
                            .join('\n')
                            .trim();
                    }
                    noteTextarea.dispatchEvent(new Event('input', { bubbles: true }));
                }

                const siblingHasRating = rating !== ''
                    && siblingApplied.some(el => (el.dataset.rating || '').trim() === rating);
                if (rating && !siblingHasRating && select.value === rating) {
                    select.value = button._prevRating ?? '';
                    select.dispatchEvent(new Event('change', { bubbles: true }));
                }

                delete button._prevRating;
                this.syncAuditeeApplyButtons(activityId);
                this.showNotification(
                    `Isian dari <strong>${this.escapeHtml(button.dataset.userName || 'auditee')}</strong> dihapus dari form.`,
                    'info'
                );
            }

            renderEvidenceDisplay(displayElement, values) {
                if (!displayElement) return;

                displayElement.innerHTML = '';
                const cleanValues = (values || []).map(v => v.trim()).filter(Boolean);

                if (!cleanValues.length) {
                    displayElement.innerHTML = '<span class="text-muted small">No evidence added</span>';
                    return;
                }

                const list = document.createElement('ul');
                list.className = 'mb-0 ps-3 evidence-list';

                cleanValues.forEach(val => {
                    const li = document.createElement('li');
                    const label = this.formatEvidenceWithYear(val);
                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'evidence-detail-trigger';
                    btn.dataset.evidenceTitle = val;
                    btn.title = `Lihat detail evidence: ${label}`;
                    btn.textContent = label;
                    li.appendChild(btn);
                    list.appendChild(li);
                });

                displayElement.appendChild(list);
            }

            normalizeEvidenceKey(value) {
                return (value || '')
                    .toString()
                    .replace(/^[\s\-–—•*]+/, '')
                    .replace(/\s+/g, ' ')
                    .trim()
                    .toLowerCase();
            }

            getEvidenceYearMap() {
                if (this.evidenceYearMap) {
                    return this.evidenceYearMap;
                }

                this.evidenceYearMap = new Map();
                (this.evidenceModalData || []).forEach(item => {
                    const key = this.normalizeEvidenceKey(item?.judul_dokumen);
                    const year = (item?.tahun_terbit ?? '').toString().trim();
                    if (key && year && !this.evidenceYearMap.has(key)) {
                        this.evidenceYearMap.set(key, year);
                    }
                });

                return this.evidenceYearMap;
            }

            // Display "judul/tahun" for evidence that exists in the evidence list with a tahun terbit.
            // The stored value stays the plain title so modal selections keep matching.
            formatEvidenceWithYear(value) {
                const year = this.getEvidenceYearMap().get(this.normalizeEvidenceKey(value));
                if (!year || value.endsWith(`/${year}`)) {
                    return value;
                }
                return `${value}/${year}`;
            }



            updateEvidenceDisplay(activityId, value) {
                const values = typeof value === 'string' ? value.split('\n') : [];
                const display = document.querySelector(`.evidence-display[data-activity-id="${activityId}"]`);
                this.renderEvidenceDisplay(display, values);
            }

            setActivityRating(objectiveId, level, activityId, rating) {
                this.initializeLevelScore(objectiveId, level);
                if (!rating) {
                    delete this.levelScores[objectiveId][level].activities[activityId];
                    return;
                }
                this.levelScores[objectiveId][level].activities[activityId] = this.getRatingValue(rating);
            }

            setActivityEvidence(objectiveId, level, activityId, evidence) {
                this.initializeLevelScore(objectiveId, level);
                this.levelScores[objectiveId][level].evidence[activityId] = evidence;
                this.updateEvidenceDisplay(activityId, evidence);
            }

            setActivityNote(objectiveId, level, activityId, note) {
                this.initializeLevelScore(objectiveId, level);
                this.levelScores[objectiveId][level].notes[activityId] = note;
            }

            updateReadOnlyDisplays() {
                if (this.canManageAssessment) return;
                const ratingLabels = {N: 'None', P: 'Partially', L: 'Largely', F: 'Fully'};
                document.querySelectorAll('.activity-rating-display').forEach(display => {
                    const select = this.elementCache.ratingSelects.get(display.dataset.activityId);
                    display.textContent = ratingLabels[select?.value] || '—';
                    display.className = `activity-rating-display ${select?.className.match(/rating-(?:full|high|medium|low)/)?.[0] || ''}`;
                });
                document.querySelectorAll('.activity-note-display').forEach(display => {
                    display.textContent = this.elementCache.noteInputs.get(display.dataset.activityId)?.value || '—';
                });
            }

            clearActivityRating(objectiveId, level, activityId) {
                if (this.levelScores[objectiveId] && this.levelScores[objectiveId][level]) {
                    // Only clear the rating, preserve evidence and notes
                    delete this.levelScores[objectiveId][level].activities[activityId];

                    // DO NOT delete evidence and notes - they should be preserved
                    // delete this.levelScores[objectiveId][level].evidence[activityId];
                    // delete this.levelScores[objectiveId][level].notes[activityId];

                    // DO NOT clear textarea values - evidence and notes should remain visible
                    // const evidenceTextarea = document.getElementById(`evidence_${activityId}`);
                    // if (evidenceTextarea) {
                    //     evidenceTextarea.value = '';
                    // }
                    // this.updateEvidenceDisplay(activityId, '');
                    // const noteTextarea = document.getElementById(`note_${activityId}`);
                    // if (noteTextarea) {
                    //     noteTextarea.value = '';
                    // }
                }
            }

            updateActivityScore(activityId, rating) {
                // Use cached element
                const ratingSelect = this.elementCache.ratingSelects.get(activityId);
                if (ratingSelect) {
                    ratingSelect.classList.remove('rating-full', 'rating-high', 'rating-medium', 'rating-low');
                    if (rating === 'F') {
                        ratingSelect.classList.add('rating-full');
                    } else if (rating === 'L') {
                        ratingSelect.classList.add('rating-high');
                    } else if (rating === 'P') {
                        ratingSelect.classList.add('rating-medium');
                    } else if (rating === 'N') {
                        ratingSelect.classList.add('rating-low');
                    }
                }
            }

            updateLevelCapability(objectiveId, level) {
                const levelData = this.levelScores[objectiveId][level];
                const totalActivities = this.getTotalActivitiesForLevel(objectiveId, level);
                const ratedActivities = Object.keys(levelData.activities).length;

                let totalScore = 0;
                if (levelData.activities) {
                    totalScore = Object.values(levelData.activities).reduce((sum, score) => sum + score, 0);
                }
                const averageScore = totalActivities > 0 ? totalScore / totalActivities : 0;

                levelData.score = averageScore;
                levelData.letter = this.getScoreLetter(averageScore);

                this.updateLevelDisplay(objectiveId, level);
                this.updateLevelStats(objectiveId, level, averageScore, ratedActivities, totalActivities);
            }

            updateLevelDisplay(objectiveId, level) {
                const levelData = this.levelScores[objectiveId][level];
                const scoreElement = document.getElementById(`level-score-${objectiveId}-${level}`);

                if (scoreElement) {
                    scoreElement.textContent = `${levelData.letter} (${levelData.score.toFixed(2)})`;
                    scoreElement.className =
                        `capability-score level-score-chip ${this.getScoreColorClass(levelData.score)}`;
                }
            }

            updateLevelStats(objectiveId, level, averageScore, ratedActivities, totalActivities) {
                // Update average score display
                const averageScoreElement = document.getElementById(`average-score-${objectiveId}-${level}`);
                if (averageScoreElement) {
                    averageScoreElement.textContent = averageScore.toFixed(2);
                    averageScoreElement.className = `badge ${this.getScoreColorClass(averageScore)}`;
                }

                // Update activities count display
                const activitiesCountElement = document.getElementById(`activities-count-${objectiveId}-${level}`);
                if (activitiesCountElement) {
                    activitiesCountElement.textContent = `${ratedActivities}/${totalActivities}`;
                    const completionRatio = totalActivities > 0 ? ratedActivities / totalActivities : 0;
                    activitiesCountElement.className = `badge ${this.getCompletionColorClass(completionRatio)}`;
                }

                // Update the overall objective capability level
                this.updateObjectiveCapabilityLevel(objectiveId);
            }

            getObjectiveDisplayMetrics(objectiveId) {
                const minLevel = this.getMinLevelForObjective(objectiveId);
                let progressLevel = 0;
                let progressScore = 0;

                for (let level = 5; level >= minLevel; level -= 1) {
                    const score = this.levelScores[objectiveId]?.[level]?.score || 0;
                    if (this.getScoreLetter(score) !== 'N') {
                        progressLevel = level;
                        progressScore = score;
                        break;
                    }
                }

                const getCapabilityScore = (level) => {
                    if (level < minLevel) {
                        return 1;
                    }

                    return this.levelScores[objectiveId]?.[level]?.score || 0;
                };

                const score2 = getCapabilityScore(2);
                const score3 = getCapabilityScore(3);
                const score4 = getCapabilityScore(4);
                const score5 = getCapabilityScore(5);

                let finalLevel = 0;
                if (score2 <= this.config.scoreThresholds.partial) {
                    finalLevel = 0;
                } else if (score2 <= this.config.scoreThresholds.largely) {
                    finalLevel = 1;
                } else if (score2 <= this.config.scoreThresholds.fully) {
                    finalLevel = 2;
                } else {
                    if (score3 <= this.config.scoreThresholds.largely) {
                        finalLevel = 2;
                    } else if (score3 <= this.config.scoreThresholds.fully) {
                        finalLevel = 3;
                    } else {
                        if (score4 <= this.config.scoreThresholds.largely) {
                            finalLevel = 3;
                        } else if (score4 <= this.config.scoreThresholds.fully) {
                            finalLevel = 4;
                        } else {
                            finalLevel = score5 <= this.config.scoreThresholds.largely ? 4 : 5;
                        }
                    }
                }

                if (minLevel > 2 && (this.levelScores[objectiveId]?.[minLevel]?.score || 0) <= this.config
                    .scoreThresholds.partial) {
                    finalLevel = 0;
                }

                let ratingSourceLevel = finalLevel > 0 ? Math.max(2, finalLevel) : null;
                if (ratingSourceLevel !== null && !this.levelScores[objectiveId]?.[ratingSourceLevel]) {
                    ratingSourceLevel = minLevel;
                }

                const finalScore = ratingSourceLevel !== null ?
                    (this.levelScores[objectiveId]?.[ratingSourceLevel]?.score || 0) :
                    0;
                const ratingLetter = progressLevel > 0 ? this.getScoreLetter(progressScore) : 'N';
                const value = progressLevel > 0 ? Number((((progressLevel - 1) + progressScore)).toFixed(2)) : 0;

                return {
                    level: finalLevel,
                    score: finalScore,
                    progressLevel,
                    progressScore,
                    ratingLetter,
                    ratingString: progressLevel > 0 ? `${progressLevel}${ratingLetter}` : '0N',
                    value,
                    valueLabel: value.toFixed(2),
                };
            }

            updateObjectiveCapabilityLevel(objectiveId) {
                const metrics = this.getObjectiveDisplayMetrics(objectiveId);
                const finalLevel = metrics.level;

                // Update the objective capability level badge
                const capabilityBadge = document.getElementById(`capability-level-${objectiveId}`);
                if (capabilityBadge) {
                    this.updateCapabilityBadge(capabilityBadge, finalLevel);
                }

                this.updatePracticeSummaryMetrics(objectiveId, metrics);
                this.objectiveDisplayMetrics[objectiveId] = metrics;
                this.objectiveCapabilityLevels[objectiveId] = finalLevel;
            }

            formatPracticeSummaryNumber(value) {
                const numericValue = Number(value);
                if (!Number.isFinite(numericValue)) {
                    return '';
                }

                return numericValue.toLocaleString('id-ID', {
                    minimumFractionDigits: 2,
                    maximumFractionDigits: 2
                });
            }

            updatePracticeSummaryMetrics(objectiveId, metrics = null) {
                const resolvedMetrics = metrics || this.objectiveDisplayMetrics[objectiveId] || this
                    .getObjectiveDisplayMetrics(objectiveId);
                [2, 3, 4, 5].forEach((level) => {
                    const indexElement = document.getElementById(`practice-summary-index-${objectiveId}-${level}`);
                    const levelRatingElement = document.getElementById(
                        `practice-summary-level-rating-${objectiveId}-${level}`);
                    const totalActivities = this.getTotalActivitiesForLevel(objectiveId, level);
                    const levelData = this.levelScores[objectiveId]?.[level];

                    if (indexElement) {
                        indexElement.textContent = totalActivities > 0 && levelData ? this
                            .formatPracticeSummaryNumber(levelData.score || 0) : '';
                    }

                    if (levelRatingElement) {
                        levelRatingElement.textContent = totalActivities > 0 && levelData ? (levelData.letter ||
                            'N') : '';
                    }
                });

                const valueElement = document.getElementById(`practice-summary-value-${objectiveId}`);
                const ratingElement = document.getElementById(`practice-summary-rating-${objectiveId}`);
                const levelElement = document.getElementById(`practice-summary-level-${objectiveId}`);

                if (valueElement) {
                    valueElement.textContent = this.formatPracticeSummaryNumber(resolvedMetrics.value || 0);
                }

                if (ratingElement) {
                    ratingElement.textContent = resolvedMetrics.ratingString || '0N';
                }

                if (levelElement) {
                    levelElement.textContent = Number.isFinite(resolvedMetrics.level) ? resolvedMetrics.level : 0;
                }
            }

            getMinLevelForObjective(objectiveId) {
                const firstButton = document.querySelector(`[data-objective-id="${objectiveId}"].toggle-level-details`);
                if (firstButton) {
                    return parseInt(firstButton.getAttribute('data-min-level')) || 2;
                }
                return 2;
            }

            checkLevelLock(objectiveId, level) {
                const minLevel = this.getMinLevelForObjective(objectiveId);

                if (level === minLevel) {
                    return;
                }

                const previousLevel = level - 1;
                const prevLevelData = this.levelScores[objectiveId] && this.levelScores[objectiveId][previousLevel];
                const isLocked = !prevLevelData || prevLevelData.letter !== 'F';

                const button = document.querySelector(
                    `.toggle-level-details[data-objective-id="${objectiveId}"][data-level="${level}"]`
                );
                const scoreElement = document.getElementById(`level-score-${objectiveId}-${level}`);
                const toggleText = button ? button.querySelector('.toggle-text') : null;

                if (button && scoreElement) {
                    if (isLocked) {
                        if (toggleText) {
                            toggleText.textContent = 'Locked';
                        }
                        button.disabled = true;
                        button.classList.add('level-toggle-btn-disabled');
                        scoreElement.textContent = 'N (0.00)';
                        scoreElement.className = 'capability-score level-score-chip score-chip-muted';

                        // Preserve existing evidence and notes when locking
                        // Lock the level data but preserve evidence and notes by mutating in place
                        const levelData = this.levelScores[objectiveId][level];
                        if (levelData) {
                            levelData.letter = 'N';
                            levelData.score = 0.00;
                            levelData.activities = {};
                            // evidence and notes are untouched and preserved
                        } else {
                            // Should not start as locked if it doesn't exist, but if initialized:
                            this.levelScores[objectiveId][level] = {
                                letter: 'N',
                                score: 0.00,
                                activities: {},
                                evidence: {},
                                notes: {}
                            };
                        }
                    } else {
                        if (toggleText) {
                            toggleText.textContent = 'Show Assesment';
                        }
                        button.disabled = false;
                        button.classList.remove('level-toggle-btn-disabled');
                    }
                }
            }

            checkAllLevelLocks(objectiveId) {
                const objectiveCard = document.querySelector(`[data-objective-id="${objectiveId}"].objective-card`);
                if (objectiveCard) {
                    const levelSections = objectiveCard.querySelectorAll('.capability-level-section');
                    levelSections.forEach(section => {
                        const level = parseInt(section.getAttribute('data-level'));
                        this.checkLevelLock(objectiveId, level);
                    });
                }
            }

            getScoreLetter(score) {
                if (score > this.config.scoreThresholds.fully) return 'F';
                if (score > this.config.scoreThresholds.largely) return 'L';
                if (score > this.config.scoreThresholds.partial) return 'P';
                return 'N';
            }

            calculateCapabilityFromScore(score) {
                if (score <= 0.15) return 1;
                if (score <= 0.5) return 1;
                if (score <= 0.85) return 2;
                return 2;
            }

            updateCapabilityBadge(badge, level) {
                const badgeClasses = ['badge-level-1', 'badge-level-2', 'badge-level-3', 'badge-level-4',
                    'badge-level-5'
                ];
                badgeClasses.forEach(c => badge.classList.remove(c));
                const levelKey = Math.min(Math.max(level, 0), 5);
                badge.classList.add(`badge-level-${levelKey}`);

                const levelNumber = badge.querySelector('.level-number');
                if (levelNumber) {
                    levelNumber.textContent = level;
                }
            }

            getTotalActivitiesForLevel(objectiveId, level) {
                const assessmentSection = document.getElementById(`assessment-${objectiveId}-${level}`);
                if (assessmentSection) {
                    return assessmentSection.querySelectorAll('.activity-rating-select').length;
                }
                return 0;
            }

            getActivityMeta(activityId) {
                const ratingSelect = this.elementCache.ratingSelects.get(activityId);
                if (!ratingSelect) {
                    return null;
                }
                const objectiveId = ratingSelect.getAttribute('data-objective-id');
                const levelValue = parseInt(ratingSelect.getAttribute('data-level'), 10);
                if (!objectiveId || Number.isNaN(levelValue)) {
                    return null;
                }
                return {
                    objectiveId,
                    level: levelValue
                };
            }

            getScoreColorClass(score) {
                if (score === 0) return 'score-chip-danger';
                if (score < 0.5) return 'score-chip-warning';
                if (score < 0.8) return 'score-chip-info';
                return 'score-chip-success';
            }

            getCompletionColorClass(ratio) {
                if (ratio === 0) return 'bg-secondary text-white';
                if (ratio < 0.5) return 'bg-warning text-dark';
                if (ratio < 1) return 'bg-info text-white';
                return 'bg-success text-white';
            }

            getRatingValue(rating) {
                return this.config.ratingMap[rating] || 0;
            }

            addEvidenceToLibrary(value, {
                refresh = true
            } = {}) {
                // Only use server-provided evidence in the dropdown.
                // Do not add dynamic values from textareas.
                return;
            }

            async refreshEvidenceDropdownsParallel() {
                return this.refreshEvidenceDropdowns();
            }

            async refreshEvidenceDropdowns() {
                // Optimization: These select elements are configured to open the Evidence Modal on click
                // (see setupActivityRating). They are not used as standard dropdowns.
                // Populating them with thousands of evidence options creates millions of DOM nodes
                // and freezes the browser during initialization.
                // We skip this heavy operation to ensure smooth page load.
                return;
            }

            updateDomainChart(selectedDomain = 'all') {
                // Special handling for 'scope' tab: show recap only for selected domains
                if (selectedDomain === 'scope') {
                    const selected = (window.SELECTED_DOMAINS || []).map(s => (s || '').toString().replace(/\d+/g, ''))
                        .filter(Boolean)
                        .map(s => s.toUpperCase());
                    const recapData = this.buildGamoRecapData().filter(item => selected.includes(item.domain));
                    if (!recapData.length) {
                        this.toggleRecapStandalone(false);
                        this.toggleDiagramStandalone(false);
                        this.domainChartHasData = false;
                        this.updateDomainOverviewVisibility();
                        return;
                    }

                    this.toggleDiagramStandalone(false);
                    this.toggleRecapStandalone(true, recapData);
                    this.domainChartHasData = false;
                    this.updateDomainOverviewVisibility();
                    return;
                }
                if (!this.domainChartContainer || !this.domainChartRows) {
                    return;
                }

                if (!selectedDomain || selectedDomain === 'all') {
                    this.toggleRecapStandalone(false);
                    this.toggleDiagramStandalone(false);
                    this.domainChartHasData = false;
                    this.updateDomainOverviewVisibility();
                    return;
                }

                if (selectedDomain === 'diagram') {
                    const recapData = this.buildGamoRecapData();
                    if (!recapData.length) {
                        this.toggleDiagramStandalone(false);
                        this.domainChartHasData = false;
                        this.updateDomainOverviewVisibility();
                        return;
                    }

                    this.toggleRecapStandalone(false);
                    this.toggleDiagramStandalone(true, recapData);
                    this.domainChartHasData = false;
                    this.updateDomainOverviewVisibility();
                    return;
                }

                if (selectedDomain === 'recap') {
                    const recapData = this.buildGamoRecapData();
                    if (!recapData.length) {
                        this.toggleRecapStandalone(false);
                        this.toggleDiagramStandalone(false);
                        this.domainChartHasData = false;
                        this.updateDomainOverviewVisibility();
                        return;
                    }

                    this.toggleDiagramStandalone(false);
                    this.toggleRecapStandalone(true, recapData);
                    this.domainChartHasData = false;
                    this.updateDomainOverviewVisibility();
                    return;
                }

                this.toggleRecapStandalone(false);
                this.toggleDiagramStandalone(false);

                const objectiveCards = document.querySelectorAll(`.objective-card[data-domain="${selectedDomain}"]`);
                const chartData = Array.from(objectiveCards).map(card => {
                    const objectiveId = card.getAttribute('data-objective-id');
                    const objectiveName = card.getAttribute('data-objective-name') || objectiveId;
                    const metrics = this.objectiveDisplayMetrics[objectiveId] || this.getObjectiveDisplayMetrics(
                        objectiveId);
                    const currentLevel = Math.min(Math.max(metrics.level || 0, 0), 5);

                    // Get ratings for each level
                    const ratings = {};
                    for (let i = 1; i <= 5; i++) {
                        if (this.levelScores[objectiveId] && this.levelScores[objectiveId][i]) {
                            ratings[i] = this.levelScores[objectiveId][i].letter; // N, P, L, F
                        } else {
                            ratings[i] = 'N'; // Default if not initialized
                        }
                    }

                    return {
                        objectiveId,
                        objectiveName,
                        level: currentLevel,
                        valueLabel: metrics.valueLabel,
                        ratingString: metrics.ratingString,
                        ratings: ratings,
                        maxCapability: this.getMaxCapabilityForObjective(objectiveId)
                    };
                }).sort((a, b) => a.objectiveId.localeCompare(b.objectiveId, undefined, {
                    numeric: true
                }));

                if (!chartData.length) {
                    this.domainChartHasData = false;
                    this.updateDomainOverviewVisibility();
                    return;
                }

                this.domainChartHasData = true;

                if (this.domainChartTitle) {
                    this.domainChartTitle.textContent = `${this.getDomainFullName(selectedDomain)}`;
                }
                if (this.domainChartPill) {
                    this.domainChartPill.textContent = selectedDomain;
                }

                this.domainChartRows.innerHTML = '';
                chartData.forEach(row => {
                    this.domainChartRows.appendChild(this.createDomainChartRow(row));
                });

                this.updateDomainOverviewVisibility();
            }

            buildGamoRecapData() {
                this.objectiveCards = this.objectiveCards.length ? this.objectiveCards : Array.from(document
                    .querySelectorAll('.objective-card'));
                if (!this.objectiveCards.length) {
                    return [];
                }

                const domainOrder = this.config.domainOrder;
                const domainRank = (domain) => {
                    const idx = domainOrder.indexOf(domain);
                    return idx === -1 ? domainOrder.length : idx;
                };

                const data = this.objectiveCards
                    .map(card => {
                        const domain = card.getAttribute('data-domain');
                        const objectiveId = card.getAttribute('data-objective-id');
                        const objectiveName = card.getAttribute('data-objective-name') || objectiveId;
                        if (!domain || !objectiveId) {
                            return null;
                        }
                        const metrics = this.objectiveDisplayMetrics[objectiveId] || this
                            .getObjectiveDisplayMetrics(objectiveId);
                        const level = Math.min(Math.max(metrics.level || 0, 0), 5);

                        return {
                            domain,
                            objectiveId,
                            objectiveName,
                            level,
                            ratingLetter: metrics.ratingLetter,
                            ratingString: metrics.ratingString,
                            valueLabel: metrics.valueLabel
                        };
                    })
                    .filter(Boolean)
                    .sort((a, b) => {
                        const domainComparison = domainRank(a.domain) - domainRank(b.domain);
                        if (domainComparison !== 0) {
                            return domainComparison;
                        }
                        return a.objectiveId.localeCompare(b.objectiveId, undefined, {
                            numeric: true
                        });
                    });

                return data;
            }
            getAuditeeGamoAggregation(objectiveId) {
                const auditeeScoresMap = (window.AUDITEE_GAMO_SCORES && typeof window.AUDITEE_GAMO_SCORES === 'object')
                    ? window.AUDITEE_GAMO_SCORES
                    : {};
                const objectiveKey = String(objectiveId || '').trim().toUpperCase();
                const entries = Array.isArray(auditeeScoresMap[objectiveId])
                    ? auditeeScoresMap[objectiveId]
                    : (Array.isArray(auditeeScoresMap[objectiveKey]) ? auditeeScoresMap[objectiveKey] : []);

                if (!entries.length) {
                    return {
                        entries: [],
                        assignedCount: 0,
                        ratedCount: 0,
                        hasRated: false,
                        hasRange: false,
                        maxLevel: 0,
                        maxEntry: null,
                        minEntry: null
                    };
                }

                const ratedEntries = entries.filter(item => Number(item.rated_count || 0) > 0);
                const pool = ratedEntries.length ? ratedEntries : entries;
                const sorted = [...pool].sort((a, b) => {
                    const levelDiff = Number(a.level || 0) - Number(b.level || 0);
                    if (levelDiff !== 0) return levelDiff;
                    const valueDiff = Number(a.value_label || 0) - Number(b.value_label || 0);
                    if (valueDiff !== 0) return valueDiff;
                    return Number(a.rated_count || 0) - Number(b.rated_count || 0);
                });

                const minEntry = sorted[0];
                const maxEntry = sorted[sorted.length - 1];
                const hasRated = ratedEntries.length > 0;
                const hasRange = ratedEntries.length > 1 && (
                    Number(minEntry.level || 0) !== Number(maxEntry.level || 0)
                    || String(minEntry.rating_string || '0N') !== String(maxEntry.rating_string || '0N')
                );

                return {
                    entries,
                    assignedCount: entries.length,
                    ratedCount: ratedEntries.length,
                    hasRated,
                    hasRange,
                    maxLevel: hasRated ? Math.min(Math.max(Number(maxEntry.level || 0), 0), 5) : 0,
                    maxEntry,
                    minEntry
                };
            }

            getRecapComparisonMode() {
                if (window.HAS_AUDITEE_ANSWERS && document.getElementById('toggle-recap-auditee')?.checked) {
                    return 'auditee';
                }
                if (window.IS_SELF_ASSESSMENT_MODE && document.getElementById('toggle-recap-assessor')?.checked) {
                    return 'assessor';
                }
                return null;
            }
            createRecapTable(data) {
                const wrapper = document.createElement('div');
                wrapper.className = 'recap-table-wrapper table-responsive';

                const comparisonMode = this.getRecapComparisonMode();
                const showComparison = comparisonMode !== null;
                const auditeeScoresMap = (window.AUDITEE_GAMO_SCORES && typeof window.AUDITEE_GAMO_SCORES === 'object')
                    ? window.AUDITEE_GAMO_SCORES
                    : {};
                const assessorScoresMap = (window.ASSESSOR_GAMO_SCORES && typeof window.ASSESSOR_GAMO_SCORES === 'object')
                    ? window.ASSESSOR_GAMO_SCORES
                    : {};

                const table = document.createElement('table');
                table.className = `table table-sm table-bordered recap-table align-middle mb-0${showComparison ? ' has-auditee-recap' : ''}`;

                // Assessment Recapitulation Result Head
                const thead = document.createElement('thead');
                if (showComparison) {
                    const primaryGroupTitle = comparisonMode === 'assessor' ? 'Nilai Anda (Auditee)' : 'Nilai Assessor';
                    const comparisonGroupTitle = comparisonMode === 'assessor' ? 'Nilai Auditor' : 'Versi Auditee';
                    const comparisonLabelTitle = comparisonMode === 'assessor' ? 'Progres Auditor' : 'Auditee &amp; Progres';
                    thead.innerHTML = `
                        <tr>
                            <th rowspan="2" class="align-middle" style="width:55px;">No</th>
                            <th rowspan="2" class="align-middle" style="width:90px;">Domain</th>
                            <th rowspan="2" class="align-middle" style="width:90px;">Gamo</th>
                            <th rowspan="2" class="align-middle">Gamo Name</th>
                            <th colspan="3" class="text-center">${primaryGroupTitle}</th>
                            <th colspan="4" class="text-center recap-auditee-head">${comparisonGroupTitle}</th>
                            <th rowspan="2" class="text-center align-middle" style="width:85px;">Target</th>
                            <th rowspan="2" class="text-center align-middle" style="width:75px;">Gap</th>
                            <th rowspan="2" class="text-center align-middle" style="width:90px;">Max Level</th>
                            <th rowspan="2" class="text-center align-middle" style="width:95px;">Action</th>
                        </tr>
                        <tr>
                            <th style="width:80px;" class="text-center">Score</th>
                            <th style="width:85px;" class="text-center">Value</th>
                            <th style="width:80px;" class="text-center">Rating</th>
                            <th style="min-width:190px;" class="recap-auditee-head">${comparisonLabelTitle}</th>
                            <th style="width:75px;" class="text-center recap-auditee-head">Score</th>
                            <th style="width:80px;" class="text-center recap-auditee-head">Value</th>
                            <th style="width:75px;" class="text-center recap-auditee-head">Rating</th>
                        </tr>
                    `;
                } else {
                    thead.innerHTML = `
                        <tr>
                            <th style="width:60px;">No</th>
                            <th style="width:110px;">Domain</th>
                            <th style="width:100px;">Gamo</th>
                            <th>Gamo Name</th>
                            <th style="width:100px;" class="text-center">Score</th>
                            <th style="width:110px;" class="text-center">Value</th>
                            <th style="width:100px;" class="text-center">Rating</th>
                            <th style="width:100px;" class="text-center">Target</th>
                            <th style="width:100px;" class="text-center">Gap</th>
                            <th style="width:100px;" class="text-center">Max Level</th>
                            <th style="width:100px;" class="text-center">Action</th>
                        </tr>
                    `;
                }

                const levelColors = this.config.levelColors;
                const levelTextColors = this.config.levelTextColors;

                const renderComparisonCells = (title, subtext, hasProgress, item, badgeHtml = '', extraSubHtml = '') => {
                    const aLevel = Math.min(Math.max(Number(item.level || 0), 0), 5);
                    const aBg = levelColors[aLevel] || '#f8f9fa';
                    const aText = levelTextColors[aLevel] || '#6c757d';
                    const progressClass = hasProgress ? 'text-dark fw-semibold' : 'text-muted';

                    return `
                        <td class="recap-auditee-cell">
                            <div class="d-flex align-items-center flex-wrap gap-1">
                                <span class="fw-semibold text-truncate" style="max-width: 165px;" title="${this.escapeHtml(title)}">${this.escapeHtml(title)}</span>
                                ${badgeHtml}
                            </div>
                            <div class="${progressClass}" style="font-size: 0.74rem;">${this.escapeHtml(subtext)}</div>
                            ${extraSubHtml}
                        </td>
                        <td class="text-center fw-bold" style="background-color: ${aBg}; color: ${aText};">${aLevel}</td>
                        <td class="text-center fw-semibold text-dark">${this.escapeHtml(item.value_label || '0.00')}</td>
                        <td class="text-center fw-bold text-dark">${this.escapeHtml(item.rating_string || '0N')}</td>
                    `;
                };

                const renderAuditeeCells = (item, { isMax = false, assignedCount = 1, ratedCount = 0, rangeText = '', merged = false } = {}) => {
                    const progressText = merged && assignedCount > 1
                        ? `Tertinggi dari ${ratedCount}/${assignedCount} auditee · ${item.filled_count}/${item.total_activities} (${item.status_label})`
                        : (item.has_progress
                            ? `Sudah diisi · ${item.filled_count}/${item.total_activities} (${item.status_label})`
                            : `Belum diisi · 0/${item.total_activities} (${item.status_label})`);
                    const badgeHtml = isMax && assignedCount > 1
                        ? '<span class="badge rounded-pill bg-primary-subtle text-primary border" style="font-size: 0.64rem;">Tertinggi</span>'
                        : '';
                    const extraSubHtml = rangeText
                        ? `<div class="mt-1"><span class="recap-range-chip">Range: ${this.escapeHtml(rangeText)}</span></div>`
                        : '';
                    return renderComparisonCells(item.user_name || 'Auditee', progressText, Boolean(item.has_progress), item, badgeHtml, extraSubHtml);
                };

                const renderAssessorCells = (item) => {
                    const rated = Number(item.rated_count || 0);
                    const total = Number(item.total_activities || 0);
                    const progressText = rated > 0
                        ? `Sudah dinilai · ${rated}/${total} activity (${item.status_label || 'Draft'})`
                        : `Belum dinilai · 0/${total} activity (${item.status_label || 'Draft'})`;
                    return renderComparisonCells('Auditor / Assessor', progressText, rated > 0, item);
                };

                const tbody = document.createElement('tbody');
                let totalLevel = 0;
                let auditeeTotalLevel = 0;

                data.forEach((row, index) => {
                    const safeDomain = this.escapeHtml(row.domain);
                    const safeObjectiveId = this.escapeHtml(row.objectiveId);
                    const safeObjectiveName = this.escapeHtml(row.objectiveName);

                    const level = row.level;
                    totalLevel += level;

                    const bgColor = levelColors[level] || '#f8f9fa';
                    const textColor = levelTextColors[level] || '#6c757d';

                    const ratingDisplay = row.ratingString || '0N';
                    const valueDisplay = row.valueLabel || '0.00';
                    const maxCap = this.getMaxCapabilityForObjective(row.objectiveId);
                    const targetVal = this.getTargetCapabilityForObjective(row.objectiveId);
                    const gap = (targetVal === null || targetVal === undefined) ? null : (level - targetVal);
                    const gapIsNegative = gap !== null && gap < 0;
                    const gapIsPositive = gap !== null && gap > 0;
                    const gapDisplay = gap === null ? '-' : gap;
                    const targetDisplay = targetVal === null ? '-' : targetVal;

                    const gapClasses = ['gap-box'];
                    if (gapIsNegative) {
                        gapClasses.push('text-danger', 'fw-bold');
                    } else if (gapIsPositive) {
                        gapClasses.push('text-success', 'fw-bold');
                    } else {
                        gapClasses.push(gap === null ? 'text-muted' : 'text-dark', 'fw-bold');
                    }

                    const objectiveKey = String(row.objectiveId || '').trim().toUpperCase();
                    const auditeeAgg = comparisonMode === 'auditee'
                        ? this.getAuditeeGamoAggregation(row.objectiveId)
                        : null;
                    if (auditeeAgg) {
                        auditeeTotalLevel += auditeeAgg.maxLevel;
                    }
                    const rangeText = auditeeAgg && auditeeAgg.hasRange
                        ? `${auditeeAgg.minEntry.rating_string || '0N'} – ${auditeeAgg.maxEntry.rating_string || '0N'}`
                        : '';
                    const isMergedHighest = Boolean(comparisonMode === 'auditee' && this.mergeRecapAuditeeHighest);
                    const gamoAuditees = comparisonMode === 'auditee'
                        ? (isMergedHighest
                            ? (auditeeAgg?.maxEntry ? [auditeeAgg.maxEntry] : [])
                            : (auditeeAgg?.entries || []))
                        : [];
                    const assessorEntry = comparisonMode === 'assessor'
                        ? (assessorScoresMap[row.objectiveId] || assessorScoresMap[objectiveKey] || null)
                        : null;
                    const spanAttr = gamoAuditees.length > 1 ? ` rowspan="${gamoAuditees.length}"` : '';

                    let comparisonCellHtml = '';
                    if (comparisonMode === 'auditee') {
                        comparisonCellHtml = gamoAuditees.length > 0
                            ? renderAuditeeCells(gamoAuditees[0], {
                                isMax: Boolean(auditeeAgg?.hasRated && gamoAuditees[0] === auditeeAgg.maxEntry),
                                assignedCount: auditeeAgg?.assignedCount || 1,
                                ratedCount: auditeeAgg?.ratedCount || 0,
                                rangeText: (isMergedHighest || gamoAuditees[0] === auditeeAgg?.maxEntry) ? rangeText : '',
                                merged: isMergedHighest
                            })
                            : '<td colspan="4" class="text-center text-muted small recap-auditee-cell">Belum ditugaskan</td>';
                    } else if (comparisonMode === 'assessor') {
                        comparisonCellHtml = assessorEntry
                            ? renderAssessorCells(assessorEntry)
                            : '<td colspan="4" class="text-center text-muted small recap-auditee-cell">Belum dinilai</td>';
                    }

                    const tr = document.createElement('tr');
                    tr.innerHTML = `
                        <td class="text-center fw-semibold"${spanAttr}>${index + 1}</td>
                        <td class="fw-bold text-secondary"${spanAttr}>${safeDomain}</td>
                        <td${spanAttr}><span class="fw-bold text-primary">${safeObjectiveId}</span></td>
                        <td${spanAttr}><span class="small text-muted">${safeObjectiveName}</span></td>
                        <td class="text-center fw-bold"${spanAttr} style="background-color: ${bgColor}; color: ${textColor};">${level}</td>
                        <td class="text-center fw-semibold text-dark"${spanAttr}>${valueDisplay}</td>
                        <td class="text-center fw-bold text-dark"${spanAttr}>${ratingDisplay}</td>
                        ${comparisonCellHtml}
                        <td class="text-center text-muted"${spanAttr}>${targetDisplay}</td>
                        <td class="text-center"${spanAttr}><div class="${gapClasses.join(' ')}">${gapDisplay}</div></td>
                        <td class="text-center fw-bold text-secondary"${spanAttr}>${maxCap}</td>
                        <td class="text-center"${spanAttr}>
                            <a href="/assessment/${this.currentEvalId}/report-activity/${row.objectiveId}"
                               class="btn btn-xs btn-outline-primary rounded-pill py-1 px-3"
                               style="font-size: 0.7rem; font-weight: 600;"
                               title="View Activity Report">
                                Detail
                            </a>
                        </td>
                    `;
                    tbody.appendChild(tr);

                    for (let i = 1; i < gamoAuditees.length; i++) {
                        const extraTr = document.createElement('tr');
                        const isMaxRow = Boolean(auditeeAgg?.hasRated && gamoAuditees[i] === auditeeAgg.maxEntry);
                        extraTr.innerHTML = renderAuditeeCells(gamoAuditees[i], {
                            isMax: isMaxRow,
                            assignedCount: auditeeAgg?.assignedCount || 1,
                            ratedCount: auditeeAgg?.ratedCount || 0,
                            rangeText: isMaxRow ? rangeText : '',
                            merged: false
                        });
                        tbody.appendChild(extraTr);
                    }
                });

                const maturity = data.length > 0 ? (totalLevel / data.length).toFixed(2) : '0.00';

                let totalTarget = 0;
                let targetCount = 0;
                data.forEach(row => {
                    const targetVal = this.getTargetCapabilityForObjective(row.objectiveId);
                    if (targetVal !== null && targetVal !== undefined) {
                        totalTarget += targetVal;
                        targetCount++;
                    }
                });
                const avgTarget = targetCount > 0 ? (totalTarget / targetCount).toFixed(2) : '-';

                let totalMaxLevel = 0;
                data.forEach(row => {
                    totalMaxLevel += this.getMaxCapabilityForObjective(row.objectiveId);
                });
                const avgMaxLevel = data.length > 0 ? (totalMaxLevel / data.length).toFixed(2) : '0.00';

                const tfoot = document.createElement('tfoot');
                let comparisonFoot = '';
                if (comparisonMode === 'auditee') {
                    const auditeeMaturity = data.length > 0 ? (auditeeTotalLevel / data.length).toFixed(2) : '0.00';
                    const basisLabel = this.mergeRecapAuditeeHighest ? 'Tertinggi (Merged)' : 'Tertinggi per GAMO';
                    comparisonFoot = `
                        <td class="bg-light text-end small text-muted pe-2">${basisLabel}</td>
                        <td class="text-center recap-auditee-maturity-cell fw-bold" title="I&T Maturity Score Versi Auditee: rata-rata nilai tertinggi seluruh GAMO (${data.length} GAMO)">${auditeeMaturity}</td>
                        <td class="bg-light"></td>
                        <td class="bg-light"></td>
                    `;
                } else if (showComparison) {
                    comparisonFoot = '<td colspan="4" class="bg-light"></td>';
                }
                tfoot.innerHTML = `
                    <tr class="table-light fw-bold border-top-2">
                        <td colspan="4" class="text-end pe-3">I&T Maturity Score</td>
                        <td class="text-center bg-primary text-white">${maturity}</td>
                        <td class="bg-light"></td>
                        <td class="bg-light"></td>
                        ${comparisonFoot}
                        <td class="text-center bg-info text-white">${avgTarget}</td>
                        <td class="bg-light"></td>
                        <td class="text-center bg-secondary text-white">${avgMaxLevel}</td>
                        <td class="bg-light"></td>
                    </tr>
                `;

                table.appendChild(thead);
                table.appendChild(tbody);
                table.appendChild(tfoot);
                wrapper.appendChild(table);
                return wrapper;
            }

            getMaxCapabilityForObjective(objectiveId) {
                const allObjectives = this.config.allObjectives;
                const maxCaps = this.getMaximumCapabilityData();
                const index = allObjectives.indexOf(objectiveId);
                if (index !== -1 && index < maxCaps.length) {
                    return maxCaps[index];
                }
                return 5; // Default fallback
            }

            getMaximumCapabilityData() {
                return this.config.maxCaps;
            }

            getTargetCapabilityForObjective(objectiveId) {
                if (!objectiveId || !this.targetCapabilityMap) return null;
                const val = this.targetCapabilityMap[objectiveId];
                if (val === null || val === undefined || val === '') return null;
                const num = Number(val);
                return isNaN(num) ? null : num;
            }

            toggleRecapStandalone(show, data = []) {
                if (!this.recapStandaloneRow || !this.recapStandaloneWrapper || !this.recapStandaloneBody) {
                    return;
                }

                const summaryEl = document.getElementById('recap-auditee-summary');
                const assessorSummaryEl = document.getElementById('recap-assessor-summary');
                const otherAuditeesWrapper = document.getElementById('recap-other-auditees-wrapper');
                if (!show || !data.length) {
                    this.recapStandaloneRow.style.display = 'none';
                    this.recapStandaloneWrapper.style.display = 'none';
                    this.recapStandaloneBody.innerHTML = '';
                    if (otherAuditeesWrapper) {
                        otherAuditeesWrapper.innerHTML = '';
                        otherAuditeesWrapper.classList.add('d-none');
                    }
                    summaryEl?.classList.add('d-none');
                    assessorSummaryEl?.classList.add('d-none');
                    return;
                }

                const comparisonMode = this.getRecapComparisonMode();
                const highestMergeBtn = document.getElementById('btn-recap-auditee-highest');
                if (highestMergeBtn) {
                    highestMergeBtn.disabled = comparisonMode !== 'auditee';
                }
                if (summaryEl) {
                    if (comparisonMode === 'auditee') {
                        let assigned = 0;
                        let worked = 0;
                        let sumAuditeeMax = 0;
                        data.forEach(row => {
                            const agg = this.getAuditeeGamoAggregation(row.objectiveId);
                            if (agg.assignedCount > 0) {
                                assigned++;
                                if (agg.entries.some(item => item.has_progress)) {
                                    worked++;
                                }
                            }
                            sumAuditeeMax += agg.maxLevel;
                        });
                        const avgAuditee = data.length > 0 ? (sumAuditeeMax / data.length).toFixed(2) : '0.00';
                        summaryEl.textContent = assigned > 0
                            ? `GAMO dikerjakan auditee: ${worked} dari ${assigned} GAMO ditugaskan · Rata-rata I&T Maturity (Tertinggi): ${avgAuditee}`
                            : 'Belum ada GAMO yang ditugaskan ke auditee.';
                        summaryEl.classList.remove('d-none');
                    } else {
                        summaryEl.classList.add('d-none');
                    }
                }

                if (assessorSummaryEl) {
                    if (comparisonMode === 'assessor') {
                        const assessorMap = window.ASSESSOR_GAMO_SCORES || {};
                        let ratedGamos = 0;
                        data.forEach(row => {
                            const objectiveKey = String(row.objectiveId || '').trim().toUpperCase();
                            const entry = assessorMap[row.objectiveId] || assessorMap[objectiveKey];
                            if (entry && Number(entry.rated_count || 0) > 0) {
                                ratedGamos++;
                            }
                        });
                        assessorSummaryEl.textContent = data.length > 0
                            ? `GAMO sudah dinilai auditor: ${ratedGamos} dari ${data.length} GAMO yang ditugaskan`
                            : '';
                        assessorSummaryEl.classList.toggle('d-none', data.length === 0);
                    } else {
                        assessorSummaryEl.classList.add('d-none');
                    }
                }

                this.recapStandaloneBody.innerHTML = '';

                const tableContainer = document.createElement('div');
                tableContainer.className = 'bg-white p-4 rounded-lg border border-gray-200 shadow-sm';
                tableContainer.appendChild(this.createRecapTable(data));

                this.recapStandaloneBody.appendChild(tableContainer);
                this.renderOtherAuditeeRecap(otherAuditeesWrapper);
                this.recapStandaloneRow.style.display = 'flex';
                this.recapStandaloneWrapper.style.display = 'block';
            }

            renderOtherAuditeeRecap(container) {
                if (!container) {
                    return;
                }

                const otherRows = Array.isArray(window.OTHER_AUDITEE_SUMMARY_ROWS)
                    ? window.OTHER_AUDITEE_SUMMARY_ROWS
                    : [];
                const toggleChecked = Boolean(document.getElementById('toggle-recap-other-auditees')?.checked);

                if (!window.IS_SELF_ASSESSMENT_MODE || !toggleChecked || otherRows.length === 0) {
                    container.innerHTML = '';
                    container.classList.add('d-none');
                    return;
                }

                const levelColors = this.config.levelColors;
                const levelTextColors = this.config.levelTextColors;

                const bodyHtml = otherRows.map((item, idx) => {
                    const aLevel = Math.min(Math.max(Number(item.level || 0), 0), 5);
                    const aBg = levelColors[aLevel] || '#f8f9fa';
                    const aText = levelTextColors[aLevel] || '#6c757d';
                    const progressText = item.has_progress
                        ? `${item.filled_count}/${item.total_activities} activity`
                        : `0/${item.total_activities} activity`;

                    return `
                        <tr>
                            <td class="text-center fw-semibold">${idx + 1}</td>
                            <td class="fw-semibold">${this.escapeHtml(item.user_name || 'Auditee')}</td>
                            <td class="fw-bold text-secondary">${this.escapeHtml(item.domain || '')}</td>
                            <td><span class="fw-bold text-primary">${this.escapeHtml(item.objective_id || '')}</span></td>
                            <td><span class="small text-muted">${this.escapeHtml(item.objective_name || '')}</span></td>
                            <td class="text-center small">${this.escapeHtml(progressText)}</td>
                            <td class="text-center"><span class="badge bg-light text-dark border">${this.escapeHtml(item.status_label || 'Assigned')}</span></td>
                            <td class="text-center fw-bold" style="background-color: ${aBg}; color: ${aText};">${aLevel}</td>
                            <td class="text-center fw-semibold">${this.escapeHtml(item.value_label || '0.00')}</td>
                            <td class="text-center fw-bold">${this.escapeHtml(item.rating_string || '0N')}</td>
                        </tr>
                    `;
                }).join('');

                container.innerHTML = `
                    <div class="bg-white p-4 rounded-lg border border-gray-200 shadow-sm">
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                            <div>
                                <h6 class="fw-bold text-primary mb-0">
                                    <i class="fas fa-users me-2"></i>Hasil Auditee Lain
                                </h6>
                                <div class="small text-muted">Ringkasan penilaian auditee lain pada assessment ini (hanya baca, tidak dapat diubah).</div>
                            </div>
                            <span class="badge bg-light text-secondary border">Read-Only</span>
                        </div>
                        <div class="recap-table-wrapper table-responsive">
                            <table class="table table-sm table-bordered recap-table align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th style="width:55px;" class="text-center">No</th>
                                        <th style="min-width:160px;">Auditee</th>
                                        <th style="width:85px;">Domain</th>
                                        <th style="width:90px;">Gamo</th>
                                        <th>Gamo Name</th>
                                        <th style="width:130px;" class="text-center">Progres</th>
                                        <th style="width:110px;" class="text-center">Status</th>
                                        <th style="width:80px;" class="text-center">Score</th>
                                        <th style="width:85px;" class="text-center">Value</th>
                                        <th style="width:80px;" class="text-center">Rating</th>
                                    </tr>
                                </thead>
                                <tbody>${bodyHtml}</tbody>
                            </table>
                        </div>
                    </div>
                `;
                container.classList.remove('d-none');
            }

            toggleDiagramStandalone(show, data = []) {
                const maturityContainer = document.getElementById('diagram-maturity-container');

                if (!this.diagramStandaloneRow || !this.diagramStandaloneWrapper || !this.diagramStandaloneBody) {
                    return;
                }

                if (!show || !data.length) {
                    this.diagramStandaloneRow.style.display = 'none';
                    this.diagramStandaloneWrapper.style.display = 'none';
                    this.diagramStandaloneBody.innerHTML = '';
                    if (maturityContainer) maturityContainer.style.display = 'none';
                    if (this.diagramChartInstance) {
                        this.diagramChartInstance.destroy();
                        this.diagramChartInstance = null;
                    }
                    return;
                }

                this.diagramStandaloneBody.innerHTML = '';

                const container = document.createElement('div');
                container.className = 'bg-white p-4 rounded-lg border border-gray-200 shadow-sm';
                container.innerHTML = '<canvas id="diagramRadarChart" height="640" class="w-100"></canvas>';
                this.diagramStandaloneBody.appendChild(container);

                this.diagramStandaloneRow.style.display = 'flex';
                this.diagramStandaloneWrapper.style.display = 'block';
                if (maturityContainer) maturityContainer.style.display = 'block';

                this.renderDiagramChart(data);
            }

            renderDiagramChart(data) {
                const ctx = document.getElementById('diagramRadarChart');
                if (!ctx) return;

                if (this.diagramChartInstance) {
                    this.diagramChartInstance.destroy();
                }

                const labels = data.map(item => item.objectiveId);
                const agreedData = data.map(item => item.level);
                const dataMaximum = this.getMaximumCapabilityData();
                const maxDataSliced = dataMaximum.slice(0, labels.length);
                const targetData = labels.map(id => this.getTargetCapabilityForObjective(id));

                // Calculate Maturity Level (Assessor + optional Auditee Self-Assessment Highest)
                const totalLevel = agreedData.reduce((sum, val) => sum + val, 0);
                const maturity = data.length > 0 ? (totalLevel / data.length).toFixed(2) : '0.00';

                const includeAuditeeDiagram = Boolean(window.HAS_AUDITEE_ANSWERS && this.showAuditeeInDiagram);
                const auditeeAggs = includeAuditeeDiagram
                    ? data.map(item => this.getAuditeeGamoAggregation(item.objectiveId))
                    : [];
                const auditeeData = auditeeAggs.map(agg => agg.maxLevel);
                const auditeeMaturity = (includeAuditeeDiagram && data.length > 0)
                    ? (auditeeData.reduce((sum, val) => sum + val, 0) / data.length).toFixed(2)
                    : null;

                // Update static maturity elements
                const maturityLabelEl = document.getElementById('diagram-maturity-label');
                if (maturityLabelEl) {
                    maturityLabelEl.textContent = includeAuditeeDiagram ? 'I&T Maturity Score (Assessor)' : 'I&T Maturity Score';
                }
                const maturityValueDiv = document.getElementById('diagram-maturity-value');
                if (maturityValueDiv) {
                    maturityValueDiv.textContent = maturity;
                }
                const auditeeMaturityBlock = document.getElementById('diagram-auditee-maturity-block');
                const auditeeMaturityValue = document.getElementById('diagram-auditee-maturity-value');
                const auditeeMaturityMeta = document.getElementById('diagram-auditee-maturity-meta');
                if (auditeeMaturityBlock && auditeeMaturityValue) {
                    if (includeAuditeeDiagram && auditeeMaturity !== null) {
                        auditeeMaturityValue.textContent = auditeeMaturity;
                        if (auditeeMaturityMeta) {
                            auditeeMaturityMeta.textContent = `Rata-rata nilai tertinggi (${data.length} GAMO)`;
                        }
                        auditeeMaturityBlock.classList.remove('d-none');
                    } else {
                        auditeeMaturityBlock.classList.add('d-none');
                    }
                }

                const datasets = [{
                    label: includeAuditeeDiagram ? 'Capability Level (Assessor)' : 'Capability Level',
                    data: agreedData,
                    fill: true,
                    backgroundColor: 'rgba(54, 162, 235, 0.18)',
                    borderColor: 'rgb(37, 99, 235)',
                    pointBackgroundColor: 'rgb(37, 99, 235)',
                    pointBorderColor: '#fff',
                    pointHoverBackgroundColor: '#fff',
                    pointHoverBorderColor: 'rgb(37, 99, 235)'
                }];

                if (includeAuditeeDiagram) {
                    datasets.push({
                        label: 'Self-Assessment Auditee (Tertinggi)',
                        data: auditeeData,
                        fill: true,
                        backgroundColor: 'rgba(124, 58, 237, 0.14)',
                        borderColor: 'rgb(124, 58, 237)',
                        pointBackgroundColor: 'rgb(124, 58, 237)',
                        pointBorderColor: '#fff',
                        pointHoverBackgroundColor: '#fff',
                        pointHoverBorderColor: 'rgb(124, 58, 237)'
                    });
                }

                datasets.push({
                    label: 'Target Capability',
                    data: targetData,
                    fill: true,
                    backgroundColor: 'rgba(16, 185, 129, 0.18)',
                    borderColor: 'rgb(16, 185, 129)',
                    pointBackgroundColor: 'rgb(16, 185, 129)',
                    pointBorderColor: '#fff',
                    pointHoverBackgroundColor: '#fff',
                    pointHoverBorderColor: 'rgb(16, 185, 129)'
                }, {
                    label: 'Maximum Capability',
                    data: maxDataSliced,
                    fill: true,
                    backgroundColor: 'rgba(255, 159, 64, 0.25)',
                    borderColor: 'rgb(255, 159, 64)',
                    pointBackgroundColor: 'rgb(255, 159, 64)',
                    pointBorderColor: '#fff',
                    pointHoverBackgroundColor: '#fff',
                    pointHoverBorderColor: 'rgb(255, 159, 64)'
                });

                this.diagramChartInstance = new Chart(ctx, {
                    type: 'radar',
                    data: {
                        labels,
                        datasets
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        elements: {
                            line: {
                                borderWidth: 3
                            }
                        },
                        scales: {
                            r: {
                                angleLines: {
                                    display: true
                                },
                                suggestedMin: 0,
                                suggestedMax: 5,
                                ticks: {
                                    stepSize: 1,
                                    backdropColor: 'transparent'
                                },
                                pointLabels: {
                                    font: {
                                        size: labels.length > 30 ? 9 : 11,
                                        family: 'Inter, "Helvetica Neue", Arial, sans-serif'
                                    }
                                }
                            }
                        },
                        plugins: {
                            legend: {
                                position: 'top'
                            },
                            title: {
                                display: true,
                                text: `Hasil I&T Maturity Assessment ${spiderDiagramClientName} - ${data.length} Governance & Management Objective`,
                                font: {
                                    size: 18,
                                    weight: 'bold'
                                }
                            },
                            tooltip: {
                                callbacks: {
                                    title: (tooltipItems) => tooltipItems[0]?.label || '',
                                    label: (ctx) => {
                                        if (includeAuditeeDiagram && ctx.datasetIndex === 1) {
                                            const agg = auditeeAggs[ctx.dataIndex];
                                            if (agg && agg.hasRated && agg.maxEntry) {
                                                const rangePart = agg.hasRange
                                                    ? ` · Range: ${agg.minEntry.rating_string}–${agg.maxEntry.rating_string}`
                                                    : '';
                                                return `${ctx.dataset.label}: ${ctx.formattedValue} (${agg.maxEntry.rating_string} · ${agg.maxEntry.user_name}${rangePart})`;
                                            }
                                            return `${ctx.dataset.label}: 0 (Belum dinilai)`;
                                        }
                                        return `${ctx.dataset.label}: ${ctx.formattedValue}`;
                                    }
                                }
                            }
                        }
                    }
                });
            }

            createDomainChartRow({
                objectiveId,
                objectiveName,
                level,
                valueLabel = '0.00',
                ratingString = '0N',
                ratings = {},
                meta = {},
                maxCapability = 5
            }) {
                const tr = document.createElement('tr');

                // Gamo Column (ID)
                const tdGamo = document.createElement('td');
                tdGamo.innerHTML = `<span class="fw-bold text-primary">${objectiveId}</span>`;
                tr.appendChild(tdGamo);

                // Gamo Name Column
                const tdGamoName = document.createElement('td');
                tdGamoName.innerHTML =
                    `<span class="small text-muted text-truncate d-block" style="max-width: 300px;" title="${objectiveName}">${objectiveName}</span>`;
                tr.appendChild(tdGamoName);

                const unifiedLevelColor = '#0f6ad9';

                // Level 0-5 Columns
                for (let i = 0; i <= 5; i++) {
                    const tdLevel = document.createElement('td');
                    tdLevel.className = 'text-center p-0';
                    tdLevel.style.height = '26px';

                    if (i <= level) {
                        tdLevel.style.backgroundColor = unifiedLevelColor;
                        tdLevel.style.color = unifiedLevelColor;
                        tdLevel.innerHTML =
                            `<span class="d-block w-100" style="line-height: 24px; font-size: 0.78rem; font-weight: 600; color: inherit;">${i}</span>`;
                    } else {
                        tdLevel.style.backgroundColor = '#f8f9fa';
                        tdLevel.innerHTML =
                            `<span class="d-block w-100 text-muted" style="line-height: 24px; font-size: 0.78rem; opacity: 0.45;">-</span>`;
                    }
                    tr.appendChild(tdLevel);
                }

                const tdValue = document.createElement('td');
                tdValue.className = 'text-center fw-semibold text-dark';
                tdValue.textContent = valueLabel;
                tr.appendChild(tdValue);

                // Rating Column
                const tdCurrent = document.createElement('td');
                tdCurrent.className = 'text-center';
                const averageNote = meta && typeof meta.average === 'number' ?
                    `<div class="mt-1"><small class="text-muted">Avg: ${meta.average.toFixed(2)}</small></div>` :
                    '';

                tdCurrent.innerHTML = `
            <span class="fw-bold" style="font-size: 1rem;">${ratingString}</span>
            ${averageNote}
        `;
                tr.appendChild(tdCurrent);

                // Maximum Capability Column
                const tdMax = document.createElement('td');
                tdMax.className = 'text-center fw-bold text-secondary';
                tdMax.textContent = maxCapability;
                tr.appendChild(tdMax);

                return tr;
            }

            getDomainFullName(domainCode) {
                return this.config.domainNames[domainCode] || domainCode;
            }

            parseNotePayload(rawValue, rawEvidence = null) {
                const emptyPayload = {
                    evidence: '',
                    note: ''
                };

                const normalizeText = (value) => {
                    if (value === null || value === undefined) {
                        return '';
                    }

                    return typeof value === 'string' ? value : String(value);
                };

                if (rawEvidence !== null && rawEvidence !== undefined) {
                    return {
                        evidence: normalizeText(rawEvidence),
                        note: normalizeText(rawValue)
                    };
                }

                if (rawValue === null || rawValue === undefined || rawValue === '') {
                    return emptyPayload;
                }

                if (typeof rawValue === 'object') {
                    return {
                        evidence: normalizeText(rawValue.evidence || rawValue.comment || ''),
                        note: normalizeText(rawValue.note || rawValue.notes || '')
                    };
                }

                if (typeof rawValue === 'string') {
                    try {
                        const parsed = JSON.parse(rawValue);
                        if (parsed && typeof parsed === 'object' && !Array.isArray(parsed)) {
                            return {
                                evidence: normalizeText(parsed.evidence || parsed.comment || ''),
                                note: normalizeText(parsed.note || parsed.notes || '')
                            };
                        }
                    } catch (error) {
                        // Plain text without an evidence field must remain a note.
                    }

                    return {
                        evidence: '',
                        note: rawValue
                    };
                }

                return emptyPayload;
            }

            setupFinishUnlockButtons() {
                const finishBtn = document.getElementById('btn-finish-assessment');
                const unlockBtn = document.getElementById('btn-unlock-assessment');

                if (finishBtn) {
                    finishBtn.addEventListener('click', async () => {
                        const confirmed = await this.confirmAction({
                            title: 'Selesaikan assessment ini?',
                            text: 'Status akan berubah menjadi selesai dan semua field terkunci sampai Anda memilih Edit.',
                            icon: 'warning',
                            confirmButtonText: 'Ya, selesaikan'
                        });
                        if (confirmed) {
                            this.finishAssessment();
                        }
                    });
                }

                if (unlockBtn) {
                    unlockBtn.addEventListener('click', async () => {
                        const confirmed = await this.confirmAction({
                            title: 'Buka mode edit?',
                            text: 'Assessment akan dibuka kembali sehingga Anda bisa melakukan perubahan.',
                            icon: 'info',
                            confirmButtonText: 'Ya, edit sekarang'
                        });
                        if (confirmed) {
                            this.unlockAssessment();
                        }
                    });
                }
            }

            setActionButtonsDisabled(disabled) {
                ['save-assessment', 'btn-finish-assessment', 'btn-unlock-assessment'].forEach(id => {
                    const btn = document.getElementById(id);
                    if (btn) {
                        btn.disabled = disabled;
                        btn.classList.toggle('disabled', disabled);
                    }
                });
            }

            async confirmAction({
                title = 'Are you sure?',
                text = '',
                icon = 'question',
                confirmButtonText = 'Yes',
                cancelButtonText = 'Cancel'
            } = {}) {
                if (window.Swal) {
                    const result = await Swal.fire({
                        title,
                        text,
                        icon,
                        showCancelButton: true,
                        confirmButtonColor: '#0f6ad9',
                        cancelButtonColor: '#6c757d',
                        confirmButtonText,
                        cancelButtonText
                    });
                    return result.isConfirmed;
                }
                return confirm(text || title);
            }

            async showAlert({
                title = 'Done',
                text = '',
                icon = 'success',
                confirmButtonText = 'OK'
            } = {}) {
                if (window.Swal) {
                    await Swal.fire({
                        title,
                        text,
                        icon,
                        confirmButtonColor: '#0f6ad9',
                        confirmButtonText
                    });
                    return;
                }
                alert(text || title);
            }

            checkInitialStatus() {
                this.updateStatusUI(this.status);
                if (this.status === 'finished') {
                    this.lockInterface();
                }
            }

            updateStatusUI(status) {
                const finishBtn = document.getElementById('btn-finish-assessment');
                const unlockBtn = document.getElementById('btn-unlock-assessment');
                const statusBadge = document.getElementById('status-badge');
                const statusText = statusBadge ? statusBadge.querySelector('.status-text') : null;
                const saveBtn = document.getElementById('save-assessment');

                if (status === 'finished') {
                    if (finishBtn) finishBtn.style.display = 'none';
                    if (unlockBtn) unlockBtn.style.display = window.IS_SELF_ASSESSMENT_MODE ? 'none' : 'inline-flex';
                    if (statusBadge) {
                        statusBadge.className = 'assessment-status-chip status-finished';
                    }
                    if (statusText) {
                        statusText.textContent = 'Finished';
                    }
                    if (saveBtn) saveBtn.style.display = 'none';
                    const submitBtn = document.getElementById('submit-self-assessment');
                    if (submitBtn) submitBtn.style.display = 'none';
                } else {
                    if (finishBtn) finishBtn.style.display = window.IS_SELF_ASSESSMENT_MODE ? 'none' : 'inline-flex';
                    if (unlockBtn) unlockBtn.style.display = 'none';
                    if (statusBadge) {
                        statusBadge.className = 'assessment-status-chip status-draft';
                    }
                    if (statusText) {
                        statusText.textContent = 'Draft';
                    }
                    if (saveBtn) saveBtn.style.display = 'inline-flex';
                    const submitBtn = document.getElementById('submit-self-assessment');
                    if (submitBtn) submitBtn.style.display = 'inline-flex';
                }
            }

            async finishAssessment() {
                if (!this.canManageAssessment) return;
                this.setActionButtonsDisabled(true);
                try {
                    const response = await fetch(`/assessment/${this.currentEvalId}/finish`, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                        }
                    });

                    if (!response.ok) {
                        const payload = await response.json().catch(() => ({}));
                        throw new Error(payload.message || 'Failed to finish assessment');
                    }

                    this.status = 'finished';
                    this.updateStatusUI('finished');
                    this.lockInterface();
                    await this.showAlert({
                        title: 'Assessment selesai',
                        text: window.HAS_AUDITEE_ANSWERS
                            ? 'Penilaian dikunci dan sesi konfirmasi Auditee dibuka.'
                            : 'Semua input dikunci. Gunakan tombol Edit bila perlu mengubah.',
                        icon: 'success'
                    });
                    if (window.HAS_AUDITEE_ANSWERS) {
                        window.location.reload();
                    }
                } catch (error) {
                    console.error('Error finishing assessment:', error);
                    await this.showAlert({
                        title: 'Gagal menyelesaikan',
                        text: error.message || 'Silakan coba beberapa saat lagi.',
                        icon: 'error'
                    });
                } finally {
                    this.setActionButtonsDisabled(false);
                }
            }

            async unlockAssessment() {
                if (!this.canManageAssessment) return;
                this.setActionButtonsDisabled(true);
                try {
                    const response = await fetch(`/assessment/${this.currentEvalId}/unlock`, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                        }
                    });

                    if (!response.ok) {
                        const payload = await response.json().catch(() => ({}));
                        throw new Error(payload.message || 'Failed to enable editing');
                    }

                    this.status = 'in_progress';
                    this.updateStatusUI('in_progress');
                    this.unlockInterface();
                    await this.showAlert({
                        title: 'Mode edit aktif',
                        text: 'Anda sudah bisa memperbarui assessment kembali.',
                        icon: 'success'
                    });
                    if (window.HAS_AUDITEE_ANSWERS) {
                        window.location.reload();
                    }
                } catch (error) {
                    console.error('Error unlocking assessment:', error);
                    await this.showAlert({
                        title: 'Gagal mengaktifkan mode edit',
                        text: error.message || 'Silakan coba beberapa saat lagi.',
                        icon: 'error'
                    });
                } finally {
                    this.setActionButtonsDisabled(false);
                }
            }

            lockInterface() {
                const selectors = [
                    '.activity-rating-select',
                    '.evidence-input',
                    '.note-input',
                    '.evidence-history-select',
                    '.evidence-modal-trigger'
                ];
                document.querySelectorAll(selectors.join(',')).forEach(el => {
                    el.disabled = true;
                    if (el.tagName === 'TEXTAREA') {
                        el.readOnly = true;
                        el.classList.add('bg-light');
                    }
                });


            }

            unlockInterface() {
                if (!this.canManageAssessment) return;
                const selectors = [
                    '.activity-rating-select',
                    '.evidence-input',
                    '.note-input',
                    '.evidence-history-select',
                    '.evidence-modal-trigger'
                ];
                document.querySelectorAll(selectors.join(',')).forEach(el => {
                    el.disabled = false;
                    if (el.tagName === 'TEXTAREA') {
                        el.readOnly = false;
                        el.classList.remove('bg-light');
                    }
                });


            }

            openRecapInNewTab() {
                const data = this.buildGamoRecapData();
                if (!data.length) {
                    this.showNotification('No data available for recap', 'warning');
                    return;
                }

                const newWindow = window.open('', '_blank');
                if (!newWindow) {
                    this.showNotification('Pop-up blocked. Please allow pop-ups for this site.', 'error');
                    return;
                }

                const labels = data.map(item => item.domain);
                const targetMap = this.targetCapabilityMap || {};
                const targetData = data.map(item => targetMap[item.objectiveId] ?? null);

                // Maximum Capability Data from Step 4 reference
                const dataMaximum = [
                    4, 5, 4, 4, 4, 5, 4, 5, 4, 5, 5, 4, 5, 4, 5, 5, 5, 5, 5, 5,
                    4, 4, 5, 5, 4, 5, 5, 5, 5, 4, 5, 5, 5, 5, 4, 5, 5, 5, 5, 4
                ];
                const maxDataSliced = dataMaximum.slice(0, labels.length);

                const htmlContent = `
            <!DOCTYPE html>
            <html>
            <head>
                <title>Assessment Recap</title>
                <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
                <script src="https://cdn.jsdelivr.net/npm/chart.js"><\/script>
                <style>
                    body { padding: 20px; background-color: #f8f9fa; }
                    .card { margin-bottom: 20px; box-shadow: 0 0.125rem 0.25rem rgba(0,0,0,0.075); border: none; }
                    .card-header { background-color: #0d6efd; color: white; padding: 1rem; }
                    .table th { background-color: #f8f9fa; }
                </style>
            </head>
            <body>
                <div class="container">
                    <div class="card shadow-sm mb-4">
                        <div class="card-header bg-primary text-white py-3">
                            <h6 class="mb-0">Agreed Target Capability Radar</h6>
                        </div>
                        <div class="card-body" style="padding: 1rem;">
                            <div class="mt-2" style="max-width:600px; margin:auto;">
                                <canvas id="recapRadarChart" height="600"></canvas>
                            </div>
                        </div>
                    </div>
                    
                    <div class="card shadow-sm">
                        <div class="card-header bg-primary text-white py-3">
                            <h6 class="mb-0">Capability Level Summary</h6>
                        </div>
                        <div class="card-body p-0">
                            <table class="table table-bordered table-striped mb-0">
                                <thead>
                                    <tr>
                                        <th>Domain</th>
                                        <th>Level</th>
                                        <th>Rating</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    ${data.map(row => `
                                                                                                        <tr>
                                                                                                            <td>${row.domain}</td>
                                                                                                            <td>${row.level}</td>
                                                                                                            <td>
                                                                                                                <div class="d-flex gap-1">
                                                                                                                    ${Object.entries(row.ratings).map(([lvl, rating]) => 
                                                                                                                        `<span class="badge ${rating === 'F' ? 'bg-success' : (rating === 'L' ? 'bg-warning text-dark' : (rating === 'P' ? 'bg-info text-dark' : 'bg-secondary'))}">${lvl}:${rating}</span>`
                                                                                                                    ).join('')}
                                                                                                                </div>
                                                                                                            </td>
                                                                                                        </tr>
                                                                                                    `).join('')}
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <script>
                    const ctx = document.getElementById('recapRadarChart').getContext('2d');
                    new Chart(ctx, {
                        type: 'radar',
                        data: {
                            labels: ${JSON.stringify(labels)},
                            datasets: [{
                                label: 'Agreed Target Capability',
                                data: ${JSON.stringify(targetData)},
                                fill: true,
                                backgroundColor: 'rgba(54, 162, 235, 0.2)',
                                borderColor: 'rgb(54, 162, 235)',
                                pointBackgroundColor: 'rgb(54, 162, 235)',
                                pointBorderColor: '#fff',
                                pointHoverBackgroundColor: '#fff',
                                pointHoverBorderColor: 'rgb(54, 162, 235)'
                            }, {
                                label: 'Maximum Capability',
                                data: ${JSON.stringify(maxDataSliced)},
                                fill: true,
                                backgroundColor: 'rgba(255, 159, 64, 0.2)',
                                borderColor: 'rgb(255, 159, 64)',
                                pointBackgroundColor: 'rgb(255, 159, 64)',
                                pointBorderColor: '#fff',
                                pointHoverBackgroundColor: '#fff',
                                pointHoverBorderColor: 'rgb(255, 159, 64)'
                            }]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            elements: {
                                line: { borderWidth: 3 }
                            },
                            scales: {
                                r: {
                                    angleLines: { display: true },
                                    suggestedMin: 0,
                                    suggestedMax: 5,
                                    ticks: {
                                        stepSize: 1,
                                        backdropColor: 'transparent'
                                    },
                                    pointLabels: {
                                        font: { size: 11 }
                                    }
                                }
                            },
                            plugins: {
                                legend: { position: 'top' },
                                title: { display: false }
                            }
                        }
                    });
                <\/script>
            </body>
            </html>
        `;

                newWindow.document.write(htmlContent);
                newWindow.document.close();
            }
        }

        document.addEventListener('DOMContentLoaded', () => {
            const canManageAssessmentFlag = window.CAN_MANAGE_ASSESSMENT === true || window.CAN_MANAGE_ASSESSMENT === 'true';
            new COBITAssessmentManager({{ $evalId }}, '{{ $evaluation->status ?? 'draft' }}', canManageAssessmentFlag);
            initAssessmentToolbarSticky();
        });

        function initAssessmentToolbarSticky() {
            const toolbarAnchor = document.getElementById('assessment-toolbar-anchor');
            const toolbar = document.getElementById('assessment-toolbar');

            if (!toolbarAnchor || !toolbar) {
                return;
            }

            const breadcrumbWrapper = document.querySelector('.breadcrumb-wrapper');

            const getTopOffset = () => {
                const rootStyles = window.getComputedStyle(document.documentElement);
                const navbarHeight = parseFloat(rootStyles.getPropertyValue('--navbar-height')) || 68;
                const breadcrumbHeight = breadcrumbWrapper ? breadcrumbWrapper.offsetHeight : 0;

                return Math.round(navbarHeight + breadcrumbHeight + 12);
            };

            const syncToolbarState = () => {
                const anchorRect = toolbarAnchor.getBoundingClientRect();
                const topOffset = getTopOffset();
                const shouldStick = anchorRect.top <= topOffset;

                toolbar.classList.toggle('is-sticky', shouldStick);

                if (shouldStick) {
                    toolbar.style.top = `${topOffset}px`;
                    toolbar.style.left = `${anchorRect.left}px`;
                    toolbar.style.width = `${anchorRect.width}px`;
                    toolbarAnchor.style.minHeight = `${toolbar.offsetHeight}px`;
                } else {
                    toolbar.style.top = '';
                    toolbar.style.left = '';
                    toolbar.style.width = '';
                    toolbarAnchor.style.minHeight = '';
                }
            };

            const requestSync = () => window.requestAnimationFrame(syncToolbarState);

            window.addEventListener('scroll', requestSync, {
                passive: true
            });
            window.addEventListener('resize', requestSync);

            if ('ResizeObserver' in window) {
                const observer = new ResizeObserver(requestSync);
                observer.observe(toolbarAnchor);
                observer.observe(toolbar);

                if (breadcrumbWrapper) {
                    observer.observe(breadcrumbWrapper);
                }
            }

            requestSync();
        }
    </script>

    {{-- Custom CSS for better styling --}}
    <style>
        .objective-card {
            transition: transform 0.2s ease-in-out;
        }

        .assessment-status-chip {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            padding: 0.35rem 0.9rem;
            border-radius: 999px;
            font-weight: 600;
            font-size: 0.85rem;
            border: 1px solid transparent;
            box-shadow: inset 0 0 0 1px rgba(255, 255, 255, 0.1);
        }

        .assessment-status-chip .status-dot {
            width: 0.55rem;
            height: 0.55rem;
            border-radius: 50%;
            background: currentColor;
            display: inline-block;
            box-shadow: 0 0 0 4px rgba(255, 255, 255, 0.25);
        }

        .assessment-status-chip.status-draft {
            background: rgba(255, 255, 255, 0.12);
            color: rgba(255, 255, 255, 0.85);
            border-color: rgba(255, 255, 255, 0.25);
        }

        .assessment-status-chip.status-finished {
            background: rgba(16, 185, 129, 0.18);
            color: #d9ffe4;
            border-color: rgba(16, 185, 129, 0.45);
        }

        .objective-card:hover {
            transform: translateY(-5px);
        }

        .card {
            border: none;
            border-radius: 10px;
            overflow: hidden;
        }

        .hero-card {
            overflow: visible;
        }

        .card-header {
            border-bottom: none;
        }

        .objective-header {
            background-color: #0f2b5c;
            color: #fff;
            border-bottom: 1px solid rgba(255, 255, 255, 0.15);
        }

        .objective-title {
            font-size: 1.15rem;
            font-weight: 600;
        }

        .objective-domain {
            font-size: 0.95rem;
            opacity: 0.85;
        }

        .objective-stat {
            font-size: 0.9rem;
        }

        .capability-badge {
            display: inline-block;
            padding: 0.35rem 0.8rem;
            border-radius: 999px;
            font-weight: 600;
        }

        .capability-badge.badge-level-0 {
            background-color: #FF4F30;
            color: #FFffff;
        }

        .capability-badge.badge-level-1 {
            background-color: #f8d7da;
            color: #58151c;
        }

        .capability-badge.badge-level-2 {
            background-color: #fff3cd;
            color: #664d03;
        }

        .capability-badge.badge-level-3 {
            background-color: #cff4fc;
            color: #055160;
        }

        .capability-badge.badge-level-4 {
            background-color: #dbe4ff;
            color: #102a5b;
        }

        .capability-badge.badge-level-5 {
            background-color: #d1e7dd;
            color: #0f5132;
        }

        .objective-description-text,
        .objective-purpose-text {
            font-size: 0.95rem;
            line-height: 1.5;
            color: rgba(255, 255, 255, 0.9);
        }

        .objective-summary {
            display: flex;
            gap: 1.25rem;
            flex-wrap: wrap;
        }

        .summary-column {
            flex: 1 1 260px;
            background-color: rgba(255, 255, 255, 0.08);
            border-radius: 0.5rem;
            padding: 0.85rem 1rem;
        }

        .summary-label {
            font-size: 0.8rem;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            margin-bottom: 0.35rem;
            opacity: 0.75;
        }

        .practice-summary-block {
            margin: 1rem 1.25rem 0;
            border: 1px solid var(--bs-border-color, #dee2e6);
            border-radius: 0.35rem;
            overflow: hidden;
            background: var(--bs-body-bg, #fff);
            box-shadow: none;
        }

        .practice-summary-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 1rem;
            padding: 0.75rem 0.95rem;
            background: var(--bs-light, #f8f9fa);
            border-bottom: 1px solid var(--bs-border-color, #dee2e6);
        }

        .practice-summary-toggle {
            width: 100%;
            border: none;
            appearance: none;
            font: inherit;
            color: inherit;
            text-align: left;
            cursor: pointer;
            box-shadow: none;
        }

        .practice-summary-toggle .toggle-indicator {
            color: var(--bs-secondary-color, #6c757d);
            transition: transform 0.25s ease;
        }

        .practice-summary-block.collapsed .toggle-indicator {
            transform: rotate(180deg);
        }

        .practice-summary-content {
            background: var(--bs-body-bg, #fff);
        }

        .practice-summary-title {
            font-size: 0.98rem;
            font-weight: 700;
            color: var(--bs-body-color, #212529);
        }

        .practice-summary-subtitle {
            font-size: 0.8rem;
            color: var(--bs-secondary-color, #6c757d);
        }

        .practice-summary-table {
            margin-bottom: 0;
        }

        .practice-summary-table thead th {
            background: var(--bs-tertiary-bg, #f8f9fa);
            color: var(--bs-body-color, #212529);
            border-color: var(--bs-border-color, #dee2e6);
            font-weight: 700;
            letter-spacing: 0.01em;
            padding: 0.35rem 0.4rem;
        }

        .practice-summary-table td,
        .practice-summary-table th {
            border-color: var(--bs-border-color, #dee2e6);
            vertical-align: middle;
            padding: 0.32rem 0.4rem;
        }

        .practice-summary-table tbody td {
            background: var(--bs-body-bg, #fff);
            color: var(--bs-body-color, #212529);
        }

        .practice-summary-table tfoot td {
            background: var(--bs-light, #f8f9fa);
            color: var(--bs-body-color, #212529);
        }

        .practice-summary-table tfoot .practice-summary-metric-row td {
            background: var(--bs-light, #f8f9fa);
            border-top-color: var(--bs-border-color, #dee2e6);
        }

        .practice-summary-table .practice-cell {
            min-width: 320px;
        }

        .practice-summary-code {
            font-weight: 700;
            color: var(--bs-body-color, #212529);
        }

        .practice-summary-name {
            color: var(--bs-secondary-color, #6c757d);
        }

        .practice-summary-table .level-col,
        .practice-summary-table .total-col {
            width: 88px;
        }

        .practice-summary-metric-value {
            display: inline-block;
            min-width: 72px;
            font-size: 1rem;
            font-weight: 700;
            color: var(--bs-body-color, #212529);
        }

        .btn-group .btn {
            border-radius: 0;
        }

        .btn-group .btn:first-child {
            border-top-left-radius: 0.375rem;
            border-bottom-left-radius: 0.375rem;
        }

        .btn-group .btn:last-child {
            border-top-right-radius: 0.375rem;
            border-bottom-right-radius: 0.375rem;
        }

        .badge {
            font-size: 0.75rem;
        }

        .assessment-toolbar-anchor {
            position: relative;
        }

        .domain-tabs-wrapper {
            background: #f7f9ff;
            border-radius: 0.8rem;
            padding: 0.25rem 0.5rem 0.2rem;
            border: 1px solid #e1e6f5;
            overflow: hidden;
            transition: box-shadow 0.2s ease, transform 0.2s ease, background-color 0.2s ease;
        }

        .domain-tabs-wrapper.is-sticky {
            position: fixed;
            z-index: 1015;
            background: rgba(247, 249, 255, 0.96);
            box-shadow: 0 18px 36px rgba(15, 43, 92, 0.14);
            backdrop-filter: blur(14px);
            transform: translateY(0);
        }

        .domain-tabs {
            display: flex;
            flex-wrap: nowrap;
            gap: 0.65rem;
            justify-content: flex-start;
            overflow-x: auto;
            scrollbar-width: thin;
        }

        .domain-tabs > * {
            flex: 0 0 auto;
            white-space: nowrap;
        }

        .domain-tab {
            border: none;
            background: transparent;
            color: #0f6ad9;
            padding: 0.22rem 0.85rem;
            border-radius: 0.55rem;
            font-weight: 600;
            letter-spacing: 0.05em;
            text-transform: uppercase;
            transition: all 0.2s ease;
        }

        .domain-tab:hover {
            color: #0c4fb5;
        }

        .domain-tab.active {
            background: #0f73c9;
            color: #fff;
            box-shadow: 0 12px 24px rgba(15, 106, 217, 0.25);
        }

        .objective-filter-wrapper {
            margin-top: 0.5rem;
            padding-top: 0.45rem;
            border-top: 1px solid #dfe4f4;
        }

        .gamo-tracker-header {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 0.5rem;
            margin-bottom: 0.3rem;
        }

        .gamo-tracker-summary {
            font-size: 0.78rem;
            font-weight: 700;
            color: #0f2b5c;
        }

        .gamo-progress-legend {
            display: inline-flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 0.65rem;
            font-size: 0.75rem;
            color: #475569;
            font-weight: 600;
        }

        .gamo-legend-item {
            display: inline-flex;
            align-items: center;
            gap: 0.3rem;
        }

        .objective-filter-tabs {
            display: flex;
            flex-wrap: nowrap;
            align-items: center;
            gap: 0.4rem;
            overflow-x: auto;
            padding: 0.25rem 0.2rem 0.45rem;
            scrollbar-width: thin;
        }

        .objective-filter-tab {
            position: relative;
            flex: 0 0 auto;
        }

        .objective-filter-tab-all {
            border: 1px solid #cbd5e1;
            background: #fff;
            color: #0f2b5c;
            font-weight: 700;
            font-size: 0.76rem;
            padding: 0.24rem 0.65rem;
            border-radius: 999px;
            line-height: 1.25;
            white-space: nowrap;
            cursor: pointer;
            transition: border-color 0.15s ease, background-color 0.15s ease;
        }

        .objective-filter-tab-all:hover {
            border-color: #0f6ad9;
            color: #0c4fb5;
        }

        .objective-filter-tab.active {
            border-color: #0f2b5c;
            outline: 2px solid #0f2b5c;
            outline-offset: 1px;
        }

        .objective-filter-tab.active::after {
            content: "";
            position: absolute;
            left: 0.5rem;
            right: 0.5rem;
            bottom: -5px;
            border-bottom: 3px solid #0f2b5c;
            border-radius: 2px;
        }

        .gamo-progress-pill {
            display: inline-flex;
            align-items: center;
            gap: 0.34rem;
            padding: 0.24rem 0.6rem;
            border-radius: 999px;
            border: 1px solid #cbd5e1;
            background-color: #f1f5f9;
            color: #334155;
            font-size: 0.76rem;
            font-weight: 600;
            line-height: 1.25;
            white-space: nowrap;
            cursor: pointer;
            transition: transform 0.12s ease, border-color 0.15s ease, background-color 0.15s ease;
        }

        span.gamo-progress-pill {
            cursor: default;
        }

        button.gamo-progress-pill:hover {
            transform: translateY(-1px);
            border-color: #0f2b5c;
        }

        .gamo-progress-pill:focus-visible,
        .objective-filter-tab:focus-visible,
        .domain-tab:focus-visible {
            outline: 3px solid #0f6ad9;
            outline-offset: 2px;
        }

        .gamo-progress-dot {
            width: 7px;
            height: 7px;
            border-radius: 50%;
            flex-shrink: 0;
            background-color: #64748b;
        }

        .gamo-progress-code {
            font-weight: 700;
            letter-spacing: 0.02em;
        }

        .gamo-progress-count {
            font-size: 0.72rem;
            font-weight: 600;
            opacity: 0.92;
        }

        .gamo-status-not-started {
            background-color: #f1f5f9;
            border-color: #cbd5e1;
            color: #334155;
        }

        .gamo-status-not-started .gamo-progress-dot,
        .gamo-dot-not-started {
            background-color: #64748b;
        }

        .gamo-status-in-progress {
            background-color: #fff3cd;
            border-color: #eab308;
            color: #664d03;
        }

        .gamo-status-in-progress .gamo-progress-dot,
        .gamo-dot-in-progress {
            background-color: #d97706;
        }

        .gamo-status-complete {
            background-color: #d1f2e2;
            border-color: #4ade80;
            color: #0f5132;
        }

        .gamo-status-complete .gamo-progress-dot,
        .gamo-dot-complete {
            background-color: #15803d;
        }

        .gamo-card-progress-badge,
        .level-progress-chip {
            font-size: 0.75rem;
            padding: 0.28rem 0.68rem;
        }

        .auditee-board {
            border: 1px solid #e2e8f0;
            border-radius: 0.85rem;
            box-shadow: 0 2px 10px rgba(15, 43, 92, 0.04);
            min-width: 0;
            max-width: 100%;
        }

        .auditee-board > .card-body {
            min-width: 0;
        }

        .auditee-board-header {
            padding-bottom: 0.75rem;
            border-bottom: 1px solid #edf2f7;
        }

        .auditee-board-collapse-btn {
            border: 1px solid transparent;
            background: transparent;
            color: #64748b;
            font-weight: 500;
            padding: 0.25rem 0.55rem;
            border-radius: 0.45rem;
        }

        .auditee-board-collapse-btn:hover {
            background: #f1f5f9;
            color: #0f2b5c;
        }

        .auditee-board-hint {
            font-size: 0.78rem;
            color: #64748b;
        }

        .auditee-board-table th,
        .auditee-board-table td {
            padding: 0.55rem 0.75rem;
        }

        .auditee-board-table thead th {
            font-size: 0.74rem;
            font-weight: 700;
            letter-spacing: 0.02em;
            color: #475569;
            background: #f8fafc;
            border-bottom: 1px solid #e2e8f0;
        }

        .auditee-progress-track {
            height: 6px;
            border-radius: 999px;
            background: #e9eef5;
        }

        .tabular-nums {
            font-variant-numeric: tabular-nums;
        }

        .auditee-view-tabs {
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
            padding: 0.2rem;
            border-radius: 0.55rem;
            background: #f1f5f9;
            border: 1px solid #e2e8f0;
        }

        .auditee-view-tab {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            border: 1px solid transparent;
            background: transparent;
            color: #64748b;
            font-size: 0.78rem;
            font-weight: 600;
            padding: 0.32rem 0.75rem;
            border-radius: 0.4rem;
            cursor: pointer;
            transition: background-color 0.15s ease, color 0.15s ease, box-shadow 0.15s ease;
        }

        .auditee-view-tab:hover {
            color: #0f2b5c;
        }

        .auditee-view-tab.active {
            background: #fff;
            color: #0f2b5c;
            border-color: #dbe3ef;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.08);
        }

        .auditee-view-tab:focus-visible {
            outline: 3px solid #0f6ad9;
            outline-offset: 2px;
        }

        .auditee-tab-count {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 1.3rem;
            padding: 0.06rem 0.42rem;
            border-radius: 999px;
            font-size: 0.7rem;
            font-weight: 700;
            background: #e2e8f0;
            color: #334155;
        }

        .auditee-view-tab.active .auditee-tab-count {
            background: #e8f1ff;
            color: #0f6ad9;
        }

        .auditee-summary-chip {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            padding: 0.22rem 0.65rem;
            border-radius: 999px;
            font-size: 0.75rem;
            color: #475569;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            font-variant-numeric: tabular-nums;
        }

        .auditee-summary-chip.is-success {
            background: #f0fdf4;
            border-color: #bbf7d0;
            color: #166534;
        }

        .gamo-matrix-scroll {
            max-block-size: min(460px, 65vh);
            overflow: auto;
            border: 1px solid #e2e8f0;
            border-radius: 0.65rem;
            background: #fff;
        }

        .gamo-matrix-table {
            border-collapse: separate;
            border-spacing: 0;
        }

        .gamo-matrix-table th,
        .gamo-matrix-table td {
            border: 0;
            border-right: 1px solid #edf2f7;
            border-bottom: 1px solid #edf2f7;
            padding: 0.48rem 0.75rem;
        }

        .gamo-matrix-table th:last-child,
        .gamo-matrix-table td:last-child {
            border-right: 0;
        }

        .gamo-matrix-table tfoot th,
        .gamo-matrix-table tfoot td {
            border-top: 2px solid #e2e8f0;
            border-bottom: 0;
            background: #f8fafc;
            padding-block: 0.52rem;
        }

        .gamo-matrix-table thead th {
            position: sticky;
            inset-block-start: 0;
            z-index: 2;
            background: #f8fafc;
            border-bottom: 1px solid #cbd5e1;
            font-size: 0.76rem;
            font-weight: 700;
            color: #0f2b5c;
            white-space: nowrap;
            padding-block: 0.55rem;
        }

        .gamo-matrix-table .gamo-matrix-sticky-col {
            position: sticky;
            inset-inline-start: 0;
            z-index: 1;
            background: #fff;
            min-width: 190px;
            max-width: 245px;
            border-right: 1px solid #e2e8f0;
        }

        .gamo-matrix-gamo-label {
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            text-align: left;
            gap: 0.08rem;
            line-height: 1.25;
        }

        .gamo-matrix-gamo-code {
            display: inline-block;
            font-size: 0.875rem;
            line-height: 1.3;
            text-align: left;
            border: 0;
            max-width: 100%;
        }

        .gamo-matrix-gamo-name {
            max-width: 215px;
            font-size: 0.72rem;
            font-weight: 400;
            color: #64748b;
            text-align: left;
        }

        .gamo-matrix-table thead th.gamo-matrix-sticky-col {
            z-index: 3;
            background: #f8fafc;
        }

        .gamo-matrix-table tfoot th.gamo-matrix-sticky-col {
            background: #f8fafc;
        }

        .gamo-matrix-table tbody tr:hover td,
        .gamo-matrix-table tbody tr:hover th.gamo-matrix-sticky-col {
            background-color: #f8fbff;
        }

        .gamo-matrix-user-col {
            min-width: 130px;
        }

        .gamo-matrix-total-col {
            min-width: 88px;
        }

        .gamo-matrix-cell.is-unassigned {
            background-color: #fcfdff;
        }

        .gamo-matrix-empty-dash {
            color: #cbd5e1;
            font-weight: 500;
            user-select: none;
        }

        .auditee-self-row > td {
            background-color: #f4f8ff;
        }

        .gamo-matrix-table .auditee-self-col {
            background-color: #f4f8ff;
        }

        .gamo-matrix-table thead th.auditee-self-col,
        .gamo-matrix-table tfoot td.auditee-self-col {
            background-color: #eaf2ff;
        }

        .gamo-matrix-pill {
            min-width: 54px;
            justify-content: center;
            padding: 0.2rem 0.55rem;
            font-size: 0.73rem;
            font-variant-numeric: tabular-nums;
        }

        .gamo-matrix-score-sep {
            opacity: 0.65;
            font-weight: 500;
        }

        .gamo-matrix-score {
            font-weight: 700;
            letter-spacing: 0.01em;
        }

        .gamo-matrix-all-col {
            min-width: 118px;
            background: #eef4ff !important;
            color: #0f2b5c;
            border-right: 2px solid #cbd5e1 !important;
        }

        .gamo-matrix-all-cell,
        .gamo-matrix-all-foot {
            background: #f8faff !important;
            border-right: 2px solid #cbd5e1 !important;
        }

        .gamo-all-score-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0.18rem 0.55rem;
            border-radius: 999px;
            font-size: 0.74rem;
            font-weight: 700;
            white-space: nowrap;
        }

        .gamo-all-score-badge.level-score-0 { background: #dc2626; color: #fff; }
        .gamo-all-score-badge.level-score-1 { background: #ea580c; color: #fff; }
        .gamo-all-score-badge.level-score-2 { background: #facc15; color: #1e293b; }
        .gamo-all-score-badge.level-score-3 { background: #6ee7b7; color: #064e3b; }
        .gamo-all-score-badge.level-score-4 { background: #15803d; color: #fff; }
        .gamo-all-score-badge.level-score-5 { background: #1d4ed8; color: #fff; }

        .gamo-all-range-text {
            margin-top: 0.18rem;
            font-size: 0.68rem;
            color: #475569;
            font-weight: 500;
            white-space: nowrap;
        }

        .gamo-all-empty-zero {
            color: #94a3b8;
            font-weight: 600;
            font-size: 0.8rem;
        }

        .recap-highest-btn.active,
        .recap-highest-btn[aria-pressed="true"] {
            background-color: #0f6ad9;
            border-color: #0f6ad9;
            color: #fff;
        }

        .recap-auditee-maturity-cell {
            background-color: #6d28d9 !important;
            color: #fff !important;
        }

        .recap-range-chip {
            display: inline-flex;
            align-items: center;
            padding: 0.08rem 0.42rem;
            border-radius: 999px;
            font-size: 0.68rem;
            font-weight: 600;
            background: #eef2ff;
            color: #4338ca;
            border: 1px solid #c7d2fe;
        }

        @media (max-width: 991.98px) {
            .domain-tabs-wrapper.is-sticky {
                left: 0.75rem !important;
                width: calc(100vw - 1.5rem) !important;
            }
        }

        .domain-overview-wrapper {
            border: 1px solid #e2e8fb;
            border-radius: 0.9rem;
            background: #fdfdff;
            box-shadow: 0 16px 35px rgba(15, 43, 92, 0.06);
            padding: 0;
        }

        .domain-overview-toggle {
            width: 100%;
            border: none;
            background: transparent;
            padding: 0.95rem 1.25rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-weight: 600;
            color: #0f2b5c;
            font-size: 1rem;
            letter-spacing: 0.03em;
        }

        .domain-overview-toggle .toggle-indicator {
            transition: transform 0.25s ease;
        }

        .domain-overview-wrapper.collapsed .toggle-indicator {
            transform: rotate(180deg);
        }

        .domain-level-card {
            background: #fff;
            border: 1px solid #e2e8fb;
            border-radius: 0.85rem;
            padding: 1.5rem;
            box-shadow: 0 18px 40px rgba(15, 43, 92, 0.08);
        }

        .domain-level-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 1rem;
            margin-bottom: 1rem;
        }

        .domain-level-label {
            font-size: 0.78rem;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: #6f7a98;
            margin-bottom: 0.25rem;
        }

        .domain-level-title {
            margin: 0;
            font-weight: 700;
            color: #0f2b5c;
        }

        .domain-level-pill {
            background: #0f2b5c;
            color: #fff;
            border-radius: 999px;
            padding: 0.4rem 1.3rem;
            font-weight: 600;
            letter-spacing: 0.06em;
        }

        .domain-level-table {
            border: 1px solid #e2e8fb;
            border-radius: 0.75rem;
            overflow: hidden;
        }

        .domain-level-table-head,
        .domain-level-row {
            display: grid;
            grid-template-columns: minmax(170px, 1.3fr) minmax(250px, 2fr) 150px;
            gap: 0.85rem;
            padding: 0.9rem 1.2rem;
            align-items: center;
        }

        .domain-level-table {
            max-height: 320px;
            overflow-y: auto;
        }

        .domain-level-table-head {
            background: #f6f8ff;
            font-weight: 600;
            color: #42507a;
            font-size: 0.85rem;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            border-bottom: 1px solid #e2e8fb;
        }

        .recap-table-wrapper {
            border-radius: 0.75rem;
            border: 1px solid #e2e8fb;
        }

        .recap-table {
            margin: 0;
            background: #fff;
            border-collapse: collapse;
        }

        .recap-table th,
        .recap-table td {}

        .recap-table .level-box,
        .recap-table .gap-box {
            width: 100%;
            min-height: 32px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0;
        }

        .recap-table .gap-box {
            background: transparent;
        }

        .recap-table thead th {
            position: sticky;
            top: 0;
            background: #f6f8ff;
            color: #42507a;
            font-weight: 600;
            text-transform: uppercase;
            font-size: 0.78rem;
            letter-spacing: 0.04em;
            border-bottom: 1px solid #e2e8fb;
        }

        .recap-table.has-auditee-recap thead th {
            position: static;
        }

        .recap-table thead th.recap-auditee-head {
            background: #eef3ff;
        }

        .recap-table.has-auditee-recap tbody tr {
            background: #fff;
        }

        .recap-table tbody tr:nth-child(odd) {
            background: #fbfcff;
        }

        .recap-table tbody tr:hover {
            background: #f0f4ff;
        }

        .recap-domain-pill {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0.25rem 0.8rem;
            border-radius: 999px;
            font-weight: 600;
            letter-spacing: 0.04em;
            font-size: 0.85rem;
            border: 1px solid transparent;
        }

        .domain-pill-edm {
            background: rgba(15, 43, 92, 0.12);
            color: #081a3d;
            border-color: rgba(15, 43, 92, 0.3);
        }

        .domain-pill-apo {
            background: rgba(8, 122, 194, 0.12);
            color: #084c8c;
            border-color: rgba(8, 122, 194, 0.3);
        }

        .domain-pill-bai {
            background: rgba(19, 110, 82, 0.12);
            color: #0b5136;
            border-color: rgba(19, 110, 82, 0.3);
        }

        .domain-pill-dss {
            background: rgba(207, 99, 26, 0.12);
            color: #81370a;
            border-color: rgba(207, 99, 26, 0.3);
        }

        .domain-pill-mea {
            background: rgba(103, 35, 156, 0.12);
            color: #4b0f82;
            border-color: rgba(103, 35, 156, 0.3);
        }

        .recap-objective-code {
            font-weight: 600;
            color: #0f2b5c;
            letter-spacing: 0.03em;
        }

        .recap-objective-name {
            font-size: 0.86rem;
            color: #5a6482;
        }

        .domain-level-row:nth-child(odd) {
            background: #fbfcff;
        }

        .domain-level-row:not(:last-child) {
            border-bottom: 1px solid #eef2ff;
        }

        .domain-level-objective {
            display: flex;
            flex-direction: column;
            gap: 0.15rem;
        }

        .domain-level-objective strong {
            color: #0f2b5c;
            font-size: 0.95rem;
        }

        .domain-level-objective span {
            font-size: 0.85rem;
            color: #66718f;
        }

        .domain-level-bar {
            display: flex;
            gap: 0.35rem;
        }

        .level-segment {
            flex: 1;
            border-radius: 0.4rem;
            border: 1px solid #d7ddf1;
            text-align: center;
            font-weight: 600;
            font-size: 0.8rem;
            padding: 0.35rem 0;
            color: #7a85a8;
        }

        .level-segment.active {
            color: #fff;
            border-color: transparent;
            box-shadow: 0 6px 14px rgba(15, 106, 217, 0.18);
        }

        .level-segment.level-tier-1.active {
            background: #f97316;
        }

        .level-segment.level-tier-2.active {
            background: #facc15;
            color: #7a5d07;
            box-shadow: none;
        }

        .level-segment.level-tier-3.active {
            background: #86efac;
            color: #065f46;
            box-shadow: none;
        }

        .level-segment.level-tier-4.active {
            background: #15803d;
        }

        .level-segment.level-tier-5.active {
            background: linear-gradient(120deg, #0f6ad9, #0c4fb5);
        }

        .domain-level-current {
            text-align: right;
        }

        .level-badge {
            display: inline-flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            min-width: 110px;
            gap: 0.1rem;
            padding: 0.4rem 0.85rem;
            border-radius: 1.5rem;
            font-weight: 600;
            border: 1px solid transparent;
            font-size: 0.85rem;
        }

        .level-badge small {
            font-size: 0.7rem;
            text-transform: none;
            letter-spacing: 0.03em;
            opacity: 0.85;
        }

        .level-badge-1 {
            background: rgba(249, 115, 22, 0.15);
            color: #9a3412;
            border-color: rgba(249, 115, 22, 0.4);
        }

        .level-badge-2 {
            background: rgba(250, 204, 21, 0.2);
            color: #7a5d07;
            border-color: rgba(250, 204, 21, 0.6);
        }

        .level-badge-3 {
            background: rgba(134, 239, 172, 0.25);
            color: #065f46;
            border-color: rgba(16, 185, 129, 0.45);
        }

        .level-badge-4 {
            background: rgba(21, 128, 61, 0.2);
            color: #064e3b;
            border-color: rgba(21, 128, 61, 0.5);
        }

        .level-badge-5 {
            background: rgba(15, 74, 129, 0.15);
            color: #0f2b5c;
            border-color: rgba(15, 74, 129, 0.45);
        }

        .card-footer {
            border-top: 1px solid rgba(0, 0, 0, 0.1);
        }

        .bg-light {
            background-color: #f8f9fa !important;
        }

        /* Assessment Interface Styling */
        .capability-level-section {
            border: 1px solid #e2e8fb;
            border-radius: 0.85rem;
            padding: 1rem 1.25rem;
            background-color: #fff;
            box-shadow: 0 10px 25px rgba(15, 43, 92, 0.04);
        }

        .capability-level-section:not(:last-child) {
            margin-bottom: 1rem;
        }

        .level-section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 1rem;
            flex-wrap: wrap;
        }

        .level-section-info {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.85rem;
        }

        .level-pill {
            background-color: #0f2b5c;
            color: #fff;
            border-radius: 999px;
            padding: 0.35rem 1.2rem;
            font-weight: 600;
            box-shadow: inset 0 -2px 0 rgba(0, 0, 0, 0.12);
        }

        .level-section-subtext {
            font-size: 0.9rem;
            color: #5e6681;
            font-weight: 500;
        }

        .level-section-actions {
            display: flex;
            align-items: center;
            gap: 0.9rem;
        }

        .capability-score {
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .level-score-chip {
            border-radius: 999px;
            padding: 0.35rem 1rem;
            letter-spacing: 0.03em;
            text-transform: uppercase;
            border: 1px solid transparent;
        }

        .score-chip-muted {
            background: #eef1f8;
            color: #5b6279;
        }

        .score-chip-danger {
            background: #fee4e2;
            color: #a01d17;
            border-color: #f8b4a9;
        }

        .score-chip-warning {
            background: #fff3cd;
            color: #7a5d07;
            border-color: #ffe69c;
        }

        .score-chip-info {
            background: #e0f2ff;
            color: #0b4c73;
            border-color: #b6e0fe;
        }

        .score-chip-success {
            background: #d1f2e2;
            color: #0f5132;
            border-color: #a5e3c6;
        }

        .sticky-action-group {
            position: fixed;
            right: 25px;
            bottom: 25px;
            display: flex;
            flex-direction: column;
            align-items: flex-end;
            gap: 0.45rem;
            z-index: 1050;
        }

        .sticky-action-btn {
            border-radius: 999px;
            padding: 0;
            font-weight: 600;
            font-size: 0 !important;
            /* Hide text completely in collapsed mode */
            width: 48px;
            height: 48px;
            display: flex;
            align-items: center;
            justify-content: center;
            /* Center the icon perfectly */
            box-shadow: 0 10px 24px rgba(15, 106, 217, 0.18);
            transition: all 0.4s cubic-bezier(0.16, 1, 0.3, 1);
            white-space: nowrap;
            overflow: hidden;
        }

        .sticky-action-btn:hover {
            width: 140px;
            padding: 0 1.25rem;
            justify-content: flex-start;
            font-size: 0.85rem !important;
            /* Restore text size on hover */
        }

        .sticky-action-btn i {
            font-size: 1.2rem !important;
            /* Ensure icon stays visible */
            margin-right: 0 !important;
            transition: margin 0.3s ease;
        }

        .sticky-action-btn:hover i {
            margin-right: 0.5rem !important;
        }

        .sticky-action-btn.btn-light {
            background: #fff;
            color: #0f2b5c;
            border: 1px solid rgba(15, 43, 92, 0.15);
        }

        .sticky-action-btn.btn-primary {
            background: linear-gradient(120deg, #0f6ad9, #0c4fb5);
            border: none;
        }

        .level-toggle-btn {
            border-radius: 999px;
            padding: 0.45rem 1.35rem;
            font-weight: 600;
            background: linear-gradient(120deg, #0f6ad9, #0c4fb5);
            color: #fff;
            border: none;
            box-shadow: 0 6px 15px rgba(15, 106, 217, 0.25);
            display: flex;
            align-items: center;
            gap: 0.35rem;
        }

        .level-toggle-btn:hover {
            color: #fff;
            transform: translateY(-1px);
        }

        .level-toggle-btn:disabled,
        .level-toggle-btn-disabled {
            background: #c6cdde;
            color: #6b738a;
            box-shadow: none;
        }

        .assessment-section {
            margin-top: 1rem;
            padding-top: 1.25rem;
            border-top: 1px solid #e5e8f4;
        }

        .assessment-table th {
            background-color: #eef2ff;
            border-bottom: 2px solid #d5dcf3;
            color: #0f2b5c;
            font-weight: 600;
            text-transform: uppercase;
            font-size: 0.78rem;
            letter-spacing: 0.04em;
        }

        .assessment-table th,
        .assessment-table td {
            padding: 0.65rem;
            border-color: #d9d9d9;
        }

        .assessment-table.reference-hidden .reference-column-cell {
            display: none;
        }

        .assessment-table.reference-hidden .reference-column-header {
            display: none;
        }

        .assessment-table {
            min-width: 1460px;
        }

        .table-responsive {
            overflow-x: auto;
        }

        .assessment-table td {
            vertical-align: top;
        }

        .assessment-table tbody tr:nth-child(even) {
            background-color: #fbfcff;
        }

        .practice-code-cell {
            background-color: #fff;
        }

        .practice-code-text {
            font-size: 0.9rem;
            font-weight: 600;
        }

        .practice-name-cell {
            font-size: 0.9rem;
        }

        .practice-name-cell small {
            font-size: 0.75rem;
        }

        .description-cell p {
            margin-bottom: 0;
        }

        .rating-cell select {
            width: 100%;
            margin-bottom: 0.35rem;
        }

        .reference-toggle-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.45rem;
            padding: 0.45rem 0.95rem;
            border: 1px solid #cbd5e1;
            border-radius: 999px;
            background: #fff;
            color: #64748b;
            transition: color 0.2s ease, border-color 0.2s ease, background-color 0.2s ease;
        }

        .reference-toggle-btn:hover {
            color: #334155;
            border-color: #94a3b8;
            background-color: #f8fafc;
        }

        .reference-cell {
            background-color: #fcfcfd;
            min-width: 220px;
        }

        .reference-list {
            padding-left: 1rem;
            margin: 0;
        }

        .reference-list li {
            margin-bottom: 0.45rem;
        }

        .reference-list li:last-child {
            margin-bottom: 0;
        }

        .reference-description {
            font-size: 0.9rem;
            color: #1f2937;
            line-height: 1.35;
        }

        .reference-target {
            margin-top: 0.15rem;
            font-size: 0.78rem;
            color: #6b7280;
            line-height: 1.3;
        }


        .activity-rating-display {
            display: inline-block;
            padding: 0.35rem 0.65rem;
            border-radius: 0.375rem;
            font-weight: 600;
        }

        .activity-rating-select.rating-full,
        .activity-rating-display.rating-full,
        .auditee-rating-cell.rating-full {
            background-color: #198754;
            border-color: #198754;
            color: #fff;
        }

        .activity-rating-select.rating-high,
        .activity-rating-display.rating-high,
        .auditee-rating-cell.rating-high {
            background-color: #0dcaf0;
            border-color: #0dcaf0;
            color: #042c55;
        }

        .activity-rating-select.rating-medium,
        .activity-rating-display.rating-medium,
        .auditee-rating-cell.rating-medium {
            background-color: #ffe69c;
            border-color: #ffe69c;
            color: #5c4705;
        }

        .activity-rating-select.rating-low,
        .activity-rating-display.rating-low,
        .auditee-rating-cell.rating-low {
            background-color: #f8d7da;
            border-color: #f8d7da;
            color: #842029;
        }

        .evidence-cell .assessment-textarea,
        .notes-cell .assessment-textarea {
            width: 100%;
        }

        .auditor-rating-cell,
        .auditor-note-cell {
            background-color: #f8fafc;
            color: #1e293b;
            font-size: 0.85rem;
            vertical-align: top;
        }

        .auditor-rating-cell {
            vertical-align: middle;
        }

        .auditor-note-text {
            white-space: pre-wrap;
            overflow-wrap: anywhere;
        }

        .confirmation-cell {
            background-color: #fbfdff;
            vertical-align: top;
        }

        /* Self-assessment answers from auditees (Assessor view) and Auditor columns (Auditee view) */
        body.hide-auditee-answers .auditee-answer-column,
        .assessment-table.auditee-hidden .auditee-answer-column,
        .assessment-table.auditor-hidden .auditor-column {
            display: none;
        }

        .assessment-table thead th,
        .auditee-subgrid-head > div {
            position: relative;
        }

        .col-resize-handle {
            position: absolute;
            top: 0;
            right: 0;
            width: 6px;
            height: 100%;
            cursor: col-resize;
            user-select: none;
            touch-action: none;
            z-index: 3;
        }

        .col-resize-handle:hover,
        body.is-col-resizing .col-resize-handle {
            background-color: rgba(15, 43, 92, 0.18);
        }

        body.is-col-resizing {
            cursor: col-resize !important;
            user-select: none !important;
        }

        .assessment-table tbody tr.activity-row {
            height: 1px;
        }

        .auditee-answer-cell {
            background: #fff;
            font-size: 0.8rem;
            height: inherit;
        }

        .auditee-answer-cell-wrap {
            display: flex;
            flex-direction: column;
            height: 100%;
        }

        .auditee-answer-cell-wrap > .auditee-answer:last-child {
            flex: 1 1 auto;
        }

        .auditee-subgrid {
            display: grid;
            grid-template-columns: var(--auditee-cols, 115px 68px minmax(165px, 1fr) minmax(150px, 1fr) 116px);
            align-items: stretch;
        }

        .auditee-subgrid > div {
            padding: 0.4rem 0.5rem;
            min-width: 0;
            overflow-wrap: anywhere;
        }

        .auditee-subgrid > div + div {
            border-left: 1px solid #d9d9d9;
        }


        .auditee-subgrid-head > div {
            font-size: 0.7rem;
            padding: 0.3rem 0.5rem;
        }

        .auditee-subgrid-head > div + div {
            border-left-color: #d5dcf3;
        }

        .auditee-answer-cell .auditee-answer + .auditee-answer {
            border-top: 1px solid #d9d9d9;
        }

        .auditee-subrow-sep {
            border-top: 1px solid #e5e7eb;
        }

        .auditee-apply-btn.is-applied {
            border-color: #dc3545;
            color: #b02a37;
            background-color: #fff;
        }

        .auditee-apply-btn.is-applied:hover {
            background-color: #dc3545;
            border-color: #dc3545;
            color: #fff;
        }

        .auditee-subevidence-list li {
            color: #212529;
            margin-bottom: 0.1rem;
        }

        .auditee-avatar {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 2rem;
            height: 2rem;
            border-radius: 50%;
            color: #fff;
            font-weight: 700;
            font-size: 0.75rem;
            flex-shrink: 0;
        }

        .auditee-avatar.auditee-avatar-xs {
            width: 1.5rem;
            height: 1.5rem;
            font-size: 0.65rem;
        }

        .auditee-color-0 { background: #0f6ad9; }
        .auditee-color-1 { background: #8e44ad; }
        .auditee-color-2 { background: #d35400; }
        .auditee-color-3 { background: #16a085; }
        .auditee-color-4 { background: #c0392b; }
        .auditee-color-5 { background: #2c3e50; }

        .evidence-input-wrapper {
            display: flex;
            flex-direction: column;
            gap: 0.35rem;
        }

        .evidence-display {
            min-height: 38px;
            padding: 0.5rem 0.75rem;
            border: 1px solid #dee2e6;
            border-radius: 0.375rem;
            background-color: #f8f9fa;
            font-size: 0.9rem;
        }

        .evidence-list li {
            margin-bottom: 0.15rem;
            line-height: 1.35;
        }

        .evidence-list li:last-child {
            margin-bottom: 0;
        }

        .evidence-history-select {
            font-size: 0.85rem;
        }

        .assessment-textarea {
            border: 1px solid #dee2e6;
            border-radius: 0.375rem;
            resize: vertical;
            min-height: 60px;
            transition: border-color 0.15s ease-in-out, box-shadow 0.15s ease-in-out;
        }

        .assessment-textarea:focus {
            border-color: #86b7fe;
            box-shadow: 0 0 0 0.25rem rgba(13, 110, 253, 0.25);
        }

        .assessment-textarea::placeholder {
            color: #6c757d;
            font-style: italic;
        }

        /* Smooth animations */
        @keyframes slideDown {
            from {
                opacity: 0;
                max-height: 0;
                transform: translateY(-10px);
            }

            to {
                opacity: 1;
                max-height: 1000px;
                transform: translateY(0);
            }
        }

        .assessment-section {
            overflow: hidden;
            transition: all 0.3s ease;
        }

        /* Loading Overlay Styles */
        .loading-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(15, 43, 92, 0.95);
            display: flex;
            justify-content: center;
            align-items: center;
            z-index: 9999;
            transition: opacity 0.3s ease;
        }

        .loading-content {
            text-align: center;
            color: #fff;
            max-width: 400px;
            padding: 2rem;
        }

        .loading-spinner {
            width: 80px;
            height: 80px;
            margin: 0 auto 1.5rem;
            border: 6px solid rgba(255, 255, 255, 0.2);
            border-top-color: #fff;
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            to {
                transform: rotate(360deg);
            }
        }

        .loading-text {
            font-size: 1.25rem;
            font-weight: 600;
            margin-bottom: 1.5rem;
            letter-spacing: 0.03em;
        }

        .loading-progress-container {
            width: 100%;
            height: 8px;
            background: rgba(255, 255, 255, 0.2);
            border-radius: 999px;
            overflow: hidden;
            margin-bottom: 1rem;
        }

        .loading-progress-bar {
            height: 100%;
            background: linear-gradient(90deg, #0f6ad9, #00d4ff);
            border-radius: 999px;
            transition: width 0.3s ease;
            box-shadow: 0 0 20px rgba(0, 212, 255, 0.5);
        }

        .loading-percentage {
            font-size: 2rem;
            font-weight: 700;
            color: #00d4ff;
            text-shadow: 0 0 20px rgba(0, 212, 255, 0.5);
            letter-spacing: 0.05em;
        }

        /* Corner Loading Indicator (Non-blocking) */
        .corner-loading {
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 1040;
            background: linear-gradient(135deg, #0f2b5c, #1a3d6b);
            border-radius: 12px;
            box-shadow: 0 8px 32px rgba(15, 43, 92, 0.4);
            padding: 16px 20px;
            min-width: 280px;
            opacity: 0;
            transform: translateX(350px);
            transition: all 0.4s cubic-bezier(0.68, -0.55, 0.265, 1.55);
            pointer-events: none;
        }

        .corner-loading.show {
            opacity: 1;
            transform: translateX(0);
        }

        .corner-loading-content {
            display: flex;
            align-items: flex-start;
            gap: 14px;
        }

        .corner-spinner {
            width: 32px;
            height: 32px;
            min-width: 32px;
            border: 3px solid rgba(255, 255, 255, 0.2);
            border-top-color: #00d4ff;
            border-radius: 50%;
            animation: spin 0.8s linear infinite;
        }

        .corner-loading-info {
            flex: 1;
            min-width: 0;
        }

        .corner-loading-text {
            color: #fff;
            font-size: 0.9rem;
            font-weight: 600;
            margin-bottom: 8px;
            line-height: 1.3;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .corner-loading-progress {
            width: 100%;
            height: 4px;
            background: rgba(255, 255, 255, 0.15);
            border-radius: 999px;
            overflow: hidden;
            margin-bottom: 6px;
        }

        .corner-progress-bar {
            height: 100%;
            background: linear-gradient(90deg, #0f6ad9, #00d4ff);
            border-radius: 999px;
            transition: width 0.3s ease;
            box-shadow: 0 0 10px rgba(0, 212, 255, 0.6);
        }

        .corner-loading-percentage {
            color: #00d4ff;
            font-size: 0.85rem;
            font-weight: 700;
            text-align: right;
        }

        @media (max-width: 768px) {
            .corner-loading {
                right: 10px;
                top: 10px;
                min-width: 240px;
            }
        }

        .domain-scope-pill {
            display: inline-block;
            padding: 0.35rem 0.75rem;
            border-radius: 999px;
            background: rgba(15, 106, 217, 0.08);
            color: #0f2b5c;
            font-weight: 600;
            border: 1px solid rgba(15, 106, 217, 0.12);
        }
    </style>
@endsection
