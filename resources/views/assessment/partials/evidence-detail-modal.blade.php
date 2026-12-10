<style>
    button.evidence-detail-trigger:not(.btn) {
        background: transparent;
        border: 0;
        padding: 0;
        margin: 0;
        font: inherit;
        color: #0f2b5c;
        text-align: left;
        text-decoration: underline;
        text-decoration-color: rgba(15, 43, 92, 0.35);
        text-underline-offset: 2px;
        cursor: pointer;
        overflow-wrap: anywhere;
    }

    button.evidence-detail-trigger:not(.btn):hover {
        color: #0d6efd;
        text-decoration-color: currentColor;
    }

    .evidence-detail-meta-label {
        font-size: 0.72rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.03em;
        color: #64748b;
        margin-bottom: 0.15rem;
    }

    .evidence-detail-meta-value {
        font-size: 0.875rem;
        color: #1e293b;
        overflow-wrap: anywhere;
    }
</style>

<div class="modal fade" id="evidenceDetailPreviewModal" tabindex="-1" aria-labelledby="evidenceDetailModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-light border-bottom">
                <div>
                    <h5 class="modal-title fw-bold text-dark mb-0" id="evidenceDetailModalTitle">Detail Evidence</h5>
                    <div class="small text-muted" id="evidenceDetailSourceText">-</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-secondary small d-none mb-3" id="evidenceDetailMissingNotice" role="status">
                    Dokumen ini tercatat sebagai teks pada isian assessment dan belum memiliki entri metadata di Master Evidence.
                </div>

                <div class="row g-3 mb-2" id="evidenceDetailMetaGrid">
                    <div class="col-md-8">
                        <div class="evidence-detail-meta-label">Judul Dokumen</div>
                        <div class="evidence-detail-meta-value fw-semibold" id="evidenceDetailTitleVal">-</div>
                    </div>
                    <div class="col-md-4">
                        <div class="evidence-detail-meta-label">No. Dokumen</div>
                        <div class="evidence-detail-meta-value" id="evidenceDetailNoVal">-</div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="evidence-detail-meta-label">Grup</div>
                        <div class="evidence-detail-meta-value" id="evidenceDetailGrupVal">-</div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="evidence-detail-meta-label">Tipe</div>
                        <div class="evidence-detail-meta-value" id="evidenceDetailTipeVal">-</div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="evidence-detail-meta-label">Tahun Terbit / Kadaluarsa</div>
                        <div class="evidence-detail-meta-value" id="evidenceDetailYearVal">-</div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="evidence-detail-meta-label">Klasifikasi</div>
                        <div class="evidence-detail-meta-value" id="evidenceDetailKlasifikasiVal">-</div>
                    </div>
                    <div class="col-md-4">
                        <div class="evidence-detail-meta-label">Pemilik Dokumen</div>
                        <div class="evidence-detail-meta-value" id="evidenceDetailOwnerVal">-</div>
                    </div>
                    <div class="col-md-4">
                        <div class="evidence-detail-meta-label">Pengesahan</div>
                        <div class="evidence-detail-meta-value" id="evidenceDetailApprovalVal">-</div>
                    </div>
                    <div class="col-md-4">
                        <div class="evidence-detail-meta-label">Referensi Terkait</div>
                        <div class="evidence-detail-meta-value" id="evidenceDetailRefsVal">-</div>
                    </div>
                    <div class="col-12">
                        <div class="evidence-detail-meta-label">Ringkasan / Deskripsi</div>
                        <div class="evidence-detail-meta-value" id="evidenceDetailSummaryVal" style="white-space: pre-wrap;">-</div>
                    </div>
                    <div class="col-12">
                        <div class="evidence-detail-meta-label">Link Dokumen</div>
                        <div class="evidence-detail-meta-value" id="evidenceDetailLinkVal">-</div>
                    </div>
                </div>

                <div class="mt-3 pt-3 border-top d-none" id="evidenceDetailPreviewSection">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                        <div>
                            <span class="fw-semibold text-dark small">Preview Dokumen</span>
                            <span class="small text-muted ms-2">Jika pratinjau terblokir oleh penyedia eksternal, klik Buka di Tab Baru.</span>
                        </div>
                        <a href="#" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-primary" id="evidenceDetailOpenTabBtn">
                            Buka di Tab Baru
                        </a>
                    </div>
                    <iframe id="evidenceDetailPreviewFrame" class="w-100 border rounded" style="height: 460px; background: #f8f9fa;"
                        title="Preview Dokumen Evidence" loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe>
                </div>
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-outline-secondary btn-sm px-3" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<script>
    (() => {
        if (!Array.isArray(window.SERVER_EVIDENCES)) {
            window.SERVER_EVIDENCES = @json($modalEvidences ?? []);
        }

        if (window.EvidenceDetailModal) {
            return;
        }

        const normalizeKey = (value) => (value ?? '')
            .toString()
            .replace(/^[\s\-–—•*]+/, '')
            .replace(/\s+/g, ' ')
            .trim()
            .toLowerCase();

        const safeHttpUrl = (rawUrl) => {
            const trimmed = (rawUrl ?? '').toString().trim();
            if (!trimmed || /[\x00-\x1F\x7F]/.test(trimmed)) {
                return '';
            }
            try {
                const parsed = new URL(trimmed);
                return parsed.protocol === 'http:' || parsed.protocol === 'https:' ? trimmed : '';
            } catch (error) {
                return '';
            }
        };

        const toPreviewUrl = (safeUrl) => {
            if (!safeUrl) {
                return '';
            }
            try {
                const parsed = new URL(safeUrl);
                if (parsed.hostname === 'drive.google.com') {
                    const fileMatch = parsed.pathname.match(/\/file\/d\/([^/]+)/);
                    if (fileMatch) {
                        return `https://drive.google.com/file/d/${fileMatch[1]}/preview`;
                    }
                    const idParam = parsed.searchParams.get('id');
                    if (idParam) {
                        return `https://drive.google.com/file/d/${encodeURIComponent(idParam)}/preview`;
                    }
                }
                if (parsed.hostname === 'docs.google.com') {
                    const docMatch = parsed.pathname.match(/^\/(document|spreadsheets|presentation)\/d\/([^/]+)/);
                    if (docMatch) {
                        return `https://docs.google.com/${docMatch[1]}/d/${docMatch[2]}/preview`;
                    }
                }
            } catch (error) {
                return safeUrl;
            }
            return safeUrl;
        };

        const findEvidenceByTitle = (rawTitle) => {
            const targetKey = normalizeKey(rawTitle);
            if (!targetKey) {
                return null;
            }
            const items = Array.isArray(window.SERVER_EVIDENCES) ? window.SERVER_EVIDENCES : [];
            for (const item of items) {
                const itemKey = normalizeKey(item?.judul_dokumen);
                if (!itemKey) {
                    continue;
                }
                if (itemKey === targetKey) {
                    return item;
                }
                const year = (item?.tahun_terbit ?? '').toString().trim();
                if (year && `${itemKey}/${year.toLowerCase()}` === targetKey) {
                    return item;
                }
            }
            return null;
        };

        const setText = (id, value, fallback = '-') => {
            const el = document.getElementById(id);
            if (!el) {
                return;
            }
            const text = (value ?? '').toString().trim();
            el.textContent = text !== '' ? text : fallback;
        };

        const clearPreviewFrame = () => {
            const frame = document.getElementById('evidenceDetailPreviewFrame');
            if (frame) {
                frame.src = 'about:blank';
            }
        };

        const api = {
            openByTitle(rawTitle) {
                const title = (rawTitle ?? '').toString().trim();
                const modalEl = document.getElementById('evidenceDetailPreviewModal');
                if (!modalEl || !title) {
                    return;
                }

                const record = findEvidenceByTitle(title);
                const missingNotice = document.getElementById('evidenceDetailMissingNotice');
                missingNotice?.classList.toggle('d-none', Boolean(record));

                const sourceLabel = !record
                    ? 'Teks isian assessment (belum terdaftar di Master Evidence)'
                    : (record.source_scope === 'company' ? 'Evidence Company' : 'Evidence Assessment');
                setText('evidenceDetailModalTitle', record?.judul_dokumen || title, 'Detail Evidence');
                setText('evidenceDetailSourceText', sourceLabel, '-');
                setText('evidenceDetailTitleVal', record?.judul_dokumen || title);
                setText('evidenceDetailNoVal', record?.no_dokumen);
                setText('evidenceDetailGrupVal', record?.grup);

                const tipeParts = [record?.tipe, record?.ket_tipe].map((v) => (v ?? '').toString().trim()).filter(Boolean);
                setText('evidenceDetailTipeVal', tipeParts.join(' — '));

                const yearTerbit = (record?.tahun_terbit ?? '').toString().trim();
                const yearExp = (record?.tahun_kadaluarsa ?? '').toString().trim();
                const yearText = yearTerbit || yearExp ? `${yearTerbit || '-'} / ${yearExp || '-'}` : '-';
                setText('evidenceDetailYearVal', yearText);

                setText('evidenceDetailKlasifikasiVal', record?.klasifikasi);
                setText('evidenceDetailOwnerVal', record?.pemilik_dokumen);
                setText('evidenceDetailApprovalVal', record?.pengesahan);

                const refs = Array.isArray(record?.reference_names) ? record.reference_names.filter(Boolean) : [];
                setText('evidenceDetailRefsVal', refs.join(', '));
                setText('evidenceDetailSummaryVal', record?.summary);

                const safeUrl = safeHttpUrl(record?.link);
                const linkContainer = document.getElementById('evidenceDetailLinkVal');
                if (linkContainer) {
                    linkContainer.innerHTML = '';
                    if (safeUrl) {
                        const anchor = document.createElement('a');
                        anchor.href = safeUrl;
                        anchor.target = '_blank';
                        anchor.rel = 'noopener noreferrer';
                        anchor.textContent = safeUrl;
                        linkContainer.appendChild(anchor);
                    } else {
                        linkContainer.textContent = '-';
                    }
                }

                const previewSection = document.getElementById('evidenceDetailPreviewSection');
                const openTabBtn = document.getElementById('evidenceDetailOpenTabBtn');
                const frame = document.getElementById('evidenceDetailPreviewFrame');
                if (safeUrl && previewSection && openTabBtn && frame) {
                    openTabBtn.href = safeUrl;
                    frame.src = toPreviewUrl(safeUrl);
                    previewSection.classList.remove('d-none');
                } else {
                    previewSection?.classList.add('d-none');
                    clearPreviewFrame();
                }

                if (window.bootstrap?.Modal) {
                    window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
                }
            },
            init() {
                document.addEventListener('click', (event) => {
                    const trigger = event.target.closest?.('.evidence-detail-trigger');
                    if (!trigger) {
                        return;
                    }
                    event.preventDefault();
                    this.openByTitle(trigger.dataset.evidenceTitle || trigger.textContent || '');
                });
                document.getElementById('evidenceDetailPreviewModal')?.addEventListener('hidden.bs.modal', clearPreviewFrame);
            },
        };

        window.EvidenceDetailModal = api;
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', () => api.init());
        } else {
            api.init();
        }
    })();
</script>
