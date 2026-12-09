<?php

namespace App\Services\Assessment\Evidence;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Local, deterministic COBIT 2019 GAMO suggestion engine for company and assessment evidence.
 *
 * Combines direct GAMO/practice code detection, bilingual Indonesian-English COBIT domain
 * keywords, curated reference requirements (mst_evidence_ref), COBIT 2019 objective/practice/
 * output texts, and anonymized historical activity mapping patterns.
 */
class EvidenceGamoSuggestionService
{
    private const STOP_WORDS = [
        'dan', 'atau', 'yang', 'untuk', 'pada', 'dari', 'ke', 'di', 'dengan', 'dalam', 'oleh',
        'tentang', 'atas', 'sebagai', 'terkait', 'serta', 'agar', 'bagi', 'ini', 'itu', 'tidak',
        'the', 'and', 'or', 'for', 'of', 'to', 'in', 'with', 'on', 'by', 'from', 'as', 'is', 'are',
        'dokumen', 'document', 'laporan', 'report', 'daftar', 'list', 'prosedur', 'procedure',
        'kebijakan', 'policy', 'pedoman', 'guideline', 'panduan', 'manual', 'sop', 'peraturan',
        'rencana', 'plan', 'hasil', 'result', 'catatan', 'record', 'catatan', 'berita', 'acara',
        'formulir', 'form', 'data', 'sistem', 'system', 'aplikasi', 'application', 'layanan',
        'service', 'pengelolaan', 'management', 'managed', 'proses', 'process', 'kegiatan',
        'activity', 'evaluasi', 'evaluation', 'monitoring', 'pemantauan', 'penilaian', 'assessment',
        'ti', 'it', 'itma', 'perusahaan', 'company', 'organisasi', 'enterprise', 'unit', 'divisi',
        'tahun', 'year', 'bulan', 'bulan', 'final', 'draft', 'revisi', 'update', 'baru', 'new',
        'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'png', 'jpg', 'jpeg', 'csv',
        'http', 'https', 'www', 'com', 'id', 'co', 'aspx', 'sharepoint', 'drive', 'google',
        'onedrive', 'docs', 'folders', 'file', 'view', 'edit', 'usp', 'sharing', 'personal',
    ];

