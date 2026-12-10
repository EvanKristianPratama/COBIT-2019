@php
    $scopeRows = $evaluation->scope_summaries ?? collect();
    if ($scopeRows->isEmpty()) {
        $scopeRows = collect([[
            'id' => null,
            'number' => null,
            'name' => null,
            'gamo_count' => 0,
            'maturity_score' => null,
            'avg_target_capability' => 0,
        ]]);
    }

    $rowspan = $scopeRows->count();
    $statusLabel = ($evaluation->status ?? '') === 'finished' ? 'Finish' : 'Draft';
    $statusBadge = ($evaluation->status ?? '') === 'finished' ? 'bg-success' : 'bg-secondary';
    $confirmationStatus = (string) ($evaluation->confirmation_status ?? \App\Models\MstEval::CONFIRMATION_NONE);
    $isConfirmationOpen = method_exists($evaluation, 'isConfirmationOpen') && $evaluation->isConfirmationOpen();
    $isFinalConfirmed = method_exists($evaluation, 'isFinalConfirmed') && $evaluation->isFinalConfirmed();
    $organizationName = $evaluation->organization?->organization_name ?? $evaluation->user?->organisasi ?? '-';

    // Auditee self-assessment lives on the same row: the assigned assessment is the one they fill in.
    $selfAssignment = $evaluation->self_assignment ?? null;
    $canManageEvaluation = (bool) ($evaluation->can_manage ?? false);
    $selfAssessmentUrl = $selfAssignment ? route('assessment.self-assessment.show', $evaluation->encrypted_id) : null;
    $confirmationUrl = $selfAssignment ? route('assessment.confirmation.show', $evaluation->encrypted_id) : null;
    $selfFinished = ($evaluation->status ?? '') === 'finished';
    $selfTotal = (int) ($selfAssignment?->total_activities_count ?? 0);
    $selfFilled = (int) ($selfAssignment?->filled_activities_count ?? 0);
    $selfPercent = $selfTotal > 0 ? (int) round(min(100, ($selfFilled / $selfTotal) * 100)) : 0;
    $confirmRated = (int) ($selfAssignment?->confirmation_rated_count ?? 0);
    $confirmConfirmed = (int) ($selfAssignment?->confirmation_confirmed_count ?? 0);
    $confirmObjected = (int) ($selfAssignment?->confirmation_objected_count ?? 0);
    $useSelfAssessmentLink = $selfAssignment && ! $canManageEvaluation;
    $preferredAuditeeUrl = ($isConfirmationOpen && $confirmationUrl) ? $confirmationUrl : $selfAssessmentUrl;
@endphp

