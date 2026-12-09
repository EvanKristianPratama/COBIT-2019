@extends('layouts.app')

@section('content')
    <div class="container mx-auto p-6">
        @include('assessment.master-evidence.partials.reference-panel', $referenceOverview)

        <div class="card shadow-sm mb-4 hero-card" id="company-evidence">
            <div class="card-header hero-header py-4 d-flex flex-wrap justify-content-between align-items-center gap-3" style="background: linear-gradient(135deg, #081a3d, #0f2b5c); color: #fff; border: 0;">
                <div>
                    <div class="hero-title" style="font-size: 1.5rem; font-weight: 700; letter-spacing: 0.04em;">Evidence Company</div>
                </div>
            </div>
            <div class="card-body hero-body">
                <form method="GET" action="{{ route('master-evidence.index') }}#company-evidence" class="row g-3 align-items-end" id="companySelectorForm">
                    @if($selectedReferenceGamo)<input type="hidden" name="reference_gamo" value="{{ $selectedReferenceGamo }}">@endif
                    <div class="col-12 col-lg-8">
                        <label for="organization_id" class="form-label fw-semibold">Pilih company</label>
                        <select class="form-select" id="organization_id" name="organization_id" required>
                            <option value="">Pilih company...</option>
                            @foreach($organizationOptions as $organization)
                                <option value="{{ $organization->organization_id }}" @selected((string) $selectedOrganizationId === (string) $organization->organization_id)>
                                    {{ $organization->organization_name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-12 col-lg-auto">
                        <button class="btn btn-primary px-4" type="submit" @disabled($organizationOptions->isEmpty())>
                            Tampilkan Evidence
                        </button>
                    </div>
                </form>
            </div>
        </div>

        @if($organizationOptions->isEmpty())
            <div class="alert alert-info mb-0">
                Belum ada company yang ditetapkan untuk akun ini.
            </div>
        @elseif(!$selectedOrganization)
            <div class="alert alert-info">
                Pilih company di atas untuk melihat atau menambahkan evidence.
            </div>
        @else
            @if($canCreateCompanyEvidence)
                <div class="collapse {{ $evidences->total() === 0 ? 'show' : '' }} mb-3" id="quickCompanyEvidenceCollapse">
                    <div class="card border-0 shadow-sm" id="quickCompanyEvidenceCard">
                        <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                            <h6 class="mb-0 fw-bold text-primary">Tambah Evidence Company</h6>
                            <button type="button" class="btn-close" data-master-collapse-target="#quickCompanyEvidenceCollapse" aria-label="Tutup form"></button>
                        </div>
                        <form id="inlineCompanyEvidenceForm">
                            <input type="hidden" name="organization_id" value="{{ $selectedOrganizationId }}">
                            <div class="card-body">
                                <div class="row g-3">
                                    <div class="col-12 col-lg-5">
                                        <label for="inline_evidence_judul" class="form-label small fw-semibold mb-1">Judul Dokumen <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control form-control-sm" id="inline_evidence_judul" name="judul_dokumen" maxlength="255" placeholder="Contoh: SOP Penanganan Insiden / Risk Register TI" required>
                                    </div>
                                    <div class="col-12 col-lg-4">
                                        <label for="inline_evidence_link" class="form-label small fw-semibold mb-1">Link Dokumen</label>
                                        <input type="text" class="form-control form-control-sm" id="inline_evidence_link" name="link" placeholder="https://...">
                                    </div>
                                    <div class="col-12 col-lg-3">
                                        <label for="inline_evidence_no" class="form-label small fw-semibold mb-1">No. Dokumen</label>
                                        <input type="text" class="form-control form-control-sm" id="inline_evidence_no" name="no_dokumen" maxlength="100" placeholder="SOP-01">
                                    </div>

                                    <div class="col-12 col-lg-6">
                                        <label for="inline_evidence_summary" class="form-label small fw-semibold mb-1">Deskripsi</label>
                                        <textarea class="form-control form-control-sm" id="inline_evidence_summary" name="summary" rows="2" placeholder="Ringkasan isi dokumen..."></textarea>
                                    </div>
                                    <div class="col-6 col-lg-2">
                                        <label for="inline_evidence_tipe" class="form-label small fw-semibold mb-1">Tipe</label>
                                        <select class="form-select form-select-sm" id="inline_evidence_tipe" name="tipe">
                                            <option value="">Pilih tipe...</option>
                                            <option value="Design">Design</option>
                                            <option value="Implementation">Implementation</option>
                                        </select>
                                    </div>
                                    <div class="col-6 col-lg-2">
                                        <label for="inline_evidence_tahun_terbit" class="form-label small fw-semibold mb-1">Tahun Terbit</label>
                                        <input type="number" class="form-control form-control-sm" id="inline_evidence_tahun_terbit" name="tahun_terbit" min="1900" max="2099">
                                    </div>
                                    <div class="col-12 col-lg-2">
                                        <label for="inline_evidence_klasifikasi" class="form-label small fw-semibold mb-1">Klasifikasi</label>
                                        <select class="form-select form-select-sm" id="inline_evidence_klasifikasi" name="klasifikasi">
                                            <option value="">Pilih...</option>
                                            @foreach(['Public', 'Internal', 'Confidential', 'Restricted'] as $classification)
                                                <option value="{{ $classification }}">{{ $classification }}</option>
                                            @endforeach
                                        </select>
                                    </div>

                                    <div class="col-12">
                                        <a class="small text-decoration-none text-secondary" data-master-collapse-target="#inlineAdvancedMetadata" href="#inlineAdvancedMetadata" role="button" aria-expanded="false" aria-controls="inlineAdvancedMetadata">
                                            Metadata tambahan (Pemilik, Pengesahan, Tahun Kadaluarsa, Ket. Tipe)
                                        </a>
                                        <div class="collapse mt-2" id="inlineAdvancedMetadata">
                                            <div class="row g-2 p-3 rounded bg-light border">
                                                <div class="col-12 col-md-3">
                                                    <label for="inline_evidence_pemilik" class="form-label small mb-1">Pemilik Dokumen</label>
                                                    <input type="text" class="form-control form-control-sm" id="inline_evidence_pemilik" name="pemilik_dokumen" maxlength="255">
                                                </div>
                                                <div class="col-12 col-md-3">
                                                    <label for="inline_evidence_pengesahan" class="form-label small mb-1">Pengesahan</label>
                                                    <input type="text" class="form-control form-control-sm" id="inline_evidence_pengesahan" name="pengesahan" maxlength="255">
                                                </div>
                                                <div class="col-6 col-md-2">
                                                    <label for="inline_evidence_tahun_kadaluarsa" class="form-label small mb-1">Tahun Kadaluarsa</label>
                                                    <input type="number" class="form-control form-control-sm" id="inline_evidence_tahun_kadaluarsa" name="tahun_kadaluarsa" min="1900" max="2099">
                                                </div>
                                                <div class="col-6 col-md-4">
                                                    <label for="inline_evidence_ket_tipe" class="form-label small mb-1">Keterangan Tipe</label>
                                                    <input type="text" class="form-control form-control-sm" id="inline_evidence_ket_tipe" name="ket_tipe" maxlength="255">
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="col-12">
                                        <div class="border rounded p-3 bg-light" id="inlineGamoSuggestPanel">
                                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                                <div>
                                                    <span class="fw-semibold text-dark small">Saran GAMO COBIT 2019</span>
                                                    <span class="text-muted small ms-2" id="inlineSuggestStatusText">Ketik judul atau deskripsi dokumen untuk melihat saran GAMO.</span>
                                                </div>
                                                <button type="button" class="btn btn-sm btn-outline-primary" id="inlineSuggestGamoBtn">
                                                    Cari Saran GAMO
                                                </button>
                                            </div>
                                            <div id="inlineSuggestResults" class="d-flex flex-column gap-2"></div>

                                            <hr class="my-2">
                                            <div class="row g-2 align-items-center">
                                                <div class="col-12 col-lg-7">
                                                    <label class="form-label small fw-semibold mb-1 d-block">Grup</label>
                                                    <div class="d-flex flex-wrap gap-3">
                                                        @foreach(['EDM', 'APO', 'BAI', 'DSS', 'MEA'] as $group)
                                                            <div class="form-check mb-0">
                                                                <input class="form-check-input" type="checkbox" id="inline_grup_{{ strtolower($group) }}" name="inline_grup_options[]" value="{{ $group }}">
                                                                <label class="form-check-label small" for="inline_grup_{{ strtolower($group) }}">{{ $group }}</label>
                                                            </div>
                                                        @endforeach
                                                    </div>
                                                </div>
                                                @if($referenceCatalogReady)
                                                    <div class="col-12 col-lg-5 text-lg-end">
                                                        <span class="small text-muted" id="inlineSelectedRefBadge">0 ref kebutuhan terpilih</span>
                                                    </div>
                                                @endif
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="card-footer bg-white d-flex flex-wrap justify-content-between align-items-center gap-2 py-2">
                                <span class="small text-muted" id="inlineSaveFeedback" role="status" aria-live="polite"></span>
                                <div class="d-flex flex-wrap gap-2">
                                    <button type="button" class="btn btn-sm btn-outline-primary" id="inlineSaveAndContinueBtn">
                                        Simpan &amp; Tambah Lagi
                                    </button>
                                    <button type="submit" class="btn btn-sm btn-primary px-3" id="inlineSaveEvidenceBtn">
                                        Simpan Evidence
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            @endif

            <div class="card border-0 shadow-sm mb-3">
                <div class="card-body py-3">
                    <form method="GET" action="{{ route('master-evidence.index') }}#company-evidence" class="row g-2 align-items-end">
                        <input type="hidden" name="organization_id" value="{{ $selectedOrganizationId }}">
                        <input type="hidden" name="reference_gamo" value="{{ $selectedReferenceGamo }}">
                        <div class="col-12 col-lg-4">
                            <label for="evidence_search" class="form-label small fw-semibold mb-1">Cari evidence</label>
                            <input type="search" class="form-control form-control-sm" id="evidence_search" name="search" value="{{ $searchTerm }}" placeholder="Judul, nomor, deskripsi, assessment...">
                        </div>
                        <div class="col-6 col-lg-2">
                            <label for="evidence_group_filter" class="form-label small fw-semibold mb-1">Grup</label>
                            <select class="form-select form-select-sm" id="evidence_group_filter" name="grup">
                                <option value="">Semua grup</option>
                                @foreach(['EDM', 'APO', 'BAI', 'DSS', 'MEA'] as $group)
                                    <option value="{{ $group }}" @selected($selectedGroup === $group)>{{ $group }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-6 col-lg-2">
                            <label for="evidence_type_filter" class="form-label small fw-semibold mb-1">Tipe</label>
                            <select class="form-select form-select-sm" id="evidence_type_filter" name="tipe">
                                <option value="">Semua tipe</option>
                                <option value="Design" @selected($selectedType === 'Design')>Design</option>
                                <option value="Implementation" @selected($selectedType === 'Implementation')>Implementation</option>
                            </select>
                        </div>
                        <div class="col-6 col-lg-2">
                            <label for="evidence_source_filter" class="form-label small fw-semibold mb-1">Sumber</label>
                            <select class="form-select form-select-sm" id="evidence_source_filter" name="source_scope">
                                <option value="">Semua sumber</option>
                                <option value="company" @selected($selectedSourceScope === 'company')>Master Company</option>
                                <option value="assessment" @selected($selectedSourceScope === 'assessment')>Dari Assessment</option>
                            </select>
                        </div>
                        <div class="col-12 col-lg-auto d-flex flex-wrap align-items-center gap-2">
                            @if($hasCreatedByColumn && $canCreateCompanyEvidence)
                                <div class="form-check form-check-inline mb-0 me-1">
                                    <input class="form-check-input" type="checkbox" id="filter_mine" name="mine" value="1" @checked($onlyMine)>
                                    <label class="form-check-label small" for="filter_mine">Milik saya</label>
                                </div>
                            @endif
                            <button type="submit" class="btn btn-sm btn-primary px-3">Filter</button>
                            <a href="{{ route('master-evidence.index', ['organization_id' => $selectedOrganizationId, 'reference_gamo' => $selectedReferenceGamo]) }}#company-evidence" class="btn btn-sm btn-outline-secondary">Reset</a>
                        </div>
                    </form>
                </div>
            </div>

            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <h5 class="mb-1 fw-bold text-primary">{{ $selectedOrganization->organization_name }}</h5>
                        <span class="text-muted small"><span id="companyEvidenceTotalCount">{{ number_format($evidences->total()) }}</span> evidence ditemukan</span>
                    </div>
                    @if($canCreateCompanyEvidence)
                        <button type="button"
                                class="btn btn-primary rounded-pill px-3 fw-bold"
                                id="addMasterEvidenceButton"
                                data-master-collapse-target="#quickCompanyEvidenceCollapse"
                                aria-expanded="{{ $evidences->total() === 0 ? 'true' : 'false' }}"
                                aria-controls="quickCompanyEvidenceCollapse">
                            Tambah Evidence
                        </button>
                    @endif
                </div>
                <div class="table-responsive">
                    <table class="table table-bordered table-hover table-sm align-middle mb-0" style="font-size: .875rem;">
                        <thead class="table-secondary text-center align-middle">
                            <tr>
                                <th style="width: 45px;">No</th>
                                <th style="min-width: 250px;">Judul &amp; Detail</th>
                                @if($referenceCatalogReady)<th style="min-width: 190px;">Ref Kebutuhan</th>@endif
                                <th style="width: 85px;">Grup</th>
                                <th style="width: 130px;">Tipe</th>
                                <th style="width: 115px;">Digunakan di</th>
                                <th style="width: 65px;">Link</th>
                                @if($canCreateCompanyEvidence)
                                    <th style="width: 195px;">Aksi</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody id="companyEvidenceTableBody">
                            @forelse($evidences as $evidence)
                                @php
                                    $evidenceFormData = $evidence->only([
                                        'id', 'judul_dokumen', 'no_dokumen', 'tahun_terbit', 'tahun_kadaluarsa',
                                        'tipe', 'pengesahan', 'pemilik_dokumen', 'klasifikasi', 'grup', 'link', 'ket_tipe', 'summary',
                                    ]);
                                    $isOwnedByMe = $hasCreatedByColumn && (int) ($evidence->created_by ?? 0) === (int) auth()->id();
                                    $canManageThisRow = ($canManageMasterEvidence && ($evidence->eval_id === null || in_array((int) $evidence->eval_id, $manageableEvaluationIds, true)))
                                        || ($canCreateCompanyEvidence && $evidence->eval_id === null && $isOwnedByMe);
                                    $linkScheme = strtolower((string) parse_url($evidence->link ?? '', PHP_URL_SCHEME));
                                    $referenceIdsForRow = $referenceCatalogReady
                                        ? $evidence->references->pluck('id')->map(fn ($id) => (int) $id)->values()->all()
                                        : [];
                                @endphp
                                <tr data-evidence-row="{{ $evidence->id }}">
                                    <td class="text-center">{{ $evidences->firstItem() + $loop->index }}</td>
                                    <td>
                                        <div class="fw-semibold text-dark">{{ $evidence->judul_dokumen ?: '-' }}</div>
                                        @if($evidence->summary)
                                            <div class="text-muted small">{{ \Illuminate\Support\Str::limit($evidence->summary, 140) }}</div>
                                        @endif
                                        <div class="small text-muted mt-1">
                                            @php
                                                $metaParts = array_filter([
                                                    $evidence->no_dokumen ? 'No: '.$evidence->no_dokumen : null,
                                                    $evidence->tahun_terbit ? 'Tahun: '.$evidence->tahun_terbit.($evidence->tahun_kadaluarsa ? '–'.$evidence->tahun_kadaluarsa : '') : null,
                                                    $evidence->pemilik_dokumen ? 'Pemilik: '.$evidence->pemilik_dokumen : null,
                                                    $evidence->klasifikasi ?: null,
                                                ]);
                                            @endphp
                                            {{ implode(' · ', $metaParts) }}
                                        </div>
                                    </td>
                                    @if($referenceCatalogReady)
                                        <td>
                                            @if($evidence->references->isNotEmpty())
                                                @foreach($evidence->references->take(3) as $ref)
                                                    <div class="small">
                                                        <span class="fw-semibold text-primary">{{ $ref->objective_id }}</span> · {{ $ref->nama_dokumen }}
                                                    </div>
                                                @endforeach
                                                @if($evidence->references->count() > 3)
                                                    <div class="small text-muted">+{{ $evidence->references->count() - 3 }} ref lainnya</div>
                                                @endif
                                            @else
                                                <span class="text-muted">-</span>
                                            @endif
                                        </td>
                                    @endif
                                    <td class="text-center">{{ $evidence->grup ?: '-' }}</td>
                                    <td>
                                        <div>{{ $evidence->ket_tipe ?: $evidence->tipe ?: '-' }}</div>
                                        @if($evidence->tipe && $evidence->ket_tipe)
                                            <div class="small text-muted">{{ $evidence->tipe }}</div>
                                        @endif
                                    </td>
                                    <td class="text-center text-nowrap">
                                        @if($evidence->eval_id && $evidence->evaluation)
                                            <a href="{{ route('assessment.evidence.index', $evidence->eval_id) }}" class="badge bg-light text-primary border text-decoration-none" title="Digunakan di assessment #{{ $evidence->eval_id }}, tahun {{ $evidence->evaluation->tahun ?? '-' }}">
                                                #{{ $evidence->eval_id }} · {{ $evidence->evaluation->tahun ?? '-' }}
                                            </a>
                                        @else
                                            <span class="badge bg-light text-dark border">Master</span>
                                        @endif
                                    </td>
                                    <td class="text-center">
                                        @if(in_array($linkScheme, ['http', 'https'], true))
                                            <a href="{{ $evidence->link }}" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-primary">Buka</a>
                                        @else
                                            -
                                        @endif
                                    </td>
                                    @if($canCreateCompanyEvidence)
                                        <td class="text-center">
                                            @if($canManageThisRow)
                                                <div class="d-flex flex-wrap justify-content-center gap-1">
                                                    <button type="button"
                                                            class="btn btn-sm btn-outline-secondary"
                                                            data-suggest-company-evidence
                                                            data-evidence="{{ json_encode($evidenceFormData) }}"
                                                            data-reference-ids="{{ json_encode($referenceIdsForRow) }}">
                                                        Saran GAMO
                                                    </button>
                                                    <button type="button"
                                                            class="btn btn-sm btn-outline-primary"
                                                            data-edit-master-evidence
                                                            data-evidence="{{ json_encode($evidenceFormData) }}">
                                                        Edit
                                                    </button>
                                                    <button type="button"
                                                            class="btn btn-sm btn-outline-danger"
                                                            data-delete-master-evidence="{{ $evidence->id }}"
                                                            data-assessment-id="{{ $evidence->eval_id }}">
                                                        Hapus
                                                    </button>
                                                </div>
                                            @else
                                                <span class="text-muted small">Read-only</span>
                                            @endif
                                        </td>
                                    @endif
                                </tr>
                            @empty
                                <tr id="companyEvidenceEmptyRow">
                                    <td colspan="{{ 6 + (int) $canCreateCompanyEvidence + (int) $referenceCatalogReady }}" class="text-center py-4 text-muted">
                                        Tidak ada evidence yang sesuai dengan filter.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if($evidences->hasPages())
                    <div class="card-footer bg-white d-flex justify-content-end">
                        {{ $evidences->links('pagination::bootstrap-5') }}
                    </div>
                @endif
            </div>
        @endif
    </div>

    @if($selectedOrganization && $canCreateCompanyEvidence)
        <div class="modal fade" id="addMasterEvidenceModal" tabindex="-1" aria-labelledby="addMasterEvidenceModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-xl modal-dialog-scrollable">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="addMasterEvidenceModalLabel">Edit Evidence</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                    </div>
                    <form id="masterEvidenceForm">
                        <div class="modal-body">
                            <input type="hidden" name="evidence_id" value="">
                            <input type="hidden" name="organization_id" value="{{ $selectedOrganizationId }}">
                            <div class="row g-3">
                                <div class="col-12">
                                    <label for="master_evidence_judul" class="form-label">Judul Dokumen <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" id="master_evidence_judul" name="judul_dokumen" maxlength="255" required>
                                </div>
                                <div class="col-md-6">
                                    <label for="master_evidence_no" class="form-label">No. Dokumen</label>
                                    <input type="text" class="form-control" id="master_evidence_no" name="no_dokumen" maxlength="100">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label d-block">Grup</label>
                                    <div class="d-flex flex-wrap gap-3" role="group" aria-label="Pilih satu atau lebih grup">
                                        @foreach(['EDM', 'APO', 'BAI', 'DSS', 'MEA'] as $group)
                                            <div class="form-check">
                                                <input class="form-check-input" type="checkbox" id="master_evidence_grup_{{ strtolower($group) }}" name="grup_options[]" value="{{ $group }}">
                                                <label class="form-check-label" for="master_evidence_grup_{{ strtolower($group) }}">{{ $group }}</label>
                                            </div>
                                        @endforeach
                                    </div>
                                    <div class="form-text">Pilih satu atau lebih grup.</div>
                                </div>
                                <div class="col-md-6">
                                    <label for="master_evidence_tipe" class="form-label">Tipe Dokumen</label>
                                    <select class="form-select" id="master_evidence_tipe" name="tipe">
                                        <option value="">Pilih tipe...</option>
                                        <option value="Design">Design</option>
                                        <option value="Implementation">Implementation</option>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label for="master_evidence_ket_tipe" class="form-label">Keterangan Tipe</label>
                                    <input type="text" class="form-control" id="master_evidence_ket_tipe" name="ket_tipe" maxlength="255">
                                </div>
                                <div class="col-12">
                                    <label for="master_evidence_summary" class="form-label">Deskripsi</label>
                                    <textarea class="form-control" id="master_evidence_summary" name="summary" rows="3"></textarea>
                                </div>
                                <div class="col-md-6">
                                    <label for="master_evidence_tahun_terbit" class="form-label">Tahun Terbit</label>
                                    <input type="number" class="form-control" id="master_evidence_tahun_terbit" name="tahun_terbit" min="1900" max="2099">
                                </div>
                                <div class="col-md-6">
                                    <label for="master_evidence_tahun_kadaluarsa" class="form-label">Tahun Kadaluarsa</label>
                                    <input type="number" class="form-control" id="master_evidence_tahun_kadaluarsa" name="tahun_kadaluarsa" min="1900" max="2099">
                                </div>
                                <div class="col-md-6">
                                    <label for="master_evidence_pemilik" class="form-label">Pemilik Dokumen</label>
                                    <input type="text" class="form-control" id="master_evidence_pemilik" name="pemilik_dokumen" maxlength="255">
                                </div>
                                <div class="col-md-6">
                                    <label for="master_evidence_pengesahan" class="form-label">Pengesahan</label>
                                    <input type="text" class="form-control" id="master_evidence_pengesahan" name="pengesahan" maxlength="255">
                                </div>
                                <div class="col-md-6">
                                    <label for="master_evidence_klasifikasi" class="form-label">Klasifikasi</label>
                                    <select class="form-select" id="master_evidence_klasifikasi" name="klasifikasi">
                                        <option value="">Pilih klasifikasi...</option>
                                        @foreach(['Public', 'Internal', 'Confidential', 'Restricted'] as $classification)
                                            <option value="{{ $classification }}">{{ $classification }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-12">
                                    <label for="master_evidence_link" class="form-label">Link Dokumen</label>
                                    <input type="text" class="form-control" id="master_evidence_link" name="link" placeholder="https://...">
                                </div>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                            <button type="submit" class="btn btn-primary" id="saveMasterEvidenceButton">Simpan Perubahan</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="modal fade" id="companySuggestModal" tabindex="-1" aria-labelledby="companySuggestModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-scrollable">
                <div class="modal-content">
                    <div class="modal-header">
                        <div>
                            <h5 class="modal-title" id="companySuggestModalLabel">Saran GAMO untuk Dokumen</h5>
                            <div class="small text-muted" id="companySuggestModalDocTitle"></div>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                    </div>
                    <div class="modal-body">
                        <div id="companySuggestModalBody">
                            <div class="text-center py-4 text-muted">Menganalisis dokumen...</div>
                        </div>
                        <hr>
                        <div>
                            <label class="form-label small fw-semibold d-block mb-2">Grup</label>
                            <div class="d-flex flex-wrap gap-3">
                                @foreach(['EDM', 'APO', 'BAI', 'DSS', 'MEA'] as $group)
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" id="modal_suggest_grup_{{ strtolower($group) }}" name="modal_suggest_grup[]" value="{{ $group }}">
                                        <label class="form-check-label" for="modal_suggest_grup_{{ strtolower($group) }}">{{ $group }}</label>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="button" class="btn btn-primary" id="applyCompanySuggestModalBtn">Simpan Saran GAMO &amp; Ref</button>
                    </div>
                </div>
            </div>
        </div>

        <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
        @php($referenceSelectionOptions = $evidenceReferenceOptions->map(fn ($ref) => ['id' => (int) $ref->id, 'label' => $ref->objective_id.' · '.$ref->nama_dokumen])->values())
        <script>
            (() => {
                const csrfToken = @json(csrf_token());
                const organizationId = @json($selectedOrganizationId);
                const referenceCatalogReady = @json($referenceCatalogReady);
                const suggestUrl = @json(route('master-evidence.suggest-gamo'));
                const storeUrl = @json(route('master-evidence.store'));
                const updateUrlTemplate = @json(route('master-evidence.update', '__EVIDENCE_ID__'));
                const deleteUrlTemplate = @json(route('master-evidence.destroy', '__EVIDENCE_ID__'));

                const escapeHtml = (value) => String(value ?? '')
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#39;');

                document.querySelectorAll('[data-master-collapse-target]').forEach((trigger) => {
                    const targetSelector = trigger.dataset.masterCollapseTarget;
                    const target = targetSelector ? document.querySelector(targetSelector) : null;
                    if (!target) return;

                    trigger.addEventListener('click', (event) => {
                        event.preventDefault();
                        const nextExpanded = !target.classList.contains('show');
                        target.classList.toggle('show', nextExpanded);
                        document.querySelectorAll(`[data-master-collapse-target="${targetSelector}"]`).forEach((btn) => {
                            btn.setAttribute('aria-expanded', nextExpanded ? 'true' : 'false');
                        });
                    });
                });

                const orgSelect = document.getElementById('organization_id');
                if (orgSelect) {
                    orgSelect.addEventListener('change', () => {
                        if (orgSelect.value) {
                            document.getElementById('companySelectorForm')?.submit();
                        }
                    });
                }

                const referenceOptions = new Map(@json($referenceSelectionOptions).map((ref) => [String(ref.id), ref.label]));
                const referenceSelectionKey = @json('master-evidence-ref-selection:'.auth()->id().':'.$selectedOrganizationId);
                const selectedEvidenceReferenceIds = new Set();
                const inlineSuggestedRefIds = new Set();

                try {
                    const storedSelection = JSON.parse(sessionStorage.getItem(referenceSelectionKey) || '[]');
                    if (Array.isArray(storedSelection)) storedSelection.forEach((id) => {
                        if (referenceOptions.has(String(id))) selectedEvidenceReferenceIds.add(String(id));
                    });
                } catch (_) {}

                const updateInlineRefBadge = () => {
                    const badge = document.getElementById('inlineSelectedRefBadge');
                    if (!badge) return;
                    const merged = new Set([...selectedEvidenceReferenceIds, ...inlineSuggestedRefIds]);
                    badge.textContent = `${merged.size} ref kebutuhan terpilih`;
                };

                const refreshReferenceSelection = () => {
                    document.querySelectorAll('[data-select-evidence-ref]').forEach((checkbox) => {
                        checkbox.checked = selectedEvidenceReferenceIds.has(checkbox.value);
                    });
                    const count = document.getElementById('selectedEvidenceReferenceCount');
                    const summary = document.getElementById('selectedEvidenceReferenceSummary');
                    if (count) count.textContent = `${selectedEvidenceReferenceIds.size} ref dipilih`;
                    if (summary) {
                        const labels = [...selectedEvidenceReferenceIds].map((id) => referenceOptions.get(id));
                        summary.textContent = labels.join('; ') || 'Pilih ref untuk evidence baru sebelum menekan Tambah Evidence.';
                        summary.title = labels.join('; ');
                    }
                    updateInlineRefBadge();
                    try { sessionStorage.setItem(referenceSelectionKey, JSON.stringify([...selectedEvidenceReferenceIds])); } catch (_) {}
                };

                document.querySelectorAll('[data-select-evidence-ref]').forEach((checkbox) => {
                    checkbox.addEventListener('change', () => {
                        if (checkbox.checked) selectedEvidenceReferenceIds.add(checkbox.value);
                        else selectedEvidenceReferenceIds.delete(checkbox.value);
                        refreshReferenceSelection();
                    });
                });
                document.getElementById('clearEvidenceReferenceSelection')?.addEventListener('click', () => {
                    selectedEvidenceReferenceIds.clear();
                    refreshReferenceSelection();
                });
                refreshReferenceSelection();

                const inlineForm = document.getElementById('inlineCompanyEvidenceForm');
                const inlineSuggestBtn = document.getElementById('inlineSuggestGamoBtn');
                const inlineSuggestResults = document.getElementById('inlineSuggestResults');
                const inlineSuggestStatus = document.getElementById('inlineSuggestStatusText');
                const inlineSaveBtn = document.getElementById('inlineSaveEvidenceBtn');
                const inlineSaveContinueBtn = document.getElementById('inlineSaveAndContinueBtn');
                const inlineFeedback = document.getElementById('inlineSaveFeedback');

                const renderSuggestionCards = (container, data, options = {}) => {
                    const suggestions = Array.isArray(data?.suggestions) ? data.suggestions : [];
                    const selectedRefSet = options.selectedRefSet || new Set();
                    const groupSelector = options.groupSelector || 'input[name="inline_grup_options[]"]';
                    const onRefToggle = options.onRefToggle || (() => {});
                    const autoSelectTop = Boolean(options.autoSelectTop);

                    if (!suggestions.length) {
                        container.innerHTML = '<div class="small text-muted">Belum ada GAMO yang spesifik terdeteksi. Tambahkan kata kunci jenis dokumen atau pilih Grup secara manual.</div>';
                        return;
                    }

                    if (autoSelectTop) {
                        const suggestedGroups = Array.isArray(data?.suggested_groups) ? data.suggested_groups : [];
                        document.querySelectorAll(groupSelector).forEach((cb) => {
                            if (suggestedGroups.includes(cb.value)) cb.checked = true;
                        });
                    }

                    container.innerHTML = suggestions.map((item) => {
                        const refs = Array.isArray(item.matched_references) ? item.matched_references : [];
                        const reasons = Array.isArray(item.reasons) ? item.reasons.join(' · ') : '';

                        if (autoSelectTop && item.score >= 65 && refs.length) {
                            selectedRefSet.add(String(refs[0].id));
                        }

                        const refsHtml = (referenceCatalogReady && refs.length)
                            ? `<div class="mt-2 d-flex flex-wrap gap-2">${refs.map((ref) => {
                                const checked = selectedRefSet.has(String(ref.id)) ? 'checked' : '';
                                return `<label class="form-check form-check-inline bg-light border rounded px-2 py-1 small m-0" style="cursor:pointer;">
                                    <input class="form-check-input me-1" type="checkbox" data-inline-suggested-ref="${ref.id}" data-domain="${escapeHtml(item.domain)}" ${checked}>
                                    <span>${escapeHtml(ref.nama_dokumen)}</span>
                                </label>`;
                            }).join('')}</div>`
                            : '';

                        return `<div class="border rounded bg-white p-2">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                                <div>
                                    <span class="fw-bold text-primary small">${escapeHtml(item.objective_id)}</span>
                                    <span class="fw-semibold small text-dark ms-1">${escapeHtml(item.objective_name)}</span>
                                    <span class="text-muted small ms-2">(${item.score}%)</span>
                                </div>
                                <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2" data-pick-suggested-domain="${escapeHtml(item.domain)}">
                                    Pilih ${escapeHtml(item.domain)}
                                </button>
                            </div>
                            ${reasons ? `<div class="small text-muted mt-1">${escapeHtml(reasons)}</div>` : ''}
                            ${refsHtml}
                        </div>`;
                    }).join('');

                    container.querySelectorAll('[data-inline-suggested-ref]').forEach((cb) => {
                        cb.addEventListener('change', () => {
                            if (cb.checked) {
                                selectedRefSet.add(cb.dataset.inlineSuggestedRef);
                                const domainCb = document.querySelector(`${groupSelector}[value="${cb.dataset.domain}"]`);
                                if (domainCb) domainCb.checked = true;
                            } else {
                                selectedRefSet.delete(cb.dataset.inlineSuggestedRef);
                            }
                            onRefToggle();
                        });
                    });

                    container.querySelectorAll('[data-pick-suggested-domain]').forEach((btn) => {
                        btn.addEventListener('click', () => {
                            const domainCb = document.querySelector(`${groupSelector}[value="${btn.dataset.pickSuggestedDomain}"]`);
                            if (domainCb) {
                                domainCb.checked = true;
                                btn.classList.remove('btn-outline-secondary');
                                btn.classList.add('btn-primary');
                                btn.textContent = `${btn.dataset.pickSuggestedDomain} Dipilih`;
                            }
                        });
                    });

                    onRefToggle();
                };

                let inlineSuggestTimer = null;
                const runInlineSuggest = async () => {
                    if (!inlineForm || !inlineSuggestResults) return;
                    const judul = document.getElementById('inline_evidence_judul')?.value.trim() || '';
                    const noDok = document.getElementById('inline_evidence_no')?.value.trim() || '';
                    const summary = document.getElementById('inline_evidence_summary')?.value.trim() || '';
                    const link = document.getElementById('inline_evidence_link')?.value.trim() || '';

                    if (!judul && !summary && !link) {
                        inlineSuggestResults.innerHTML = '';
                        if (inlineSuggestStatus) inlineSuggestStatus.textContent = 'Ketik judul atau deskripsi dokumen untuk melihat saran GAMO.';
                        return;
                    }

                    if (inlineSuggestStatus) inlineSuggestStatus.textContent = 'Mencari saran GAMO...';
                    if (inlineSuggestBtn) inlineSuggestBtn.disabled = true;

                    try {
                        const response = await fetch(suggestUrl, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': csrfToken
                            },
                            body: JSON.stringify({
                                organization_id: organizationId,
                                judul_dokumen: judul,
                                no_dokumen: noDok,
                                summary,
                                link,
                                tipe: document.getElementById('inline_evidence_tipe')?.value || '',
                                ket_tipe: document.getElementById('inline_evidence_ket_tipe')?.value || ''
                            })
                        });
                        const result = await response.json();
                        if (!response.ok || !result.success) {
                            throw new Error(result.message || 'Gagal mencari saran GAMO.');
                        }
                        if (inlineSuggestStatus) {
                            const count = result.data?.suggestions?.length || 0;
                            inlineSuggestStatus.textContent = count > 0
                                ? `${count} GAMO disarankan.`
                                : 'Tidak ada kecocokan kuat ditemukan.';
                        }
                        renderSuggestionCards(inlineSuggestResults, result.data, {
                            selectedRefSet: inlineSuggestedRefIds,
                            groupSelector: 'input[name="inline_grup_options[]"]',
                            onRefToggle: updateInlineRefBadge,
                            autoSelectTop: true
                        });
                    } catch (err) {
                        if (inlineSuggestStatus) inlineSuggestStatus.textContent = err.message;
                    } finally {
                        if (inlineSuggestBtn) inlineSuggestBtn.disabled = false;
                    }
                };

                ['inline_evidence_judul', 'inline_evidence_summary', 'inline_evidence_link', 'inline_evidence_no'].forEach((id) => {
                    document.getElementById(id)?.addEventListener('input', () => {
                        clearTimeout(inlineSuggestTimer);
                        inlineSuggestTimer = setTimeout(runInlineSuggest, 450);
                    });
                });
                inlineSuggestBtn?.addEventListener('click', runInlineSuggest);

                const submitInlineEvidence = async (keepOpenForNext) => {
                    if (!inlineForm || !inlineForm.reportValidity()) return;

                    const activeBtn = keepOpenForNext ? inlineSaveContinueBtn : inlineSaveBtn;
                    const originalHtml = activeBtn.innerHTML;
                    activeBtn.disabled = true;
                    activeBtn.textContent = 'Menyimpan...';
                    if (inlineFeedback) {
                        inlineFeedback.className = 'small text-muted';
                        inlineFeedback.textContent = 'Menyimpan evidence...';
                    }

                    const formData = new FormData(inlineForm);
                    const payload = Object.fromEntries(formData.entries());
                    delete payload['inline_grup_options[]'];
                    payload.grup = Array.from(inlineForm.querySelectorAll('input[name="inline_grup_options[]"]:checked'))
                        .map((cb) => cb.value)
                        .join(', ');

                    if (referenceCatalogReady) {
                        payload.reference_ids = Array.from(new Set([...selectedEvidenceReferenceIds, ...inlineSuggestedRefIds])).map(Number);
                    }

                    try {
                        const response = await fetch(storeUrl, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': csrfToken
                            },
                            body: JSON.stringify(payload)
                        });
                        const result = await response.json();
                        if (!response.ok || !result.success) {
                            throw new Error(result.message || Object.values(result.errors || {}).flat()[0] || 'Evidence gagal disimpan.');
                        }

                        selectedEvidenceReferenceIds.clear();
                        inlineSuggestedRefIds.clear();
                        refreshReferenceSelection();

                        if (!keepOpenForNext) {
                            window.location.reload();
                            return;
                        }

                        const saved = result.data || {};
                        const tbody = document.getElementById('companyEvidenceTableBody');
                        document.getElementById('companyEvidenceEmptyRow')?.remove();
                        if (tbody) {
                            const countEl = document.getElementById('companyEvidenceTotalCount');
                            if (countEl) {
                                const current = parseInt(countEl.textContent.replace(/[^\d]/g, ''), 10) || 0;
                                countEl.textContent = String(current + 1);
                            }
                            const tr = document.createElement('tr');
                            const refCellHtml = referenceCatalogReady
                                ? `<td>${(saved.reference_names || []).slice(0, 3).map((name, idx) => `<div class="small"><span class="fw-semibold text-primary">${escapeHtml((saved.reference_gamos || [])[idx] || 'REF')}</span> · ${escapeHtml(name)}</div>`).join('') || '-'}</td>`
                                : '';
                            const linkCell = /^https?:\/\//i.test(saved.link || '')
                                ? `<a href="${escapeHtml(saved.link)}" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-primary">Buka</a>`
                                : '-';

                            tr.innerHTML = `
                                <td class="text-center">Baru</td>
                                <td>
                                    <div class="fw-semibold text-dark">${escapeHtml(saved.judul_dokumen || '-')}</div>
                                    ${saved.summary ? `<div class="text-muted small">${escapeHtml(saved.summary)}</div>` : ''}
                                </td>
                                ${refCellHtml}
                                <td class="text-center">${escapeHtml(saved.grup || '-')}</td>
                                <td>${escapeHtml(saved.ket_tipe || saved.tipe || '-')}</td>
                                <td class="text-center"><span class="badge bg-light text-dark border">Master</span></td>
                                <td class="text-center">${linkCell}</td>
                                <td class="text-center"><button type="button" class="btn btn-sm btn-outline-secondary" onclick="window.location.reload()">Muat Ulang</button></td>
                            `;
                            tbody.prepend(tr);
                        }

                        inlineForm.reset();
                        inlineSuggestResults.innerHTML = '';
                        if (inlineSuggestStatus) inlineSuggestStatus.textContent = 'Ketik judul atau deskripsi dokumen untuk melihat saran GAMO.';
                        if (inlineFeedback) {
                            inlineFeedback.className = 'small text-success';
                            inlineFeedback.textContent = `"${saved.judul_dokumen || 'Evidence'}" berhasil disimpan.`;
                        }
                        document.getElementById('inline_evidence_judul')?.focus();
                    } catch (error) {
                        if (inlineFeedback) {
                            inlineFeedback.className = 'small text-danger';
                            inlineFeedback.textContent = error.message;
                        }
                    } finally {
                        activeBtn.disabled = false;
                        activeBtn.innerHTML = originalHtml;
                    }
                };

                inlineForm?.addEventListener('submit', (e) => {
                    e.preventDefault();
                    submitInlineEvidence(false);
                });
                inlineSaveContinueBtn?.addEventListener('click', () => submitInlineEvidence(true));

                const masterEvidenceForm = document.getElementById('masterEvidenceForm');
                const masterEvidenceModalElement = document.getElementById('addMasterEvidenceModal');
                const masterEvidenceModalTitle = document.getElementById('addMasterEvidenceModalLabel');
                const saveMasterEvidenceButton = document.getElementById('saveMasterEvidenceButton');

                document.querySelectorAll('[data-edit-master-evidence]').forEach((button) => {
                    button.addEventListener('click', () => {
                        const evidence = JSON.parse(button.dataset.evidence);

                        masterEvidenceForm.elements.namedItem('evidence_id').value = evidence.id;
                        [
                            'judul_dokumen', 'no_dokumen', 'tipe', 'ket_tipe', 'summary',
                            'tahun_terbit', 'tahun_kadaluarsa', 'pemilik_dokumen',
                            'pengesahan', 'klasifikasi', 'link'
                        ].forEach((field) => {
                            masterEvidenceForm.elements.namedItem(field).value = evidence[field] ?? '';
                        });

                        const selectedGroups = (evidence.grup ?? '')
                            .split(',')
                            .map((group) => group.trim())
                            .filter(Boolean);
                        masterEvidenceForm.querySelectorAll('input[name="grup_options[]"]').forEach((checkbox) => {
                            checkbox.checked = selectedGroups.includes(checkbox.value);
                        });

                        masterEvidenceModalTitle.textContent = 'Edit Evidence';
                        saveMasterEvidenceButton.textContent = 'Simpan Perubahan';
                        bootstrap.Modal.getOrCreateInstance(masterEvidenceModalElement).show(button);
                    });
                });

                masterEvidenceForm?.addEventListener('submit', async (event) => {
                    event.preventDefault();
                    const form = event.currentTarget;
                    if (!form.reportValidity()) return;

                    const submitButton = saveMasterEvidenceButton;
                    const originalButtonHtml = submitButton.innerHTML;
                    const evidenceId = form.elements.namedItem('evidence_id').value;
                    const isEditing = Boolean(evidenceId);
                    const endpoint = isEditing
                        ? updateUrlTemplate.replace('__EVIDENCE_ID__', encodeURIComponent(evidenceId))
                        : storeUrl;
                    const formData = new FormData(form);
                    const evidenceData = Object.fromEntries(formData.entries());
                    delete evidenceData.evidence_id;
                    if (!isEditing && referenceCatalogReady) {
                        evidenceData.reference_ids = [...selectedEvidenceReferenceIds].map(Number);
                    }
                    evidenceData.grup = Array.from(form.querySelectorAll('input[name="grup_options[]"]:checked'))
                        .map((input) => input.value)
                        .join(', ');
                    delete evidenceData['grup_options[]'];

                    submitButton.disabled = true;
                    submitButton.textContent = 'Menyimpan...';

                    try {
                        const response = await fetch(endpoint, {
                            method: isEditing ? 'PUT' : 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': csrfToken
                            },
                            body: JSON.stringify(evidenceData)
                        });

                        const result = await response.json();
                        if (!response.ok || !result.success) {
                            throw new Error(result.message || Object.values(result.errors || {}).flat()[0] || 'Evidence gagal disimpan.');
                        }
                        window.location.reload();
                    } catch (error) {
                        await Swal.fire({
                            icon: 'error',
                            title: 'Gagal menyimpan evidence',
                            text: error.message
                        });
                    } finally {
                        submitButton.disabled = false;
                        submitButton.innerHTML = originalButtonHtml;
                    }
                });

                const companySuggestModalEl = document.getElementById('companySuggestModal');
                const companySuggestModalBody = document.getElementById('companySuggestModalBody');
                const companySuggestModalDocTitle = document.getElementById('companySuggestModalDocTitle');
                const applyCompanySuggestBtn = document.getElementById('applyCompanySuggestModalBtn');
                let activeSuggestEvidence = null;
                const modalSuggestedRefSet = new Set();

                document.querySelectorAll('[data-suggest-company-evidence]').forEach((button) => {
                    button.addEventListener('click', async () => {
                        activeSuggestEvidence = JSON.parse(button.dataset.evidence);
                        const existingRefs = JSON.parse(button.dataset.referenceIds || '[]');
                        modalSuggestedRefSet.clear();
                        existingRefs.forEach((id) => modalSuggestedRefSet.add(String(id)));

                        companySuggestModalDocTitle.textContent = activeSuggestEvidence.judul_dokumen || '';
                        companySuggestModalBody.innerHTML = '<div class="text-center py-4 text-muted">Menganalisis GAMO yang sesuai...</div>';

                        const existingGroups = (activeSuggestEvidence.grup || '').split(',').map((g) => g.trim()).filter(Boolean);
                        document.querySelectorAll('input[name="modal_suggest_grup[]"]').forEach((cb) => {
                            cb.checked = existingGroups.includes(cb.value);
                        });

                        bootstrap.Modal.getOrCreateInstance(companySuggestModalEl).show(button);

                        try {
                            const response = await fetch(suggestUrl, {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'Accept': 'application/json',
                                    'X-CSRF-TOKEN': csrfToken
                                },
                                body: JSON.stringify({
                                    organization_id: organizationId,
                                    evidence_id: activeSuggestEvidence.id
                                })
                            });
                            const result = await response.json();
                            if (!response.ok || !result.success) {
                                throw new Error(result.message || 'Gagal menganalisis dokumen.');
                            }
                            renderSuggestionCards(companySuggestModalBody, result.data, {
                                selectedRefSet: modalSuggestedRefSet,
                                groupSelector: 'input[name="modal_suggest_grup[]"]',
                                autoSelectTop: existingGroups.length === 0 && existingRefs.length === 0
                            });
                        } catch (error) {
                            companySuggestModalBody.innerHTML = `<div class="alert alert-danger mb-0">${escapeHtml(error.message)}</div>`;
                        }
                    });
                });

                applyCompanySuggestBtn?.addEventListener('click', async () => {
                    if (!activeSuggestEvidence) return;
                    const originalHtml = applyCompanySuggestBtn.innerHTML;
                    applyCompanySuggestBtn.disabled = true;
                    applyCompanySuggestBtn.textContent = 'Menyimpan...';

                    const grup = Array.from(document.querySelectorAll('input[name="modal_suggest_grup[]"]:checked'))
                        .map((cb) => cb.value)
                        .join(', ');

                    const payload = {
                        ...activeSuggestEvidence,
                        organization_id: organizationId,
                        grup,
                    };
                    delete payload.id;
                    if (referenceCatalogReady) {
                        payload.reference_ids = [...modalSuggestedRefSet].map(Number);
                    }

                    try {
                        const endpoint = updateUrlTemplate.replace('__EVIDENCE_ID__', encodeURIComponent(activeSuggestEvidence.id));
                        const response = await fetch(endpoint, {
                            method: 'PUT',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': csrfToken
                            },
                            body: JSON.stringify(payload)
                        });
                        const result = await response.json();
                        if (!response.ok || !result.success) {
                            throw new Error(result.message || 'Gagal menyimpan pemetaan GAMO.');
                        }
                        window.location.reload();
                    } catch (error) {
                        await Swal.fire({
                            icon: 'error',
                            title: 'Gagal menyimpan pemetaan',
                            text: error.message
                        });
                    } finally {
                        applyCompanySuggestBtn.disabled = false;
                        applyCompanySuggestBtn.innerHTML = originalHtml;
                    }
                });

                document.querySelectorAll('[data-delete-master-evidence]').forEach((button) => {
                    button.addEventListener('click', async () => {
                        const confirmation = await Swal.fire({
                            icon: 'warning',
                            title: 'Hapus evidence?',
                            text: button.dataset.assessmentId
                                ? `Evidence ini tertaut ke assessment #${button.dataset.assessmentId}. Penghapusan juga akan menghilangkannya dari assessment tersebut.`
                                : 'Evidence master akan dihapus dari library company ini.',
                            input: 'text',
                            inputLabel: 'Ketik "Saya Yakin" untuk melanjutkan',
                            inputPlaceholder: 'Saya Yakin',
                            inputValidator: (value) => value === 'Saya Yakin' ? undefined : 'Ketik persis: Saya Yakin',
                            showCancelButton: true,
                            confirmButtonText: 'Hapus Evidence',
                            cancelButtonText: 'Batal',
                            confirmButtonColor: '#dc3545'
                        });

                        if (!confirmation.isConfirmed) return;

                        try {
                            const deleteUrl = deleteUrlTemplate.replace('__EVIDENCE_ID__', encodeURIComponent(button.dataset.deleteMasterEvidence));
                            const response = await fetch(deleteUrl, {
                                method: 'DELETE',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'Accept': 'application/json',
                                    'X-CSRF-TOKEN': csrfToken
                                },
                                body: JSON.stringify({
                                    organization_id: organizationId,
                                    confirmation: confirmation.value
                                })
                            });
                            const result = await response.json();

                            if (!response.ok || !result.success) {
                                throw new Error(result.message || Object.values(result.errors || {}).flat()[0] || 'Evidence gagal dihapus.');
                            }

                            window.location.reload();
                        } catch (error) {
                            await Swal.fire({
                                icon: 'error',
                                title: 'Gagal menghapus evidence',
                                text: error.message
                            });
                        }
                    });
                });
            })();
        </script>
    @endif
@endsection