    /**
     * Bilingual Indonesian + English keywords/phrases mapped to COBIT 2019 objectives.
     *
     * @var array<string, list<string>>
     */
    private const GAMO_LEXICON = [
        'EDM01' => [
            'tata kelola', 'governance framework', 'komite pengarah', 'steering committee', 'dewan pengarah',
            'arahan strategis', 'raci', 'matriks raci', 'perdir tata kelola', 'piagam tata kelola',
            'charter tata kelola', 'prinsip tata kelola', 'it governance', 'keputusan tata kelola',
            'notulen komite', 'rapat pengarah', 'maturity level',
        ],
        'EDM02' => [
            'realisasi manfaat', 'benefits delivery', 'benefit realization', 'nilai investasi', 'value delivery',
            'kajian manfaat', 'evaluasi manfaat', 'roi ti', 'cost benefit', 'business case', 'manfaat investasi',
        ],
        'EDM03' => [
            'batas risiko', 'risk appetite', 'risk tolerance', 'selera risiko', 'toleransi risiko',
            'profil risiko', 'risk profile', 'pengarahan risiko', 'risk optimization', 'erm',
            'manajemen risiko terpadu', 'enterprise risk management',
        ],
        'EDM04' => [
            'optimasi sumber daya', 'resource optimization', 'alokasi sumber daya', 'kebutuhan sumber daya',
            'kecukupan sumber daya', 'kapabilitas sumber daya', 'workload analysis', 'beban kerja',
        ],
        'EDM05' => [
            'pemangku kepentingan', 'stakeholder engagement', 'stakeholder reporting', 'komunikasi tata kelola',
            'umpan balik stakeholder', 'pelaporan eksternal', 'annual report', 'laporan tahunan',
        ],
        'APO01' => [
            'kerangka pengelolaan', 'management framework', 'struktur organisasi', 'uraian jabatan',
            'job description', 'job profile', 'tupoksi', 'bagan organisasi', 'ortala',
            'peran dan tanggung jawab', 'inventaris kebijakan', 'daftar kebijakan', 'tabel komunikasi',
            'klasifikasi informasi', 'kepemilikan data', 'peraturan direksi', 'sk direksi',
        ],
        'APO02' => [
            'rencana strategis', 'rsti', 'it strategic plan', 'itsp', 'peta jalan', 'roadmap ti',
            'strategi ti', 'arah pengembangan', 'kesenjangan ti', 'gap analysis', 'master plan ti',
            'digital transformation', 'blue print ti', 'blueprint ti',
        ],
        'APO03' => [
            'arsitektur enterprise', 'enterprise architecture', 'arsitektur ti', 'standar arsitektur',
            'transisi arsitektur', 'togaf', 'architecture blueprint', 'peta integrasi', 'lanskap aplikasi',
            'katalog aplikasi', 'data architecture', 'application architecture', 'technology architecture',
        ],
        'APO04' => [
            'inovasi', 'innovation', 'proof of concept', 'poc', 'uji coba teknologi', 'teknologi baru',
            'emerging technology', 'riset teknologi', 'usulan inovasi', 'ide inovasi', 'ai adoption',
        ],
        'APO05' => [
            'portofolio', 'portfolio', 'investasi ti', 'program investasi', 'prioritas investasi',
            'evaluasi portofolio', 'rkap ti', 'proyek strategis', 'seleksi investasi',
        ],
        'APO06' => [
            'anggaran ti', 'budget', 'biaya ti', 'realisasi anggaran', 'rka', 'capex', 'opex',
            'akuntansi layanan', 'pembebanan biaya', 'chargeback', 'cost allocation', 'rab ti',
            'penyerapan anggaran', 'keuangan ti',
        ],
        'APO07' => [
            'sdm ti', 'sumber daya manusia', 'human resources', 'kompetensi personel', 'matriks kompetensi',
            'pelatihan ti', 'training ti', 'sertifikasi ti', 'kebutuhan sdm', 'rekrutmen ti',
            'kinerja pegawai', 'kpi sdm', 'penilaian kinerja karyawan', 'talent', 'knowledge transfer',
        ],
        'APO08' => [
            'hubungan bisnis', 'business relationship', 'kebutuhan unit bisnis', 'koordinasi bisnis',
            'kepuasan pengguna', 'survei kepuasan', 'customer satisfaction', 'business partner',
            'brm', 'forum bisnis ti',
        ],
        'APO09' => [
            'sla', 'service level agreement', 'tingkat layanan', 'katalog layanan', 'service catalog',
            'ola', 'operational level agreement', 'perjanjian layanan', 'pencapaian sla', 'jam layanan',
        ],
        'APO10' => [
            'vendor', 'penyedia layanan', 'pihak ketiga', 'third party', 'supplier', 'kontrak ti',
            'pengadaan ti', 'evaluasi vendor', 'kinerja vendor', 'penilaian vendor', 'mou', 'pks',
            'perjanjian kerjasama', 'spk', 'outsourcing',
        ],
        'APO11' => [
            'mutu ti', 'quality management', 'iso 9001', 'penjaminan mutu', 'qa', 'quality assurance',
            'pemeriksaan mutu', 'ketidaksesuaian', 'ncr', 'corrective action', 'perbaikan mutu',
            'peningkatan berkelanjutan', 'continual improvement',
        ],
        'APO12' => [
            'risiko ti', 'risk register', 'daftar risiko', 'rcsa', 'penilaian risiko', 'risk assessment',
            'penanganan risiko', 'mitigasi risiko', 'treatment plan', 'pemantauan risiko', 'kri',
            'key risk indicator', 'register risiko', 'analisis risiko',
        ],
        'APO13' => [
            'keamanan informasi', 'information security', 'smki', 'isms', 'iso 27001', 'ciso',
            'kebijakan keamanan', 'risiko keamanan informasi', 'penerapan pengamanan', 'perlindungan data pribadi',
            'uu pdp', 'pdp', 'klasifikasi kerahasiaan', 'security governance', 'security policy',
        ],
        'APO14' => [
            'tata kelola data', 'data governance', 'kualitas data', 'data quality', 'kamus data',
            'data dictionary', 'metadata', 'data lineage', 'data stewardship', 'pemilik data',
            'data sharing', 'pengendalian data', 'master data',
        ],
        'BAI01' => [
            'pengelolaan program', 'managed programs', 'program charter', 'pengesahan program',
            'rencana program', 'laporan program', 'manfaat program', 'steering program',
        ],
        'BAI02' => [
            'kebutuhan bisnis', 'requirements definition', 'brd', 'fsd', 'srs', 'user requirement',
            'traceability matrix', 'matriks penelusuran', 'persetujuan kebutuhan', 'feasibility study',
            'analisis kebutuhan', 'permintaan aplikasi baru', 'use case',
        ],
        'BAI03' => [
            'rancangan solusi', 'solution design', 'sdcl', 'sdlc', 'arsitektur aplikasi', 'desain sistem',
            'sit', 'system integration testing', 'pengujian solusi', 'code review', 'dokumentasi teknis',
            'technical specification', 'development', 'build', 'pengembangan aplikasi',
        ],
        'BAI04' => [
            'kapasitas', 'capacity', 'ketersediaan', 'availability', 'cpu', 'memory', 'ram', 'storage',
            'disk', 'bandwidth', 'utilization', 'utilisasi', 'uptime', 'downtime', 'performance server',
            'capacity planning', 'perencanaan kapasitas', 'dashboard monitoring',
        ],
        'BAI05' => [
            'perubahan organisasi', 'organizational change', 'change management organisasi', 'adopsi pengguna',
            'sosialisasi sistem', 'pelatihan pengguna', 'kesiapan perubahan', 'readiness assessment',
            'komunikasi perubahan',
        ],
        'BAI06' => [
            'perubahan ti', 'change request', 'rfc', 'cab', 'change advisory board', 'persetujuan perubahan',
            'emergency change', 'perubahan darurat', 'daftar perubahan', 'evaluasi perubahan',
            'deployment approval', 'release approval',
        ],
        'BAI07' => [
            'uat', 'user acceptance test', 'uji penerimaan', 'serah terima', 'bast', 'go live', 'golive',
            'migrasi data', 'cutover', 'rollback', 'implementasi layanan', 'transisi operasional',
            'berita acara serah terima', 'deployment',
        ],
        'BAI08' => [
            'pengetahuan ti', 'knowledge management', 'knowledge base', 'wiki', 'faq', 'panduan pengguna',
            'user guide', 'artikel panduan', 'lesson learned', 'sharing knowledge', 'dokumentasi pengetahuan',
        ],
        'BAI09' => [
            'aset ti', 'it asset', 'inventaris aset', 'asset register', 'daftar aset', 'siklus hidup aset',
            'lisensi software', 'license', 'penghapusan aset', 'asset disposal', 'stock opname aset',
            'pemeriksaan aset',
        ],
        'BAI10' => [
            'konfigurasi', 'cmdb', 'configuration item', 'ci', 'baseline konfigurasi', 'verifikasi konfigurasi',
            'topologi jaringan', 'network diagram', 'standar konfigurasi', 'hardening config',
        ],
        'BAI11' => [
            'proyek ti', 'project management', 'pmo', 'project charter', 'rencana proyek', 'wbs',
            'timeline proyek', 'kemajuan proyek', 'progress proyek', 'penutupan proyek', 'project closure',
            'milestone proyek',
        ],
        'DSS01' => [
            'operasional ti', 'it operations', 'sop operasional', 'jadwal pekerjaan', 'job schedule',
            'backup harian', 'batch job', 'shift operator', 'log operasional', 'checklist harian',
            'monitoring infrastruktur', 'data center', 'dc', 'server room', 'pemeliharaan rutin',
        ],
        'DSS02' => [
            'insiden', 'incident', 'permintaan layanan', 'service request', 'tiket', 'ticketing',
            'helpdesk', 'service desk', 'itsm', 'mttr', 'eskalasi insiden', 'penyelesaian insiden',
            'laporan insiden', 'klasifikasi insiden',
        ],
        'DSS03' => [
            'permasalahan ti', 'problem management', 'daftar masalah', 'known error', 'kedb',
            'akar penyebab', 'root cause analysis', 'rca', 'workaround', 'solusi sementara',
            'penyelesaian permanen', 'insiden berulang',
        ],
        'DSS04' => [
            'keberlangsungan', 'continuity', 'bcp', 'bcm', 'drp', 'disaster recovery', 'bia',
            'business impact analysis', 'rto', 'rpo', 'drc', 'disaster recovery center', 'simulasi drp',
            'uji pemulihan', 'rencana pemulihan', 'pemulihan bencana', 'backup recovery test',
        ],
        'DSS05' => [
            'keamanan operasional', 'security services', 'antivirus', 'edr', 'firewall', 'ids', 'ips',
            'siem', 'soc', 'iam', 'hak akses', 'user access review', 'uar', 'privileged access', 'pam',
            'mfa', 'enkripsi', 'encryption', 'kerentanan', 'vulnerability', 'va', 'pentest',
            'penetration test', 'patch management', 'tanggap insiden siber', 'csirt', 'patching',
        ],
        'DSS06' => [
            'kontrol proses bisnis', 'business process control', 'otorisasi transaksi', 'segregation of duties',
            'sod', 'rekonsiliasi data', 'validasi input', 'audit trail transaksi', 'kontrol aplikasi',
            'pengendalian proses bisnis', 'exception report',
        ],
        'MEA01' => [
            'pemantauan kinerja', 'performance monitoring', 'kpi ti', 'balanced scorecard', 'dashboard kinerja',
            'laporan kinerja ti', 'conformance', 'tinjauan manajemen', 'management review', 'evaluasi kinerja',
        ],
        'MEA02' => [
            'pengendalian internal', 'internal control', 'audit internal', 'hasil audit', 'temuan audit',
            'tindak lanjut audit', 'spi', 'self assessment kontrol', 'csa', 'pengujian kontrol',
            'efektivitas kontrol',
        ],
        'MEA03' => [
            'kepatuhan', 'compliance', 'regulasi', 'peraturan perundang', 'uu ite', 'permen bumn',
            'pojk', 'bi', 'bssn', 'perpres', 'kewajiban hukum', 'daftar regulasi', 'compliance register',
            'kepatuhan eksternal', 'gdpr',
        ],
        'MEA04' => [
            'assurance', 'audit eksternal', 'audit kap', 'iso audit', 'surveillance audit', 'sertifikasi iso',
            'penjaminan independen', 'rencana audit', 'piagam audit', 'audit charter', 'laporan auditor',
        ],
    ];