@foreach($scopeRows as $scopeIndex => $scope)
    @php
        $scopeScore = $scope['maturity_score'];
        $scoreColorClass = 'text-muted';
        if ($scopeScore !== null) {
            $scoreColorClass = 'text-danger';
            if ($scopeScore >= 4) {
                $scoreColorClass = 'text-primary';
            } elseif ($scopeScore >= 3) {
                $scoreColorClass = 'text-success';
            } elseif ($scopeScore >= 2) {
                $scoreColorClass = 'text-warning';
            }
        }
        $detailUrl = $scope['id']
            ? route('assessment.show', ['evalId' => $evaluation->encrypted_id, 'scope_id' => $scope['id']])
            : route('assessment.show', $evaluation->encrypted_id);
        $scopeLinkUrl = $useSelfAssessmentLink ? $preferredAuditeeUrl : $detailUrl;
    @endphp

    <tr>
        @if($scopeIndex === 0)
            <td data-column="id" class="text-center fw-bold align-middle" rowspan="{{ $rowspan }}">{{ $evaluation->eval_id }}</td>
            <td data-column="organization" class="text-center align-middle" rowspan="{{ $rowspan }}">{{ $organizationName }}</td>
            <td data-column="year" class="text-center align-middle" rowspan="{{ $rowspan }}">{{ $evaluation->tahun ?? date('Y', strtotime($evaluation->created_at)) }}</td>
        @endif

        <td data-column="scope" class="align-middle">
            @if($scope['id'])
                @if($useSelfAssessmentLink || auth()->user()?->can('assessments.view'))
                    <a href="{{ $scopeLinkUrl }}" class="text-decoration-none text-dark">
                        <span class="badge bg-white text-primary border">Scope {{ $scope['number'] }}</span>
                        @if(filled($scope['name']) && strtolower($scope['name']) !== 'default')
                            <span class="small d-block mt-1">{{ $scope['name'] }}</span>
                        @endif
                    </a>
                @else
                    <span class="badge bg-white text-primary border">Scope {{ $scope['number'] }}</span>
                    @if(filled($scope['name']) && strtolower($scope['name']) !== 'default')
                        <span class="small d-block mt-1">{{ $scope['name'] }}</span>
                    @endif
                @endif
            @else
                <span class="small text-muted">Belum ada scope</span>
            @endif
        </td>
        <td data-column="gamo" class="text-center align-middle">
            {{ $scope['gamo_count'] }}
        </td>

        @if($scopeIndex === 0)
            <td data-column="status" class="text-center align-middle" rowspan="{{ $rowspan }}">
                @if($isFinalConfirmed)
                    <span class="badge bg-success rounded-pill">Final - Confirmed</span>
                @else
                    <span class="badge {{ $statusBadge }} rounded-pill">{{ $statusLabel }}</span>
                    @if($confirmationStatus === \App\Models\MstEval::CONFIRMATION_NEEDS_REVISION)
                        <div class="mt-1"><span class="badge bg-danger rounded-pill">Ada Keberatan</span></div>
                    @elseif($confirmationStatus === \App\Models\MstEval::CONFIRMATION_AWAITING)
                        <div class="mt-1"><span class="badge bg-info text-dark rounded-pill">Menunggu Konfirmasi</span></div>
                    @endif
                @endif
            </td>
        @endif

        <td data-column="maturity" class="text-center fw-bold fs-5 align-middle {{ $scoreColorClass }}">
            {{ $scopeScore === null ? '-' : number_format((float) $scopeScore, 2) }}
        </td>
        <td data-column="target_capability" class="text-center fw-bold align-middle">{{ number_format((float) $scope['avg_target_capability'], 2) }}</td>

        @if($scopeIndex === 0)
            <td data-column="target_maturity" class="text-center fw-bold text-info align-middle" rowspan="{{ $rowspan }}">
                {{ $evaluation->target_maturity !== null ? number_format((float) $evaluation->target_maturity, 2) : '-' }}
            </td>
            <td data-column="updated" class="small text-muted align-middle" rowspan="{{ $rowspan }}">
                {{ \Carbon\Carbon::parse($evaluation->last_saved_at)->diffForHumans() }}
            </td>
        @endif

        <td class="text-center align-middle">
            @if($scopeIndex === 0 && $selfAssignment)
                {{-- Auditee task card: status, assigned GAMO, progress, and the entry button stay together. --}}
                <div class="self-task">
                    <div class="self-task__head">
                        <span class="self-task__label"><i class="fas fa-user-edit me-1"></i>Tugas Anda</span>
                        <span class="badge {{ $selfFinished ? 'bg-success' : $selfAssignment->statusBadgeClass() }}">
                            {{ $selfFinished ? 'Finish' : $selfAssignment->statusLabel() }}
                        </span>
                    </div>
                    <div class="self-task__gamos">
                        @forelse($selfAssignment->assigned_objective_ids ?? [] as $objectiveId)
                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle">{{ $objectiveId }}</span>
                        @empty
                            <span class="small text-muted">Belum ada GAMO</span>
                        @endforelse
                    </div>
                    <div class="self-task__progress" title="{{ $selfFilled }} dari {{ $selfTotal }} activity terisi">
                        <div class="self-task__progress-text">
                            <span>Progres</span>
                            <span>{{ $selfFilled }}/{{ $selfTotal }} activity</span>
                        </div>
                        <div class="progress" role="progressbar" aria-valuenow="{{ $selfPercent }}" aria-valuemin="0" aria-valuemax="100">
                            <div class="progress-bar {{ $selfPercent >= 100 ? 'bg-success' : '' }}" style="width: {{ $selfPercent }}%"></div>
                        </div>
                    </div>
                    @if(filled($selfAssignment->assessor_note))
                        <div class="self-task__note" title="{{ $selfAssignment->assessor_note }}">
                            <i class="fas fa-comment-dots me-1"></i>{{ \Illuminate\Support\Str::limit($selfAssignment->assessor_note, 60) }}
                        </div>
                    @endif
                    <a href="{{ $selfAssessmentUrl }}" class="btn btn-sm w-100 {{ $selfFinished ? 'btn-outline-primary' : 'btn-primary' }}" title="Isi rating N/P/L/F dan evidence untuk GAMO yang ditugaskan">
                        <i class="fas {{ $selfFinished ? 'fa-eye' : 'fa-pen' }} me-1"></i> {{ $selfFinished ? 'Lihat Jawaban' : 'Isi Self Assessment' }}
                    </a>
                    @if($isConfirmationOpen && $confirmationUrl)
                        <div class="small text-muted mt-2 mb-1">
                            Konfirmasi: <strong>{{ $confirmConfirmed }}/{{ $confirmRated }}</strong>
                            @if($confirmObjected > 0)
                                · <span class="text-danger fw-semibold">{{ $confirmObjected }} keberatan</span>
                            @endif
                        </div>
                        <a href="{{ $confirmationUrl }}" class="btn btn-sm w-100 {{ $isFinalConfirmed ? 'btn-outline-success' : 'btn-success' }}" title="Lihat hasil Assessor dan konfirmasi nilai">
                            <i class="fas fa-handshake me-1"></i> {{ $isFinalConfirmed ? 'Lihat Konfirmasi (Final)' : 'Konfirmasi Penilaian' }}
                        </a>
                    @endif
                </div>
            @endif
            <div class="assessment-row-actions">
                @if(! $useSelfAssessmentLink)
                    @can('assessments.view')
                        <a href="{{ $detailUrl }}" class="btn btn-sm btn-outline-primary" title="Buka scope">
                            <i class="fas fa-eye me-1"></i> Detail
                        </a>
                    @endcan
                @endif
                <a href="{{ route('assessment.result', $evaluation->encrypted_id) }}" class="btn btn-sm btn-outline-success" title="Spiderweb & nilai GAMO">
                    <i class="fas fa-spider me-1"></i> Hasil
                </a>
                @can('assessments.view')
                    <a href="{{ route('assessment.report', $evaluation->encrypted_id) }}" class="btn btn-sm btn-outline-secondary" title="Report assessment">
                        <i class="fas fa-file-alt me-1"></i> Report
                    </a>
                @endcan
                @if($scopeIndex === 0)
                    @if($evaluation->can_manage ?? false)
                        <button type="button" class="btn btn-sm btn-outline-primary duplicate-assessment"
                                data-bs-toggle="modal" data-bs-target="#duplicateAssessmentModal"
                                data-action-url="{{ route('assessment.duplicate', $evaluation->encrypted_id) }}"
                                data-assessment-id="{{ $evaluation->eval_id }}"
                                data-year="{{ $evaluation->tahun }}">
                            <i class="fas fa-copy me-1"></i> Duplikasi
                        </button>
                    @endif
                    @if(($evaluation->status ?? '') !== 'finished' && ($evaluation->can_manage ?? false))
                        <form action="{{ route('assessment.delete', $evaluation->encrypted_id) }}" method="POST" class="d-inline delete-form" data-id="{{ $evaluation->encrypted_id }}">
                            @csrf
                            @method('DELETE')
                            <button type="button" class="btn btn-sm btn-outline-danger delete-btn" title="Hapus assessment">
                                <i class="fas fa-trash me-1"></i> Hapus
                            </button>
                        </form>
                    @endif
                @endif
            </div>
        </td>
    </tr>
@endforeach
