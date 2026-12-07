{{-- Self-assessment assignment: one table row group per GAMO, each GAMO lists its auditees ("pengisi"). --}}
<div class="modal fade" id="assignSelfAssessmentModal" tabindex="-1" aria-labelledby="assignSelfAssessmentTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-bottom">
                <div>
                    <h5 class="modal-title fw-bold mb-1" id="assignSelfAssessmentTitle">Penugasan Self-Assessment Auditee</h5>
                    <p class="text-muted small mb-0">Pilih assessment, lalu tentukan pengisi (Auditee) untuk setiap GAMO. Satu GAMO boleh diisi beberapa user.</p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>

            <div class="modal-body">
                <div id="assignContextAlert" class="alert d-none mb-3" role="status" aria-live="polite"></div>

                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label for="assign_organization_id" class="form-label fw-semibold">Organisasi <span aria-hidden="true" class="text-danger">*</span></label>
                        <select id="assign_organization_id" class="form-select" required>
                            <option value="">Pilih organisasi</option>
                            @foreach($manageableOrganizations ?? [] as $org)
                                <option value="{{ $org->organization_id }}">{{ $org->organization_name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label for="assign_eval_id" class="form-label fw-semibold">Assessment (Eval) <span aria-hidden="true" class="text-danger">*</span></label>
                        <select id="assign_eval_id" class="form-select" required>
                            <option value="">Pilih assessment</option>
                        </select>
                    </div>
                </div>

                <div id="assignGamoBoard" class="table-responsive" tabindex="0" role="region" aria-label="Pengisi per GAMO">
                    <p class="text-muted small mb-0">Pilih organisasi dan assessment untuk melihat daftar GAMO.</p>
                </div>
            </div>

            <div class="modal-footer">
                <span id="assignBoardSummary" class="small text-muted me-auto" aria-live="polite"></span>
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

{{-- User checklist for one GAMO. --}}
<div class="modal fade" id="assignUserPickerModal" tabindex="-1" aria-labelledby="assignUserPickerTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-bottom">
                <div>
                    <h5 class="modal-title fw-bold mb-1" id="assignUserPickerTitle">Pilih Pengisi</h5>
                    <p class="text-muted small mb-0" id="assignUserPickerSubtitle"></p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>

            <div class="modal-body">
                <div id="assignPickerAlert" class="alert alert-danger d-none mb-3" role="alert"></div>

                <div class="row g-2 mb-2">
                    <div class="col-md-7">
                        <label for="assignPickerSearch" class="form-label small fw-semibold mb-1">Cari user</label>
                        <input type="search" id="assignPickerSearch" class="form-control form-control-sm" placeholder="Nama, email, atau role">
                    </div>
                    <div class="col-md-5">
                        <label for="assignPickerOrgFilter" class="form-label small fw-semibold mb-1">Filter organisasi</label>
                        <select id="assignPickerOrgFilter" class="form-select form-select-sm"></select>
                    </div>
                </div>

                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                    <span id="assignPickerCount" class="small fw-semibold text-primary" aria-live="polite">0 user dipilih</span>
                    <div class="btn-group btn-group-sm">
                        <button type="button" class="btn btn-outline-warning d-none" id="assignPickerRaciBtn" title="Centang user yang Role COBIT-nya terkait GAMO ini. Hanya saran.">Centang Saran RACI</button>
                        <button type="button" class="btn btn-outline-secondary" id="assignPickerAllBtn">Pilih Semua yang Tampil</button>
                        <button type="button" class="btn btn-outline-secondary" id="assignPickerNoneBtn">Kosongkan</button>
                    </div>
                </div>

                <div id="assignPickerList" class="list-group mb-3" style="max-height: 360px; overflow-y: auto;" role="group" aria-labelledby="assignUserPickerTitle"></div>

                <label for="assignPickerNote" class="form-label small fw-semibold mb-1">Catatan instruksi untuk pengisi terpilih (opsional)</label>
                <textarea id="assignPickerNote" class="form-control form-control-sm" rows="2" maxlength="2000" placeholder="Contoh: Mohon isi rating N/P/L/F dan lampirkan bukti SOP."></textarea>
                <div class="form-text">Kosongkan jika catatan lama tidak ingin diubah. Badge <strong>Saran RACI</strong> hanya saran dari Role COBIT 2019 user.</div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                <button type="button" class="btn btn-primary" id="assignPickerSaveBtn">
                    <i class="fas fa-save me-1"></i>Simpan Pengisi
                </button>
            </div>
        </div>
    </div>
</div>

<style>
    .assign-gamo-board th {
        white-space: nowrap;
    }

    .assign-gamo-board .assign-gamo-cell {
        min-width: 180px;
        background: #f8fbff;
    }

    .assign-gamo-board .assign-assignee-cell {
        min-width: 360px;
    }

    .assign-picker-item.is-selected {
        background: #eef5ff;
    }
</style>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const modalEl = document.getElementById('assignSelfAssessmentModal');
    const pickerEl = document.getElementById('assignUserPickerModal');
    if (!modalEl || !pickerEl || !window.bootstrap) {
        return;
    }

    const contextUrl = @json(route('assessment.assignments.context'));
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const mainModal = window.bootstrap.Modal.getOrCreateInstance(modalEl);
    const pickerModal = window.bootstrap.Modal.getOrCreateInstance(pickerEl);

    const orgSelect = document.getElementById('assign_organization_id');
    const evalSelect = document.getElementById('assign_eval_id');
    const board = document.getElementById('assignGamoBoard');
    const boardSummary = document.getElementById('assignBoardSummary');
    const contextAlert = document.getElementById('assignContextAlert');

    const pickerSubtitle = document.getElementById('assignUserPickerSubtitle');
    const pickerAlert = document.getElementById('assignPickerAlert');
    const pickerSearch = document.getElementById('assignPickerSearch');
    const pickerOrgFilter = document.getElementById('assignPickerOrgFilter');
    const pickerList = document.getElementById('assignPickerList');
    const pickerCount = document.getElementById('assignPickerCount');
    const pickerRaciBtn = document.getElementById('assignPickerRaciBtn');
    const pickerNote = document.getElementById('assignPickerNote');
    const pickerSaveBtn = document.getElementById('assignPickerSaveBtn');

    let context = null;
    let pickerGamo = null;
    let pickerInitial = new Set();
    let pickerSelected = new Set();
    let returningFromPicker = false;

    const escapeHtml = (value) => {
        const div = document.createElement('div');
        div.textContent = String(value ?? '');
        return div.innerHTML;
    };

    const showStatusAlert = (message, variant = 'danger') => {
        if (!message) {
            contextAlert.className = 'alert d-none mb-3';
            contextAlert.textContent = '';
            return;
        }
        contextAlert.className = `alert alert-${variant} mb-3`;
        contextAlert.textContent = message;
    };

    const firstErrorMessage = (payload, fallback) => {
        const errors = payload && payload.errors ? Object.values(payload.errors).flat() : [];
        return errors[0] || (payload && payload.message) || fallback;
    };

    const assigneesFor = (objectiveId) => (context?.assignments || [])
        .filter((item) => (item.objective_ids || []).includes(objectiveId));

    const userLabel = (item) => `${item.user_name} - ${item.user_email} - ${item.access_profile_label}`;

    const renderEvaluations = () => {
        evalSelect.innerHTML = '<option value="">Pilih assessment</option>';
        (context?.evaluations || []).forEach((ev) => {
            const option = document.createElement('option');
            option.value = ev.eval_id;
            option.textContent = `Eval #${ev.eval_id} · Tahun ${ev.tahun} (${ev.status})`;
            option.selected = Number(context.selected_eval_id) === Number(ev.eval_id);
            evalSelect.appendChild(option);
        });
    };

    const renderBoard = () => {
        const gamos = context?.gamos || [];
        const selectedEval = (context?.evaluations || []).find((ev) => Number(ev.eval_id) === Number(context?.selected_eval_id));

        if (!selectedEval) {
            board.innerHTML = '<p class="text-muted small mb-0">Belum ada assessment yang dapat dikelola pada organisasi ini.</p>';
            boardSummary.textContent = '';
            return;
        }
        if (gamos.length === 0) {
            board.innerHTML = '<p class="text-muted small mb-0">Assessment ini belum memiliki GAMO pada scope.</p>';
            boardSummary.textContent = '';
            return;
        }

        const scopes = context.scopes || [];
        const scopeHtml = scopes.length
            ? `<div class="fw-bold">${scopes.length} scope</div><ul class="small mb-0 ps-3">${scopes
                .map((scope) => `<li>${escapeHtml(scope.name)} <span class="text-muted">(${Number(scope.gamo_count)} GAMO)</span></li>`)
                .join('')}</ul>`
            : '<span class="text-muted small">Tanpa scope (seluruh GAMO)</span>';

        const groups = gamos.map((gamo) => ({ gamo, assignees: assigneesFor(gamo.objective_id) }));
        const totalRows = groups.reduce((sum, group) => sum + group.assignees.length + 1, 0);
        let rowsHtml = '';
        let isFirstRow = true;

        groups.forEach(({ gamo, assignees }) => {
            const gamoRowspan = assignees.length + 1;
            const leadCells = (isGamoFirstRow) => {
                let cells = '';
                if (isFirstRow) {
                    cells += `<td rowspan="${totalRows}" class="fw-bold text-center">${escapeHtml(context.organization_name)}</td>`;
                    cells += `<td rowspan="${totalRows}" class="fw-bold text-center">Eval #${escapeHtml(selectedEval.eval_id)}<div class="small text-muted fw-normal">Tahun ${escapeHtml(selectedEval.tahun)} · ${escapeHtml(selectedEval.status)}</div></td>`;
                    cells += `<td rowspan="${totalRows}">${scopeHtml}</td>`;
                    isFirstRow = false;
                }
                if (isGamoFirstRow) {
                    cells += `<td rowspan="${gamoRowspan}" class="assign-gamo-cell text-center">
                        <div class="fw-bold">${escapeHtml(gamo.objective_id)}</div>
                        <div class="small text-muted">${escapeHtml(gamo.objective_name)}</div>
                        <span class="badge ${assignees.length ? 'bg-primary' : 'bg-light text-muted border'} mt-1">${assignees.length} pengisi</span>
                    </td>`;
                }
                return cells;
            };

            assignees.forEach((item, index) => {
                rowsHtml += `<tr>${leadCells(index === 0)}
                    <td class="assign-assignee-cell">
                        <div class="d-flex align-items-center gap-2 flex-wrap">
                            <span class="fw-semibold">${escapeHtml(userLabel(item))}</span>
                            <span class="badge ${escapeHtml(item.status_badge_class)}">${escapeHtml(item.status_label)}</span>
                            <span class="ms-auto d-flex gap-1">
                                <a href="${escapeHtml(item.review_url)}" class="btn btn-sm btn-outline-success py-0">Review</a>
                                <button type="button" class="btn btn-sm btn-outline-danger py-0 js-remove-assignee"
                                    data-objective-id="${escapeHtml(gamo.objective_id)}" data-user-id="${Number(item.user_id)}"
                                    aria-label="Hapus ${escapeHtml(item.user_name)} dari ${escapeHtml(gamo.objective_id)}">&times;</button>
                            </span>
                        </div>
                    </td>
                </tr>`;
            });

            rowsHtml += `<tr>${leadCells(assignees.length === 0)}
                <td class="assign-assignee-cell">
                    <button type="button" class="btn btn-sm btn-outline-primary js-open-picker" data-objective-id="${escapeHtml(gamo.objective_id)}">
                        <i class="fas fa-user-check me-1"></i>Pilih user
                    </button>
                </td>
            </tr>`;
        });

        board.innerHTML = `
            <table class="table table-bordered table-sm align-middle mb-0 assign-gamo-board">
                <thead class="table-light">
                    <tr>
                        <th scope="col">Organisasi</th>
                        <th scope="col">Assessment</th>
                        <th scope="col">Jumlah &amp; Nama Scope</th>
                        <th scope="col">GAMO Terpilih</th>
                        <th scope="col">Pengisi</th>
                    </tr>
                </thead>
                <tbody>${rowsHtml}</tbody>
            </table>
        `;

        const filledGamos = groups.filter((group) => group.assignees.length > 0).length;
        boardSummary.textContent = `${(context.assignments || []).length} pengisi · ${filledGamos} dari ${gamos.length} GAMO sudah punya pengisi`;
    };

    const loadContext = async ({ evalId = null } = {}) => {
        const organizationId = orgSelect.value;
        context = null;
        if (!organizationId) {
            evalSelect.innerHTML = '<option value="">Pilih assessment</option>';
            board.innerHTML = '<p class="text-muted small mb-0">Pilih organisasi terlebih dahulu.</p>';
            boardSummary.textContent = '';
            return;
        }

        const params = new URLSearchParams({ organization_id: organizationId });
        if (evalId) params.set('eval_id', evalId);
        board.innerHTML = '<p class="text-muted small mb-0">Memuat daftar GAMO...</p>';

        try {
            const response = await fetch(`${contextUrl}?${params.toString()}`, { headers: { 'Accept': 'application/json' } });
            const payload = await response.json();
            if (!response.ok || !payload.success) {
                showStatusAlert(firstErrorMessage(payload, 'Gagal memuat data penugasan.'));
                board.innerHTML = '';
                return;
            }
            context = payload.data;
            renderEvaluations();
            renderBoard();
        } catch (error) {
            showStatusAlert('Terjadi kesalahan jaringan saat memuat konteks penugasan.');
        }
    };

    const saveGamoAssignees = async (objectiveId, userIds, note = '') => {
        const response = await fetch(context.sync_url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            body: JSON.stringify({
                organization_id: Number(context.organization_id),
                eval_id: Number(context.selected_eval_id),
                objective_id: objectiveId,
                user_ids: userIds,
                assessor_note: note || null,
            }),
        });
        const payload = await response.json().catch(() => ({}));
        if (!response.ok || !payload.success) {
            throw new Error(firstErrorMessage(payload, 'Gagal menyimpan pengisi.'));
        }
        context = payload.data;
        renderBoard();
        return payload.message;
    };

    // ---- User picker -------------------------------------------------------
    const pickerUsers = () => context?.users || [];

    const visiblePickerUsers = () => {
        const term = pickerSearch.value.trim().toLowerCase();
        const orgFilter = pickerOrgFilter.value;
        return pickerUsers().filter((user) => {
            if (orgFilter && !(user.organization_ids || []).map(String).includes(orgFilter)) {
                return false;
            }
            return !term || `${user.name} ${user.email} ${user.access_profile_label} ${(user.cobit_roles || []).join(' ')}`.toLowerCase().includes(term);
        });
    };

    const updatePickerCount = () => {
        pickerCount.textContent = `${pickerSelected.size} user dipilih`;
    };

    const renderPickerList = () => {
        const users = visiblePickerUsers();
        if (users.length === 0) {
            pickerList.innerHTML = '<div class="list-group-item text-muted small">Tidak ada user yang cocok. Akun baru ditambahkan ke organisasi oleh Admin.</div>';
            updatePickerCount();
            return;
        }

        pickerList.innerHTML = users.map((user) => {
            const checked = pickerSelected.has(Number(user.id));
            const raci = user.raci && user.raci[pickerGamo.objective_id];
            const badges = [
                raci ? `<span class="badge bg-warning-subtle text-dark border">Saran RACI ${escapeHtml(raci)}</span>` : '',
                user.in_organization ? '' : '<span class="badge bg-secondary-subtle text-dark border">belum di organisasi ini</span>',
                pickerInitial.has(Number(user.id)) ? '<span class="badge bg-success-subtle text-success border">sudah ditugaskan</span>' : '',
            ].join(' ');
            const inputId = `assign_picker_user_${Number(user.id)}`;
            return `
                <label class="list-group-item d-flex gap-2 align-items-start assign-picker-item ${checked ? 'is-selected' : ''}" for="${inputId}">
                    <input class="form-check-input mt-1 assign-picker-checkbox" type="checkbox" id="${inputId}" value="${Number(user.id)}" ${checked ? 'checked' : ''}>
                    <span class="flex-grow-1">
                        <span class="d-block fw-semibold">${escapeHtml(user.name)} - ${escapeHtml(user.email)} - ${escapeHtml(user.access_profile_label)}</span>
                        <span class="d-block small text-muted">${(user.cobit_roles || []).length ? `Role COBIT: ${escapeHtml(user.cobit_roles.join(', '))} · ` : ''}${escapeHtml(user.organization_summary)}</span>
                    </span>
                    <span class="text-end">${badges}</span>
                </label>
            `;
        }).join('');
        updatePickerCount();
    };

    const renderPickerOrgFilter = () => {
        pickerOrgFilter.innerHTML = '';
        const current = String(context.organization_id);
        const add = (value, label) => {
            const option = document.createElement('option');
            option.value = value;
            option.textContent = label;
            pickerOrgFilter.appendChild(option);
        };
        add(current, `${context.organization_name} (organisasi assessment)`);
        add('', 'Semua organisasi');
        Array.from(orgSelect.options)
            .filter((option) => option.value && option.value !== current)
            .forEach((option) => add(option.value, option.textContent.trim()));
        pickerOrgFilter.value = current;
    };

    const openPicker = (objectiveId) => {
        const gamo = (context?.gamos || []).find((item) => item.objective_id === objectiveId);
        if (!gamo) return;

        pickerGamo = gamo;
        pickerInitial = new Set(assigneesFor(objectiveId).map((item) => Number(item.user_id)));
        pickerSelected = new Set(pickerInitial);
        pickerSubtitle.textContent = `${gamo.objective_id} — ${gamo.objective_name} · ${context.organization_name}`;
        pickerAlert.classList.add('d-none');
        pickerSearch.value = '';
        pickerNote.value = '';
        renderPickerOrgFilter();
        pickerRaciBtn.classList.toggle('d-none', !pickerUsers().some((user) => user.raci && user.raci[objectiveId]));
        renderPickerList();

        // Bootstrap shows one modal at a time: swap to the picker, come back when it closes.
        returningFromPicker = true;
        modalEl.addEventListener('hidden.bs.modal', () => pickerModal.show(), { once: true });
        mainModal.hide();
    };

    pickerList.addEventListener('change', (event) => {
        const checkbox = event.target.closest('.assign-picker-checkbox');
        if (!checkbox) return;
        const userId = Number(checkbox.value);
        if (checkbox.checked) {
            pickerSelected.add(userId);
        } else {
            pickerSelected.delete(userId);
        }
        checkbox.closest('.assign-picker-item')?.classList.toggle('is-selected', checkbox.checked);
        updatePickerCount();
    });

    pickerSearch.addEventListener('input', renderPickerList);
    pickerOrgFilter.addEventListener('change', renderPickerList);

    document.getElementById('assignPickerAllBtn').addEventListener('click', () => {
        visiblePickerUsers().forEach((user) => pickerSelected.add(Number(user.id)));
        renderPickerList();
    });

    document.getElementById('assignPickerNoneBtn').addEventListener('click', () => {
        pickerSelected.clear();
        renderPickerList();
    });

    pickerRaciBtn.addEventListener('click', () => {
        pickerUsers()
            .filter((user) => user.raci && user.raci[pickerGamo.objective_id])
            .forEach((user) => pickerSelected.add(Number(user.id)));
        renderPickerList();
    });

    pickerSaveBtn.addEventListener('click', async () => {
        const removedNames = pickerUsers()
            .filter((user) => pickerInitial.has(Number(user.id)) && !pickerSelected.has(Number(user.id)))
            .map((user) => user.name);
        if (removedNames.length && !confirm(`Hapus ${removedNames.join(', ')} dari ${pickerGamo.objective_id}? Isian mereka pada GAMO ini tidak dipakai lagi.`)) {
            return;
        }

        pickerSaveBtn.disabled = true;
        try {
            const message = await saveGamoAssignees(pickerGamo.objective_id, Array.from(pickerSelected), pickerNote.value.trim());
            showStatusAlert(message, 'success');
            pickerModal.hide();
        } catch (error) {
            pickerAlert.textContent = error.message;
            pickerAlert.classList.remove('d-none');
        } finally {
            pickerSaveBtn.disabled = false;
        }
    });

    pickerEl.addEventListener('hidden.bs.modal', () => {
        mainModal.show();
    });

    // ---- Main modal ----------------------------------------------------------
    board.addEventListener('click', async (event) => {
        const pickerBtn = event.target.closest('.js-open-picker');
        if (pickerBtn) {
            openPicker(pickerBtn.dataset.objectiveId);
            return;
        }

        const removeBtn = event.target.closest('.js-remove-assignee');
        if (!removeBtn) return;

        const objectiveId = removeBtn.dataset.objectiveId;
        const userId = Number(removeBtn.dataset.userId);
        const target = assigneesFor(objectiveId).find((item) => Number(item.user_id) === userId);
        if (!confirm(`Hapus ${target?.user_name || 'user'} dari ${objectiveId}? Isian mereka pada GAMO ini tidak dipakai lagi.`)) {
            return;
        }

        removeBtn.disabled = true;
        try {
            const remaining = assigneesFor(objectiveId)
                .map((item) => Number(item.user_id))
                .filter((id) => id !== userId);
            showStatusAlert(await saveGamoAssignees(objectiveId, remaining), 'success');
        } catch (error) {
            showStatusAlert(error.message);
            removeBtn.disabled = false;
        }
    });

    modalEl.addEventListener('show.bs.modal', (event) => {
        if (returningFromPicker) {
            returningFromPicker = false;
            return;
        }

        showStatusAlert('');
        const trigger = event.relatedTarget;
        if (trigger && trigger.dataset.assignMode === 'row') {
            orgSelect.value = trigger.dataset.organizationId || '';
            loadContext({ evalId: trigger.dataset.evalId || null });
        } else if (orgSelect.options.length === 2 && !orgSelect.value) {
            orgSelect.selectedIndex = 1;
            loadContext();
        } else {
            loadContext({ evalId: evalSelect.value || null });
        }
    });

    orgSelect.addEventListener('change', () => {
        showStatusAlert('');
        loadContext();
    });

    evalSelect.addEventListener('change', () => {
        showStatusAlert('');
        loadContext({ evalId: evalSelect.value || null });
    });
});
</script>