    /**
     * Indonesian -> English term bridge used when matching evidence against English COBIT activities.
     *
     * @var array<string, list<string>>
     */
    private const ID_TO_EN_ACTIVITY_BRIDGE = [
        'insiden' => ['incident', 'incidents'],
        'siber' => ['cyber', 'security', 'malicious'],
        'tiket' => ['ticket', 'service', 'request', 'log'],
        'permintaan' => ['request', 'requests'],
        'risiko' => ['risk', 'risks'],
        'mitigasi' => ['mitigate', 'response', 'treatment'],
        'keamanan' => ['security', 'protection'],
        'rahasia' => ['confidentiality', 'classification'],
        'klasifikasi' => ['classify', 'classification'],
        'anggaran' => ['budget', 'budgets', 'cost', 'costs'],
        'biaya' => ['cost', 'costs', 'accounting'],
        'kapasitas' => ['capacity'],
        'ketersediaan' => ['availability'],
        'pemulihan' => ['recovery', 'restore', 'continuity'],
        'keberlangsungan' => ['continuity', 'resilience'],
        'simulasi' => ['exercise', 'exercising', 'test', 'testing'],
        'uji' => ['test', 'testing', 'acceptance'],
        'perubahan' => ['change', 'changes'],
        'aset' => ['asset', 'assets'],
        'lisensi' => ['license', 'licenses'],
        'konfigurasi' => ['configuration', 'baseline'],
        'proyek' => ['project', 'projects'],
        'program' => ['program', 'programs'],
        'penyedia' => ['supplier', 'suppliers', 'vendor'],
        'vendor' => ['supplier', 'suppliers', 'vendor', 'contract'],
        'kontrak' => ['contract', 'contracts', 'agreement'],
        'tingkat' => ['level', 'sla'],
        'katalog' => ['catalog', 'catalogue'],
        'perjanjian' => ['agreement', 'agreements', 'sla'],
        'komite' => ['committee', 'board', 'steering'],
        'pengarah' => ['steering', 'direct', 'leadership'],
        'notulen' => ['minutes', 'meeting', 'decisions'],
        'raci' => ['responsibility', 'responsibilities', 'accountable', 'authority', 'roles'],
        'jabatan' => ['roles', 'responsibilities', 'job', 'structure'],
        'kompetensi' => ['competency', 'competencies', 'skills'],
        'pelatihan' => ['training', 'education'],
        'sdm' => ['human', 'personnel', 'staff', 'skills'],
        'arsitektur' => ['architecture'],
        'strategis' => ['strategy', 'strategic'],
        'roadmap' => ['roadmap', 'transition'],
        'kualitas' => ['quality'],
        'mutu' => ['quality'],
        'audit' => ['audit', 'assurance', 'independent', 'control'],
        'kepatuhan' => ['compliance', 'conformance', 'regulatory'],
        'regulasi' => ['regulatory', 'regulations', 'legal', 'external'],
        'hukum' => ['legal', 'regulatory'],
        'masalah' => ['problem', 'problems', 'root'],
        'akar' => ['root', 'cause'],
        'serah' => ['transition', 'handover', 'acceptance'],
        'terima' => ['acceptance', 'handover'],
        'pengetahuan' => ['knowledge'],
        'operasional' => ['operational', 'operations'],
        'jadwal' => ['schedule', 'scheduling'],
        'kinerja' => ['performance', 'metrics', 'kpi'],
        'manfaat' => ['benefit', 'benefits', 'value'],
        'investasi' => ['investment', 'portfolio'],
        'portofolio' => ['portfolio'],
        'inovasi' => ['innovation', 'emerging'],
        'hubungan' => ['relationship', 'stakeholder'],
        'pemangku' => ['stakeholder', 'stakeholders'],
        'kepentingan' => ['stakeholder', 'stakeholders'],
        'komunikasi' => ['communication', 'communications', 'reporting'],
    ];

    /**
     * Suggest COBIT 2019 GAMOs (and optionally references & activities) for a given evidence input.
     *
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function suggest(array $input, array $options = []): array
    {
        $focusAreaId = max(1, (int) ($options['focus_area_id'] ?? 1));
        $allowedObjectiveIds = isset($options['allowed_objective_ids']) && is_array($options['allowed_objective_ids'])
            ? array_values(array_unique(array_map(fn ($id): string => strtoupper(trim((string) $id)), $options['allowed_objective_ids'])))
            : null;
        $scopeObjectiveIds = isset($options['scope_objective_ids']) && is_array($options['scope_objective_ids'])
            ? array_values(array_unique(array_map(fn ($id): string => strtoupper(trim((string) $id)), $options['scope_objective_ids'])))
            : ($allowedObjectiveIds ?? []);
        $includeActivities = (bool) ($options['include_activities'] ?? false);
        $limit = max(1, min(20, (int) ($options['limit'] ?? 8)));
        $existingEvidenceTitle = trim((string) ($options['existing_evidence_title'] ?? ''));

        $rawTextParts = $this->extractSearchableParts($input);
        $combinedText = trim(implode(' ', array_filter($rawTextParts)));

        if ($combinedText === '') {
            return [
                'query_tokens' => [],
                'suggested_groups' => [],
                'suggestions' => [],
                'out_of_scope_hints' => [],
            ];
        }

        $normalizedText = $this->normalizeText($combinedText);
        $queryTokens = $this->tokenize($combinedText);

        $objectives = $this->loadObjectives($focusAreaId);
        if ($objectives->isEmpty()) {
            return [
                'query_tokens' => $queryTokens,
                'suggested_groups' => [],
                'suggestions' => [],
                'out_of_scope_hints' => [],
            ];
        }

        $referencesByObjective = $this->loadReferencesByObjective($focusAreaId);
        $masterKeywordsByObjective = $this->loadObjectiveKeywords($focusAreaId);
        $historicalObjectiveBoosts = $this->loadHistoricalObjectiveBoosts($queryTokens);
        $directCodes = $this->extractDirectCodes($combinedText);

        $selectedGroupsInput = collect(explode(',', (string) ($input['grup'] ?? '')))
            ->map(fn (string $group): string => strtoupper(trim($group)))
            ->filter()
            ->all();

        $scoredAll = [];

        foreach ($objectives as $objective) {
            $objectiveId = strtoupper(trim((string) $objective->objective_id));
            $domain = $this->extractDomain($objectiveId);

            $rawScore = 0.0;
            $reasons = [];
            $matchedRefs = [];

            // 1. Direct COBIT GAMO / Practice code mention in title, code, summary, or URL path
            if (in_array($objectiveId, $directCodes, true)) {
                $rawScore += 55.0;
                $reasons[] = "Kode {$objectiveId} terdeteksi langsung pada dokumen";
            }

            // 2. Bilingual Indonesian + English domain lexicon matching
            $lexiconHitScore = 0.0;
            $matchedKeywords = [];
            foreach (self::GAMO_LEXICON[$objectiveId] ?? [] as $phrase) {
                $normalizedPhrase = $this->normalizeText($phrase);
                if ($normalizedPhrase === '') {
                    continue;
                }

                $wordCount = substr_count($normalizedPhrase, ' ') + 1;
                if ($wordCount > 1) {
                    if ($this->containsPhrase($normalizedText, $normalizedPhrase)) {
                        $lexiconHitScore += 22.0;
                        $matchedKeywords[] = $phrase;
                    }
                } elseif (strlen($normalizedPhrase) <= 3) {
                    if (preg_match('/\b'.preg_quote($normalizedPhrase, '/').'\b/u', $normalizedText)) {
                        $lexiconHitScore += 14.0;
                        $matchedKeywords[] = $phrase;
                    }
                } elseif ($this->containsPhrase($normalizedText, $normalizedPhrase) || in_array($normalizedPhrase, $queryTokens, true)) {
                    $lexiconHitScore += 13.0;
                    $matchedKeywords[] = $phrase;
                }
            }
            if ($lexiconHitScore > 0) {
                $cappedLexicon = min(46.0, $lexiconHitScore);
                $rawScore += $cappedLexicon;
                $topTerms = array_slice(array_values(array_unique($matchedKeywords)), 0, 3);
                $reasons[] = 'Kata kunci cocok: '.implode(', ', $topTerms);
            }

            // 3. Curated document reference catalog (mst_evidence_ref)
            $bestRefScore = 0.0;
            foreach ($referencesByObjective->get($objectiveId, collect()) as $ref) {
                $refScore = $this->scoreReferenceMatch($normalizedText, $queryTokens, $ref);
                if ($refScore >= 26.0) {
                    $matchedRefs[] = [
                        'id' => (int) $ref->id,
                        'objective_id' => $objectiveId,
                        'nama_dokumen' => $ref->nama_dokumen,
                        'keterangan' => $ref->keterangan,
                        'score' => (int) min(99, round($refScore)),
                    ];
                    if ($refScore > $bestRefScore) {
                        $bestRefScore = $refScore;
                    }
                }
            }
            if ($matchedRefs !== []) {
                usort($matchedRefs, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);
                $matchedRefs = array_slice($matchedRefs, 0, 4);
                $rawScore += min(42.0, $bestRefScore * 0.6);
                $reasons[] = 'Cocok dengan ref kebutuhan: '.$matchedRefs[0]['nama_dokumen'];
            }

            // 4. COBIT 2019 objective/practice/output/policy corpus overlap
            $corpusTokens = $masterKeywordsByObjective[$objectiveId] ?? [];
            if ($corpusTokens !== [] && $queryTokens !== []) {
                $overlap = array_values(array_intersect($queryTokens, $corpusTokens));
                if ($overlap !== []) {
                    $corpusScore = min(24.0, count($overlap) * 7.5);
                    $rawScore += $corpusScore;
                    if ($reasons === []) {
                        $reasons[] = 'Relevan dengan praktik COBIT: '.implode(', ', array_slice($overlap, 0, 3));
                    }
                }
            }

            // 5. Historical mapping boost (anonymized aggregate objective score only)
            $histScore = (float) ($historicalObjectiveBoosts[$objectiveId] ?? 0.0);
            if ($histScore > 0 && ($rawScore >= 12.0 || $histScore >= 15.0)) {
                $rawScore += min(18.0, $histScore);
                if ($reasons === [] || $histScore >= 8.0) {
                    $reasons[] = 'Selaras dengan pola pemetaan GAMO pada histori assessment';
                }
            }

            // 6. Gentle tie-breaker if user pre-selected the COBIT domain group
            if ($rawScore > 0 && in_array($domain, $selectedGroupsInput, true)) {
                $rawScore += 6.0;
            }

            if ($rawScore < 20.0) {
                continue;
            }

            $confidence = (int) min(99, max(25, round($rawScore * 1.15)));
            $confidenceLabel = $confidence >= 75
                ? 'Sangat Relevan'
                : ($confidence >= 50 ? 'Relevan' : 'Mungkin Terkait');

            $scoredAll[] = [
                'objective_id' => $objectiveId,
                'objective_name' => trim((string) $objective->objective, '" '),
                'domain' => $domain,
                'score' => $confidence,
                'raw_score' => round($rawScore, 2),
                'confidence_label' => $confidenceLabel,
                'in_scope' => $scopeObjectiveIds === [] || in_array($objectiveId, $scopeObjectiveIds, true),
                'is_assigned' => $allowedObjectiveIds === null || in_array($objectiveId, $allowedObjectiveIds, true),
                'reasons' => array_values(array_unique($reasons)),
                'matched_references' => $matchedRefs,
                'matched_activities' => [],
            ];
        }

        usort($scoredAll, static function (array $a, array $b): int {
            // Prefer in-scope / assigned items slightly on close scores, then score desc
            if ($a['score'] !== $b['score']) {
                return $b['score'] <=> $a['score'];
            }
            if ($a['is_assigned'] !== $b['is_assigned']) {
                return $b['is_assigned'] <=> $a['is_assigned'];
            }

            return strcmp($a['objective_id'], $b['objective_id']);
        });

        $outOfScopeHints = [];
        if ($allowedObjectiveIds !== null) {
            $outOfScopeHints = collect($scoredAll)
                ->filter(fn (array $item): bool => ! $item['is_assigned'])
                ->take(4)
                ->map(fn (array $item): array => [
                    'objective_id' => $item['objective_id'],
                    'objective_name' => $item['objective_name'],
                    'score' => $item['score'],
                ])
                ->values()
                ->all();

            $scoredAll = array_values(array_filter(
                $scoredAll,
                static fn (array $item): bool => $item['is_assigned']
            ));
        }

        $suggestions = array_slice($scoredAll, 0, $limit);

        if ($includeActivities && $suggestions !== []) {
            $suggestions = $this->attachMatchedActivities(
                $suggestions,
                $focusAreaId,
                $normalizedText,
                $queryTokens,
                $existingEvidenceTitle,
                $options['attached_map'] ?? []
            );
        }

        $suggestedGroups = collect($suggestions)
            ->filter(fn (array $item): bool => $item['score'] >= 45)
            ->pluck('domain')
            ->unique()
            ->values()
            ->all();

        if ($suggestedGroups === [] && $suggestions !== []) {
            $suggestedGroups = [$suggestions[0]['domain']];
        }

        return [
            'query_tokens' => $queryTokens,
            'suggested_groups' => $suggestedGroups,
            'suggestions' => $suggestions,
            'out_of_scope_hints' => $outOfScopeHints,
        ];
    }

    /**
     * Merge partial request fields with an existing MstEvidence record without assuming keys are present.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function mergeWithEvidence(array $input, object $evidence): array
    {
        $merged = [];
        foreach (['judul_dokumen', 'no_dokumen', 'summary', 'link', 'tipe', 'ket_tipe', 'grup'] as $field) {
            $value = $input[$field] ?? null;
            $merged[$field] = ($value !== null && $value !== '') ? $value : ($evidence->{$field} ?? null);
        }

        return $merged;
    }

    /**
     * @param  list<array<string, mixed>>  $suggestions
     * @param  list<string>  $queryTokens
     * @param  array<int, list<string>>  $attachedMap
     * @return list<array<string, mixed>>
     */
    private function attachMatchedActivities(
        array $suggestions,
        int $focusAreaId,
        string $normalizedText,
        array $queryTokens,
        string $existingEvidenceTitle,
        array $attachedMap
    ): array {
        if (! Schema::hasTable('mst_practice') || ! Schema::hasTable('mst_activities')) {
            return $suggestions;
        }

        $objectiveIds = array_column($suggestions, 'objective_id');
        $practices = DB::table('mst_practice')
            ->whereIn('objective_id', $objectiveIds)
            ->when(Schema::hasColumn('mst_practice', 'focus_area_id'), fn ($q) => $q->where('focus_area_id', $focusAreaId))
            ->get(['practice_id', 'objective_id', 'practice_name']);

        if ($practices->isEmpty()) {
            return $suggestions;
        }

        $practiceIds = $practices->pluck('practice_id')->all();
        $activities = DB::table('mst_activities')
            ->whereIn('practice_id', $practiceIds)
            ->orderBy('capability_lvl')
            ->orderBy('activity_id')
            ->get(['activity_id', 'practice_id', 'description', 'capability_lvl']);

        $outputsByPractice = Schema::hasTable('mst_infoflowoutput')
            ? DB::table('mst_infoflowoutput')
                ->whereIn('practice_id', $practiceIds)
                ->get(['practice_id', 'description'])
                ->groupBy('practice_id')
            : collect();

        $practiceById = $practices->keyBy('practice_id');
        $expandedTokens = $this->expandTokensForActivityMatch($queryTokens);
        $activitiesByObjective = [];

        foreach ($activities as $activity) {
            $practice = $practiceById->get($activity->practice_id);
            if (! $practice) {
                continue;
            }
            $objectiveId = strtoupper(trim((string) $practice->objective_id));
            $practiceCode = trim((string) $practice->practice_id, '" ');
            $practiceName = trim((string) $practice->practice_name, '" ');
            $activityDesc = trim((string) $activity->description, '" ');
            $outputText = $outputsByPractice->get($activity->practice_id, collect())
                ->pluck('description')
                ->map(fn ($d): string => trim((string) $d, '" '))
                ->implode(' ');

            $activityTokens = $this->tokenize("{$practiceName} {$activityDesc}");
            $overlap = array_values(array_intersect($expandedTokens, $activityTokens));

            $actScore = count($overlap) * 14;
            if (preg_match('/\b'.preg_quote(strtolower($practiceCode), '/').'\b/', $normalizedText)) {
                $actScore += 50;
            }
            if ($outputText !== '' && $expandedTokens !== []) {
                $outputTokens = $this->tokenize($outputText);
                $actScore += count(array_intersect($expandedTokens, $outputTokens)) * 11;
            }

            $normalizedExisting = mb_strtolower($existingEvidenceTitle);
            $attachedTitles = array_map(
                static fn ($title): string => mb_strtolower(trim((string) $title)),
                $attachedMap[(int) $activity->activity_id] ?? []
            );

            $activitiesByObjective[$objectiveId][] = [
                'activity_id' => (int) $activity->activity_id,
                'practice_id' => $practiceCode,
                'practice_name' => $practiceName,
                'capability_lvl' => (int) ($activity->capability_lvl ?? 0),
                'description' => $activityDesc,
                'match_score' => min(99, $actScore),
                'recommended' => $actScore >= 14,
                'already_attached' => $normalizedExisting !== '' && in_array($normalizedExisting, $attachedTitles, true),
            ];
        }

        foreach ($suggestions as &$suggestion) {
            $objectiveId = $suggestion['objective_id'];
            $items = $activitiesByObjective[$objectiveId] ?? [];

            usort($items, static function (array $a, array $b): int {
                if ($a['match_score'] !== $b['match_score']) {
                    return $b['match_score'] <=> $a['match_score'];
                }
                if ($a['capability_lvl'] !== $b['capability_lvl']) {
                    return $a['capability_lvl'] <=> $b['capability_lvl'];
                }

                return $a['activity_id'] <=> $b['activity_id'];
            });

            // Mark top 2 activities in a strong GAMO match as recommended if none matched English activity text directly
            $hasDirectRecommended = collect($items)->contains(fn (array $a): bool => $a['recommended']);
            if (! $hasDirectRecommended && $suggestion['score'] >= 65 && $items !== []) {
                foreach (array_slice(array_keys($items), 0, 2) as $idx) {
                    $items[$idx]['recommended'] = true;
                }
            }

            $suggestion['matched_activities'] = $items;
        }
        unset($suggestion);

        return $suggestions;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return list<string>
     */
    private function extractSearchableParts(array $input): array
    {
        $parts = [
            (string) ($input['judul_dokumen'] ?? ''),
            (string) ($input['no_dokumen'] ?? ''),
            (string) ($input['summary'] ?? ''),
            (string) ($input['ket_tipe'] ?? ''),
        ];

        $link = trim((string) ($input['link'] ?? ''));
        if ($link !== '') {
            $decoded = urldecode($link);
            $path = (string) parse_url($decoded, PHP_URL_PATH);
            $query = (string) parse_url($decoded, PHP_URL_QUERY);
            parse_str($query, $queryParams);
            $idParam = (string) ($queryParams['id'] ?? $queryParams['parent'] ?? '');

            $linkText = trim($path.' '.$idParam);
            if ($linkText !== '') {
                $parts[] = str_replace(['/', '\\', '_', '-', '.', '%20'], ' ', $linkText);
            }
        }

        return $parts;
    }

    /**
     * @return list<string>
     */
    private function extractDirectCodes(string $text): array
    {
        preg_match_all(
            '/\b(EDM0[1-5]|APO(?:0[1-9]|1[0-4])|BAI(?:0[1-9]|1[01])|DSS0[1-6]|MEA0[1-4])(?:\.\d{2})?\b/i',
            $text,
            $matches
        );

        return array_values(array_unique(array_map('strtoupper', $matches[1] ?? [])));
    }

    private function scoreReferenceMatch(string $normalizedText, array $queryTokens, object $ref): float
    {
        $refName = trim((string) ($ref->nama_dokumen ?? ''));
        if ($refName === '') {
            return 0.0;
        }

        $normalizedRefName = $this->normalizeText($refName);
        if ($normalizedRefName !== '' && $this->containsPhrase($normalizedText, $normalizedRefName)) {
            return 72.0;
        }

        $refNameTokens = $this->tokenize($refName);
        $refDescTokens = $this->tokenize((string) ($ref->keterangan ?? ''));

        $nameMatches = count(array_intersect($queryTokens, $refNameTokens));
        $descMatches = count(array_intersect($queryTokens, $refDescTokens));

        if ($nameMatches === 0 && $descMatches < 2) {
            return 0.0;
        }

        $nameCoverage = $refNameTokens !== [] ? ($nameMatches / count($refNameTokens)) : 0.0;

        return ($nameMatches * 18.0) + ($nameCoverage * 26.0) + min(18.0, $descMatches * 7.0);
    }

    private function loadObjectives(int $focusAreaId): Collection
    {
        if (! Schema::hasTable('mst_objective')) {
            return collect();
        }

        return DB::table('mst_objective')
            ->where('focus_area_id', $focusAreaId)
            ->orderBy('objective_id')
            ->get(['objective_id', 'objective', 'objective_description', 'objective_purpose']);
    }

    private function loadReferencesByObjective(int $focusAreaId): Collection
    {
        if (! Schema::hasTable('mst_evidence_ref')) {
            return collect();
        }

        return DB::table('mst_evidence_ref')
            ->where('focus_area_id', $focusAreaId)
            ->where('is_active', true)
            ->get(['id', 'objective_id', 'nama_dokumen', 'keterangan'])
            ->groupBy(fn ($row): string => strtoupper(trim((string) $row->objective_id)));
    }

    /**
     * @return array<string, list<string>>
     */
    private function loadObjectiveKeywords(int $focusAreaId): array
    {
        if (! Schema::hasTable('mst_objective')) {
            return [];
        }

        $keywords = [];
        $objectives = DB::table('mst_objective')
            ->where('focus_area_id', $focusAreaId)
            ->get(['objective_id', 'objective', 'objective_description', 'objective_purpose']);

        foreach ($objectives as $objective) {
            $id = strtoupper(trim((string) $objective->objective_id));
            $keywords[$id] = $this->tokenize(
                "{$objective->objective} {$objective->objective_description} {$objective->objective_purpose}"
            );
        }

        if (Schema::hasTable('mst_practice')) {
            $practices = DB::table('mst_practice')
                ->when(Schema::hasColumn('mst_practice', 'focus_area_id'), fn ($q) => $q->where('focus_area_id', $focusAreaId))
                ->get(['practice_id', 'objective_id', 'practice_name']);

            foreach ($practices as $practice) {
                $id = strtoupper(trim((string) $practice->objective_id));
                if (! isset($keywords[$id])) {
                    continue;
                }
                $keywords[$id] = array_values(array_unique(array_merge(
                    $keywords[$id],
                    $this->tokenize((string) $practice->practice_name)
                )));
            }
        }

        return $keywords;
    }

    /**
     * Aggregate anonymized objective frequencies from existing trs_activityeval rows whose
     * evidence text overlaps meaningfully with the query tokens.
     *
     * @param  list<string>  $queryTokens
     * @return array<string, float>
     */
    private function loadHistoricalObjectiveBoosts(array $queryTokens): array
    {
        if ($queryTokens === [] || ! Schema::hasTable('trs_activityeval') || ! Schema::hasTable('mst_activities') || ! Schema::hasTable('mst_practice')) {
            return [];
        }

        $strongTokens = array_values(array_filter(
            $queryTokens,
            static fn (string $token): bool => strlen($token) >= 4
        ));
        if ($strongTokens === []) {
            return [];
        }

        $probeTokens = array_slice($strongTokens, 0, 5);

        $rows = DB::table('trs_activityeval as ae')
            ->join('mst_activities as a', 'a.activity_id', '=', 'ae.activity_id')
            ->join('mst_practice as p', 'p.practice_id', '=', 'a.practice_id')
            ->whereNotNull('ae.evidence')
            ->where('ae.evidence', '!=', '')
            ->where(function ($query) use ($probeTokens): void {
                foreach ($probeTokens as $token) {
                    $query->orWhere('ae.evidence', 'like', '%'.$token.'%');
                }
            })
            ->limit(250)
            ->get(['p.objective_id', 'ae.evidence']);

        $objectiveHits = [];
        foreach ($rows as $row) {
            $objectiveId = strtoupper(trim((string) $row->objective_id));
            $rowTokens = $this->tokenize((string) $row->evidence);
            $overlapCount = count(array_intersect($strongTokens, $rowTokens));
            if ($overlapCount === 0) {
                continue;
            }
            $objectiveHits[$objectiveId] = ($objectiveHits[$objectiveId] ?? 0.0) + min(4.0, $overlapCount * 1.5);
        }

        return array_map(static fn (float $score): float => min(18.0, $score * 1.5), $objectiveHits);
    }

    private function normalizeText(string $text): string
    {
        $lower = mb_strtolower($text);
        $cleaned = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $lower) ?? '';

        return trim((string) preg_replace('/\s+/u', ' ', $cleaned));
    }

    /**
     * @return list<string>
     */
    private function tokenize(string $text): array
    {
        $normalized = $this->normalizeText($text);
        if ($normalized === '') {
            return [];
        }

        $tokens = [];
        foreach (explode(' ', $normalized) as $token) {
            if (strlen($token) < 2 || is_numeric($token)) {
                continue;
            }
            if (in_array($token, self::STOP_WORDS, true)) {
                continue;
            }
            $tokens[] = $token;
        }

        return array_values(array_unique($tokens));
    }

    /**
     * @param  list<string>  $queryTokens
     * @return list<string>
     */
    private function expandTokensForActivityMatch(array $queryTokens): array
    {
        $expanded = $queryTokens;
        foreach ($queryTokens as $token) {
            if (isset(self::ID_TO_EN_ACTIVITY_BRIDGE[$token])) {
                foreach (self::ID_TO_EN_ACTIVITY_BRIDGE[$token] as $enToken) {
                    $expanded[] = $enToken;
                }
            }
        }

        return array_values(array_unique($expanded));
    }

    private function containsPhrase(string $haystack, string $phrase): bool
    {
        return $phrase !== '' && (bool) preg_match('/(?:^|\s)'.preg_quote($phrase, '/').'(?:\s|$)/u', $haystack);
    }

    private function extractDomain(string $objectiveId): string
    {
        if (preg_match('/^(EDM|APO|BAI|DSS|MEA)/i', $objectiveId, $match)) {
            return strtoupper($match[1]);
        }

        return 'OTHER';
    }
}
