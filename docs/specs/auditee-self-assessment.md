# SPS — Self-Assessment Auditee & Penugasan GAMO oleh Assessor

| Atribut | Isi |
|---|---|
| Modul | `Assessment\SelfAssessment` (perluasan `Assessment`, `AccessAssignment`, dan `UserOrganization`) |
| Status | v1.1 — terimplementasi; revisi: kandidat Auditee dari keanggotaan organisasi (Admin), Auditee hanya Rating + Evidence, RACI hanya saran, jawaban kolektif tampil di Assessment Detail |
| Terkait | [cobit-role-access.md](cobit-role-access.md), `AssessmentAccessService`, `ActivityEvaluationService`, `UserOrganizationService` |

---

## 1. Latar Belakang

Saat ini pada platform **COBIT 2019 Assessment**:

- Akun berprofil **Auditee** (`UserAccessProfile::Viewer`) bersifat *read-only* sepenuhnya: `PermissionCatalog::readOnlyBlocked()` dan `Gate::before` di `AppServiceProvider` memblokir `assessments.input`.
- Penilaian resmi (`trs_activityeval`) hanya menyimpan **satu** baris per `(eval_id, activity_id)`, dan `ActivityEvaluationService::sync()` menghapus (*purge*) baris activity lain yang tidak ikut terkirim dalam payload form.
- Di halaman `/assessment`, seluruh `MstEval` milik organisasi user muncul di daftar **Assessment Ditugaskan** berdasarkan keanggotaan organisasi (`trs_userorganization`), tanpa pengaturan GAMO per user oleh Assessor.
- Belum ada tampilan khusus bagi **Assessor** (selain Admin) untuk menugaskan user tertentu ke organisasi + assessment + daftar GAMO tertentu.

---

## 2. Tujuan

1. **View Penugasan Assessor ala Manage Assessment (`/assessment/assignments`)**: Mengadopsi tampilan *Assessment Evaluation Directory* (seperti **Admin Console → Manage Assessment**) yang dapat dibuka oleh **Assessor** (`assessments.input`) dan **Admin**. Assessor melihat daftar `MstEval` khusus organisasi yang menjadi aksesnya (lengkap dengan filter *Cari, Tahun, Organisasi, Status*, kolom *Assigned*, serta tombol **`Assign`** & **`Review`** per baris maupun tombol cepat **`+ Assign Auditee`**) untuk mengatur **Organisasi → User → Assessment (`MstEval`) → Daftar GAMO (`objective_id`)**. Kandidat user adalah akun yang sudah ditempatkan Admin di organisasi tersebut (lihat BR-05).
2. **Self Assessment menyatu dengan "Assessment Ditugaskan" di `/assessment`**: Tidak ada tab terpisah. Baris assessment yang ditugaskan menampilkan GAMO, progres, dan tombol **Isi Self Assessment** bagi Auditee.
3. **Input Self-Assessment Auditee Terisolasi**: Auditee hanya mengisi **Rating (`N/P/L/F`)** dan **Evidence** khusus untuk GAMO yang ditugaskan kepadanya tanpa menimpa nilai resmi Assessor. Notes tetap menjadi wewenang Assessor. Satu GAMO dapat ditugaskan ke beberapa Auditee; setiap Auditee hanya melihat jawabannya sendiri.
4. **Jawaban Kolektif di Assessment Detail**: Pada halaman Assessment Detail resmi (`/assessment/{evalId}`), Assessor melihat jawaban seluruh Auditee per activity dalam kolom **Jawaban Auditee**, lalu dapat menyalin salah satu jawaban ke form resmi sebelum menekan **Save**.
5. **Review & Adopsi oleh Assessor**: Assessor dapat meninjau perbandingan hasil Self-Assessment Auditee terhadap nilai resmi, lalu mengadopsi (*copy/apply*) nilai per activity atau per GAMO ke `trs_activityeval` sehingga skor resmi (`CalculatedScoreService`) diperbarui secara terkontrol.

---

## 3. Aturan Bisnis (*Business Rules*)

| Kode | Aturan |
|---|---|
| BR-01 | **Pemisahan Data Resmi & Self-Assessment**: Input Auditee disimpan di tabel khusus Self-Assessment (`trs_self_assessment_entries`), **bukan** langsung ke `trs_activityeval`. Skor resmi (`trs_objectivescore`, `trs_maturityscore`) tidak berubah sebelum Assessor meninjau dan mengadopsi hasilnya. |
| BR-02 | **Pembatasan GAMO per Assignment**: Auditee hanya dapat membuka, mengedit, dan menyimpan activity yang berada di bawah `objective_id` (GAMO) yang di-assign untuk kombinasi `(eval_id, user_id)`. Validasi dilakukan *server-side*. |
| BR-03 | **Kunci Status Assessment**: Jika `mst_eval.status === 'finished'`, Self-Assessment menjadi *read-only* (tidak dapat diubah atau dikirim ulang). |
| BR-04 | **Wewenang View Penugasan (`Assessor` & `Admin`)**:<br>- **Admin** dapat memilih seluruh organisasi aktif dan seluruh `MstEval`.<br>- **Assessor** (`assessments.input`) hanya dapat memilih organisasi yang terhubung ke akunnya (`assignedOrganizations()`) dan `MstEval` yang memenuhi `AssessmentAccessService::canManage()`. |
| BR-05 | **Keanggotaan Organisasi Dikelola Admin**: Kandidat Auditee untuk organisasi `X` adalah akun yang sudah terhubung ke `X` di `trs_userorganization` (ditempatkan Admin). **Assessor** tidak dapat menugaskan user di luar organisasi `X` (ditolak dengan error validasi `user_id`). **Admin** boleh memilih akun lain; saat disimpan, organisasi `X` ditambahkan ke user secara aditif (`UserOrganizationService::attachOrganization`) **tanpa menghapus** organisasi lain. |
| BR-06 | **Batas Keamanan Akun Pending / Admin**: Hanya user berstatus aktif (`isActivated = true`) dengan `role = 'user'` dan **sudah disetujui paket aksesnya** (bukan `Pending Approval` dengan `access_profile = null`) yang dapat di-assign pada halaman ini. Akun yang belum di-approve tetap harus diproses oleh Admin di **Manage User** terlebih dahulu agar pemisahan wewenang Admin vs Assessor terjaga. |
| BR-07 | **Isolasi Permission Auditee**: `assessments.input` tetap berada dalam `PermissionCatalog::readOnlyBlocked()` sehingga Auditee tidak pernah memperoleh akses tulis pada `MstEval` utama, `MasterEvidence` global, atau `Design Factor`. Izin pengisian Self-Assessment dikendalikan oleh permission khusus `assessments.self-assess` (default aktif pada profil `Auditee` / `viewer` dan dapat dikelola Admin di **Manage Akses**). |
| BR-08 | **Evidence Self-Assessment**: Auditee dapat memilih dokumen dari `mst_evidence` milik `eval_id` tersebut serta menambahkan evidence baru miliknya sendiri (`mst_evidence.created_by = auth()->id()`). Auditee hanya boleh mengubah evidence yang dibuatnya sendiri saat assessment masih `draft`, dan tidak boleh mengubah/menghapus evidence milik Assessor. |
| BR-10 | **RACI Hanya Saran**: Role COBIT 2019 (RACI) user ditampilkan sebagai badge **Saran RACI** dan tombol **Pilih Saran RACI** di modal penugasan. RACI tidak membatasi GAMO yang boleh ditugaskan dan tidak membatasi activity di workspace Self-Assessment. |
| BR-11 | **Jawaban Auditee Bersifat Saran**: Jawaban Auditee tidak pernah menulis ke `trs_activityeval` secara otomatis. Nilai resmi berubah hanya lewat **Save** Assessor (setelah tombol **Pakai**) atau **Adopsi** di halaman Review. Adopsi menyalin Rating + Evidence dan mempertahankan Notes resmi Assessor. |
| BR-09 | **Adopsi Parsial Tanpa Purge**: Saat Assessor mengadopsi hasil Self-Assessment ke `trs_activityeval`, sistem hanya melakukan `updateOrCreate` pada activity yang dipilih/diadopsi (tidak memanggil `purgeActivityEvaluations` pada activity/GAMO lain), menyinkronkan `TrsSummaryReport` / `TrsSummaryActivity`, dan menghitung ulang `CalculatedScoreService::updateCalculatedScores($evalId)`. |

---

## 4. Alur Pengguna (*End-to-End Flow*)

```mermaid
flowchart TD
    A["Assessor / Admin buka /assessment<br/>klik 'Kelola Penugasan Self-Assessment'"] --> B["Pilih Organisasi<br/>(sesuai akses Assessor)"]
    B --> C["Pilih User (Auditee)<br/>+ status keanggotaan org"]
    C --> D["Pilih Assessment (MstEval)<br/>& centang GAMO (objective_id)"]
    D --> E["Simpan Penugasan:<br/>1. Validasi user anggota organisasi (Admin: tautkan jika belum)<br/>2. Sinkronkan access_assignments<br/>3. Simpan trs_self_assessment_assignments & gamos"]
    E --> F["Auditee login & buka /assessment"]
    F --> G["Pilih tab 'Self Assessment'<br/>(terfilter organisasi aktif)"]
    G --> H["Klik 'Isi Self Assessment'<br/>(/assessment/{evalId}/self-assessment)"]
    H --> I["Input Rating (N/P/L/F) & Evidence<br/>khusus GAMO yang ditugaskan"]
    I --> J["Simpan Draft atau Kirim ke Assessor"]
    J --> K["Assessor buka Assessment Detail (/assessment/{evalId})<br/>kolom 'Jawaban Auditee' atau halaman Review per Auditee"]
    K --> L["Bandingkan nilai Auditee vs Resmi<br/>& klik 'Adopsi ke Nilai Utama'"]
    L --> M["trs_activityeval & skor capability/maturity diperbarui"]
```

---

## 5. Model Data (Database Design)

### 5.1 Tabel Baru

#### 1) `trs_self_assessment_assignments`
Menyimpan penugasan satu user (Auditee) pada satu `MstEval`.

| Kolom | Tipe | Keterangan |
|---|---|---|
| `id` | `bigIncrements` | PK |
| `eval_id` | `unsignedBigInteger` | FK `mst_eval.eval_id` (`cascadeOnDelete`) |
| `user_id` | `unsignedBigInteger` | FK `users.id` (`cascadeOnDelete`) |
| `assigned_by` | `unsignedBigInteger` nullable | FK `users.id` (`nullOnDelete`) |
| `status` | `string(30)` | `assigned` \| `in_progress` \| `submitted` (default: `assigned`) |
| `assessor_note` | `text` nullable | Catatan/instruksi penugasan dari Assessor untuk Auditee |
| `submitted_at` | `timestamp` nullable | Waktu Auditee menekan kirim/selesai |
| `created_at`, `updated_at` | `timestamp` | |
| **Unique** | `(`eval_id`, `user_id`)` | Satu assignment aktif per user per evaluation |

#### 2) `trs_self_assessment_gamos`
Menyimpan daftar GAMO (`objective_id`) yang boleh diisi oleh user pada assignment tersebut.

| Kolom | Tipe | Keterangan |
|---|---|---|
| `id` | `bigIncrements` | PK |
| `assignment_id` | `unsignedBigInteger` | FK `trs_self_assessment_assignments.id` (`cascadeOnDelete`) |
| `objective_id` | `string` | Kode GAMO (mengacu ke `mst_objective.objective_id`; validasi harus ada di scope `MstEval` via `trs_evaldetail` & `mst_objective`) |
| `created_at`, `updated_at` | `timestamp` | |
| **Unique** | `(`assignment_id`, `objective_id`)` | Tidak ada GAMO duplikat per assignment |

> [!NOTE]
> Perhatikan kompatibilitas tipe & collation `mst_objective.objective_id` di MySQL/SQLite saat menambahkan FK atau index (mengingat tabel `mst_objective` sudah ada sejak migrasi awal `2025_05_28_030624_create_mst_objective_table.php`). Jika collation di DB eksisting berbeda antar tabel, validasi referensial dapat ditegakkan di layer aplikasi + index string agar migrasi aman di MySQL produksi maupun SQLite test.

#### 3) `trs_self_assessment_entries`
Menyimpan hasil isian Self-Assessment per `(assignment_id, activity_id)` secara terpisah dari `trs_activityeval`.

| Kolom | Tipe | Keterangan |
|---|---|---|
| `id` | `bigIncrements` | PK |
| `assignment_id` | `unsignedBigInteger` | FK `trs_self_assessment_assignments.id` (`cascadeOnDelete`) |
| `eval_id` | `unsignedBigInteger` | FK `mst_eval.eval_id` (`cascadeOnDelete`) |
| `user_id` | `unsignedBigInteger` | FK `users.id` (`cascadeOnDelete`) |
| `activity_id` | `unsignedBigInteger` | FK `mst_activities.activity_id` (`cascadeOnDelete`) |
| `level_achieved` | `enum('N','P','L','F')` nullable | Rating sementara / self-assessment (nullable jika baru isi evidence) |
| `evidence` | `text` nullable | Teks/daftar judul dokumen evidence |
| `evidence_names` | `json` nullable | Array judul dokumen terpilih (konsisten dengan payload `AssessmentDataConverter`) |
| `notes` | `text` nullable | Tidak diisi Auditee (selalu `null` sejak v1.1); kolom dipertahankan untuk kompatibilitas data lama |
| `adopted_at` | `timestamp` nullable | Terisi ketika Assessor menyalin entry ini ke `trs_activityeval` |
| `adopted_by` | `unsignedBigInteger` nullable | FK `users.id` (`nullOnDelete`) |
| `created_at`, `updated_at` | `timestamp` | |
| **Unique** | `(`assignment_id`, `activity_id`)` | Satu entry self-assessment per activity per assignment |

### 5.2 Perubahan Tabel Eksisting

#### `mst_evidence`
- Tambah kolom nullable `created_by` (`unsignedBigInteger` nullable, FK `users.id`, `nullOnDelete`) untuk membedakan dokumen evidence yang dibuat oleh Auditee pada mode Self-Assessment dengan dokumen yang dibuat oleh Assessor/Admin.

#### `permissions` & `trs_access_profile_permissions`
- Tambah permission baru `PermissionCatalog::AssessmentsSelfAssess = 'assessments.self-assess'` (`"Isi Self Assessment"`).
- Masukkan ke `PermissionCatalog::profileAssignable()` dan `UserAccessProfile::Viewer::defaultPermissions()` (serta sinkronkan ke database melalui migrasi sebagaimana `2026_12_03_000001_enable_auditee_readonly_detail_view.php`).

---

## 6. Kebutuhan Fungsional & Antarmuka (UI/UX)

### FR-01 — Halaman Penugasan Assessor (`/assessment/assignments`, Mengadopsi *Manage Assessment Directory*)
- **Akses**: User dengan `assessments.input` (Assessor) atau `role = admin`.
- **Tombol Pintu Masuk**: Pada header aksi di `/assessment` (sejajar tombol `All Reports`, `Master Evidence`, `Assessment Baru`), tampilkan tombol **Manage & Assign Assessment** untuk user yang berhak (`@can('assessments.input')` atau Admin). Admin juga dapat langsung melakukan aksi Assign/Review yang sama dari **Admin Console → Manage Assessment** (`/admin/assessments`).
- **Tampilan Directory (Berbagi Komponen dengan `admin/evaluations/index.blade.php`)**:
  - **4 Kartu Statistik**: `Total Assessment`, `Finished`, `Draft`, `Owner / Org` (terhitung sesuai cakupan akses user).
  - **Filter Card**: `Cari` (Eval ID, owner, email, organisasi, tahun), `Tahun`, `Organisasi` (dropdown hanya berisi organisasi akses Assessor; Admin melihat semua organisasi aktif), `Status` (`Draft` / `Finished`), tombol `Filter` dan `Reset`.
  - **Header Directory**: Judul *Assessment Evaluation Directory*, chip jumlah data, dan tombol cepat **`+ Assign Auditee`** (Admin pada `/admin/assessments` tetap memiliki checkbox `Tampil di pengguna` dan tombol `Simpan tampilan`).
  - **Kolom Tabel Enterprise**: `Assessment`, (`Tampil di pengguna` khusus Admin), `Owner`, `Organisasi`, `Status`, `Scope`, `Score`, `Target`, **`Assigned`** (menampilkan jumlah `direct assignment` + ringkasan jumlah `self-assessment` & status `submitted`), `Last Update`, dan **`Aksi`** (`Detail`, `Report`, **`Assign`**, dan **`Review`** jika sudah ada assignment self-assessment).
- **Modal Penugasan per GAMO** (dibuka dari tombol `Assign` baris `Eval #...` dengan Organisasi + Assessment terisi otomatis, atau dari `+ Assign Auditee`):
  - Pilih **Organisasi** dan **Assessment (`MstEval`)**.
  - Tabel bergaya spreadsheet: `Organisasi` | `Assessment` | `Jumlah & Nama Scope` | `GAMO Terpilih` | `Pengisi`. Kolom kiri digabung (rowspan); tiap GAMO berisi satu baris per pengisi (`Nama - email - role`, status, tombol **Review** dan **×** hapus) lalu baris tombol **Pilih user**.
  - **Pilih user** membuka modal checklist: cari nama/email, **filter organisasi** (default organisasi assessment; Admin dapat memilih *Semua organisasi*), tombol *Centang Saran RACI*, *Pilih Semua yang Tampil*, *Kosongkan*, dan catatan instruksi opsional. Badge: *Saran RACI*, *belum di organisasi ini* (hanya Admin), *sudah ditugaskan*.
  - Simpan memanggil `POST /assessment/assignments/gamo` (`syncGamoAssignees`): user tercentang menjadi tepat pengisi GAMO tersebut. User yang dihapus hanya kehilangan GAMO itu; assignment tanpa GAMO tersisa dicabut. Konfirmasi muncul sebelum menghapus pengisi.
  - Kandidat: Assessor hanya anggota organisasi; Admin juga akun lain (ditautkan ke organisasi saat disimpan). Akun *Pending Approval* tidak pernah tampil.

### FR-02 — Self Assessment menyatu dengan "Assessment Ditugaskan" di `/assessment`
- Tidak ada tab atau menu "Self Assessment" terpisah. Bagi Auditee, baris di section **Assessment Ditugaskan** adalah self-assessment mereka.
- Baris assessment yang memiliki assignment self-assessment untuk user login menampilkan blok **Tugas Anda** di kolom Scope:
  - Badge GAMO yang ditugaskan (`EDM01`, `APO12`, ...).
  - Progres pengisian (`terisi/total activity`).
  - Status (`Assigned`, `In Progress`, `Submitted`, atau `Assessment Finish`) dan potongan catatan Assessor.
- Kolom Aksi menampilkan tombol utama **Isi Self Assessment** (atau **Lihat Jawaban** saat assessment Finish) ke `/assessment/{evalId}/self-assessment`.
- Bagi user yang tidak dapat mengelola assessment tersebut, tombol `Detail` disembunyikan dan link Scope diarahkan ke workspace self-assessment, agar hanya ada satu pintu masuk.
- Assessment yang disembunyikan Admin (`show_on_user_page = false`) tetap tampil untuk Auditee yang ditugaskan.
- Section header menampilkan petunjuk jumlah assessment yang perlu diisi user.

### FR-03 — Workspace Input Self-Assessment (`/assessment/{evalId}/self-assessment`)
- Menggunakan tampilan yang konsisten dengan `assessmentDetail/index.blade.php` (card per GAMO, practice, activity, capability level, pilihan rating `N/P/L/F`, modal pemilihan Evidence). Kolom Notes disembunyikan pada mode Self-Assessment.
- **Perbedaan utama dibanding halaman Detail Assessor**:
  1. **Hanya menampilkan GAMO (`objective_id`) yang ada di `trs_self_assessment_gamos` untuk user tersebut** (GAMO lain pada `MstEval` tidak dirender dan tidak dapat diakses).
  2. Menampilkan header info: Daftar GAMO jatah user, catatan dari Assessor (`assessor_note`), dan status Self-Assessment (`Assigned` / `In Progress` / `Submitted`).
  3. Di modal Evidence, Auditee dapat memilih dokumen yang sudah ada di `mst_evidence` milik `eval_id` tersebut **atau** menambah dokumen evidence baru miliknya (via endpoint khusus self-assessment).
  4. Tombol aksi:
     - **Simpan Draft** (menyimpan ke `trs_self_assessment_entries`, status menjadi `in_progress`).
     - **Kirim ke Assessor** (menyimpan entry + menandai `status = submitted` dan `submitted_at = now()`).

### FR-05 — Jawaban Kolektif Auditee di Assessment Detail (`/assessment/{evalId}`)
- Hanya dirender untuk user yang lolos `AssessmentAccessService::canManage()` dan bila assessment memiliki minimal satu penugasan. Pembaca read-only (termasuk Auditee) tidak menerima data ini.
- **Panel ringkasan** di bawah toolbar: daftar Auditee (avatar berwarna, GAMO, progres rating `x / total activity`, status, waktu kirim), switch **Tampilkan kolom auditee**, tautan **Review per Auditee** dan **Kelola Penugasan**.
- **Kolom "Jawaban Auditee"** di tabel activity (setelah kolom Rating):
  - Sebaran rating, misal `F × 2` `L × 1`, plus penanda *beda* bila rating Auditee tidak seragam.
  - Satu baris per Auditee: rating, nama, badge *Draft* (belum dikirim), tanda ✓ (sudah diadopsi), daftar evidence (lipat/buka).
  - Tombol **Pakai**: menyalin rating ke select resmi dan menggabungkan evidence Auditee ke evidence resmi di form. Tidak ada penyimpanan sampai Assessor menekan **Save**.
  - Activity tanpa jawaban menampilkan *Belum ada jawaban*; GAMO yang tidak ditugaskan ke siapa pun menampilkan *GAMO tidak ditugaskan*.
- Data disusun oleh `SelfAssessmentReviewService::buildAnswerBoard()`.

### FR-04 — Halaman Review & Adopsi Assessor (`/assessment/{evalId}/self-assessment/review`)
- Dapat dibuka oleh Assessor/Admin yang berwenang (`AssessmentAccessService::canManage()`) dari halaman **Penugasan Self-Assessment** maupun tombol di `Assessment Detail`.
- Menampilkan pemilih/tab per Auditee yang di-assign pada `eval_id` tersebut.
- Tabel murni self-assessment per GAMO (tanpa kolom nilai resmi Assessor):
  - Practice (sel digabung), **NO** (nomor activity 1..n per practice, sama seperti referensi COBIT), Deskripsi Activity, dan **Capability Level** (sel digabung per level)
  - **Nilai Self-Assessment Auditee** (Rating, Evidence)
  - Status Adopsi (`Belum Diadopsi` / `Sudah Diadopsi pada ...`)
  - Checkbox pilihan + tombol **Adopsi Terpilih ke Nilai Utama** dan **Adopsi Seluruh GAMO Ini**.

- Tombol **Terjemahkan (ID)** (juga di Assessment Detail dan workspace Auditee) menerjemahkan nama practice & deskripsi activity ke Bahasa Indonesia memakai Translator API bawaan browser (Chrome 138+, on-device, tanpa layanan eksternal). Klik lagi untuk kembali ke teks asli. Browser yang belum mendukung menampilkan saran memakai fitur terjemahan bawaan Chrome.

---

## 7. Arsitektur Kode & Routing (Rencana Implementasi)

### 7.1 Aturan Penting Routing (`routes/web/assessment.php`)
Route statis `/assessment/assignments` **wajib** didaftarkan **sebelum** route wildcard `/assessment/{evalId}` agar tidak tertangkap sebagai `$evalId`.

```text
# Assessor / Admin — Kelola Penugasan & Review Self-Assessment (middleware: auth, approved.user, permission:assessments.input)
GET    /assessment/assignments                                        -> SelfAssessmentAssignmentController@index      (assessment.assignments.index)
GET    /assessment/assignments/context                                -> SelfAssessmentAssignmentController@context    (assessment.assignments.context)  [AJAX: evals & GAMO by org]
POST   /assessment/assignments                                        -> SelfAssessmentAssignmentController@store      (assessment.assignments.store)
POST   /assessment/assignments/gamo                                   -> SelfAssessmentAssignmentController@syncGamo   (assessment.assignments.sync-gamo) [checklist pengisi per GAMO]
PUT    /assessment/assignments/{assignment}                           -> SelfAssessmentAssignmentController@update     (assessment.assignments.update)
DELETE /assessment/assignments/{assignment}                           -> SelfAssessmentAssignmentController@destroy    (assessment.assignments.destroy)
GET    /assessment/{evalId}/self-assessment/review                    -> SelfAssessmentReviewController@show           (assessment.self-assessment.review)
POST   /assessment/{evalId}/self-assessment/review/adopt              -> SelfAssessmentReviewController@adopt          (assessment.self-assessment.adopt)

# Auditee — Workspace Self-Assessment (middleware: auth, approved.user, permission:assessments.self-assess|assessments.input)
GET    /assessment/{evalId}/self-assessment                           -> SelfAssessmentController@show                 (assessment.self-assessment.show)
GET    /assessment/{evalId}/self-assessment/load                      -> SelfAssessmentController@load                 (assessment.self-assessment.load)
POST   /assessment/{evalId}/self-assessment/save                      -> SelfAssessmentController@save                 (assessment.self-assessment.save)
POST   /assessment/{evalId}/self-assessment/submit                    -> SelfAssessmentController@submit               (assessment.self-assessment.submit)
POST   /assessment/{evalId}/self-assessment/evidence                  -> SelfAssessmentController@storeEvidence        (assessment.self-assessment.evidence.store)
PUT    /assessment/{evalId}/self-assessment/evidence/{evidenceId}     -> SelfAssessmentController@updateEvidence       (assessment.self-assessment.evidence.update)
```

### 7.2 Komponen Baru yang Direncanakan

```text
app/Models/SelfAssessmentAssignment.php
app/Models/SelfAssessmentGamo.php
app/Models/SelfAssessmentEntry.php

app/Services/Assessment/SelfAssessment/SelfAssessmentAssignmentService.php  # CRUD assignment, kandidat per organisasi, sync access_assignments
app/Services/Assessment/SelfAssessment/SelfAssessmentWorkspaceService.php   # build form scoped by assigned GAMO, save entries, submit
app/Services/Assessment/SelfAssessment/SelfAssessmentReviewService.php      # compare Auditee vs Official & adopt safely without purge

app/Http/Controllers/Assessment/SelfAssessmentAssignmentController.php
app/Http/Controllers/Assessment/SelfAssessmentController.php
app/Http/Controllers/Assessment/SelfAssessmentReviewController.php

app/Http/Requests/Assessment/StoreSelfAssessmentAssignmentRequest.php
app/Http/Requests/Assessment/SaveSelfAssessmentRequest.php
app/Http/Requests/Assessment/AdoptSelfAssessmentRequest.php

resources/views/assessment/partials/evaluation-directory.blade.php          # Shared Manage Assessment Directory (dipakai /admin/assessments & /assessment/assignments)
resources/views/assessment/assignments/index.blade.php                      # Wrapper Assessor: directory terfilter + modal Assign User -> Org -> Assessment -> GAMO
resources/views/assessment/assignments/partials/assign-modal.blade.php      # Modal Assign User + GAMO (baik pre-selected dari baris Eval maupun mode pilih Org->User->Eval->GAMO)
resources/views/assessment/partials/evaluation-rows.blade.php               # Baris assessment + blok "Tugas Anda" & tombol Isi Self Assessment
resources/views/assessment/self_assessment/show.blade.php                   # Workspace input Auditee (atau partial shared dg assessmentDetail)
resources/views/assessment/self_assessment/review.blade.php                 # Review & Adopt oleh Assessor

database/migrations/2026_12_04_000001_create_self_assessment_tables.php
database/migrations/2026_12_04_000002_add_self_assess_permission_to_viewer_profile.php

tests/Feature/SelfAssessmentAssignmentTest.php
tests/Feature/AuditeeSelfAssessmentFlowTest.php
```

### 7.3 Reuse Layanan Eksisting (Tanpa Duplikasi)
- `AssessmentListService::getAdminIndexData()` digeneralisasi (misal menerima opsi scope `$forUser` / `canManage`) agar query statistik, filter, dan pengayaan `MstEval` dipakai bersama oleh Admin (`/admin/assessments`) dan Assessor (`/assessment/assignments`) tanpa duplikasi query.
- Partial `evaluation-directory.blade.php` dipakai bersama oleh `resources/views/admin/evaluations/index.blade.php` dan `resources/views/assessment/assignments/index.blade.php` agar tampilan *Assessment Evaluation Directory* identik dan konsisten.
- `UserOrganizationService::syncFromIds()` atau helper aditif baru `UserOrganizationService::attachOrganization(User $user, int $organizationId, ?User $assignedBy)` agar penambahan organisasi oleh Assessor tidak menghapus organisasi yang sudah dimiliki user.
- `AssessmentAccessService::canManage()` dan `AssessmentAccessService::assign()` untuk menjaga konsistensi akses `MstEval`.
- `AssessmentDataConverter` & `AssessmentRatingService` untuk konversi payload rating `N/P/L/F`.
- `CalculatedScoreService::updateCalculatedScores()` untuk rekalkulasi skor resmi setelah adopsi.
- `ActivityEvaluationService` diekstrak method helper per-activity upsert (tanpa `purgeActivityEvaluations`) agar logika sinkronisasi `TrsSummaryReport` dan `TrsSummaryActivity` dipakai ulang oleh `SelfAssessmentReviewService`.

---

## 8. Keamanan & Validasi Server-Side

1. **Anti-Tampering GAMO**: Pada `POST /assessment/{evalId}/self-assessment/save`, payload `activity_id` disaring dengan join ke `mst_activities → mst_practice → objective_id` dan diverifikasi berada dalam `trs_self_assessment_gamos` milik assignment tersebut. Activity di luar GAMO jatah Auditee ditolak (`403` / `422`) dan tidak pernah ditulis ke database.
2. **Isolasi Organisasi Assessor**: Pada halaman `/assessment/assignments`, endpoint `context` dan `store` memverifikasi bahwa `organization_id` termasuk dalam `user->assignedOrganizations()` (kecuali Admin) dan `MstEval` memenuhi `canManage()`.
3. **Proteksi Target User**: Validasi memastikan user yang di-assign bukan `admin`, berstatus `isActivated = true`, dan bukan `Pending Approval` (`requiresAdminApproval()` tidak menghalangi hanya karena belum punya organisasi jika profil aksesnya sudah ditetapkan Admin, tetapi menolak jika `access_profile` masih `null`).
4. **Proteksi Evidence**: Auditee tidak dapat mengubah atau menghapus `mst_evidence` yang `created_by !== auth()->id()`.
5. **Proteksi Status `finished`**: Seluruh endpoint tulis Self-Assessment dan Adopsi menolak permintaan jika `mst_eval.status === 'finished'` (`403`).

---

## 9. Skenario Uji (*Test Plan*)

| Kode | Skenario | Hasil yang Diharapkan |
|---|---|---|
| SA-01 | Assessor meng-assign User B (anggota Organisasi X) ke Assessment #84, GAMO `EDM01` & `APO12`; lalu mencoba meng-assign User C yang bukan anggota X | User B: assignment & 2 GAMO tersimpan. User C: ditolak (error `user_id`), organisasi C tidak berubah. Admin dapat meng-assign User C dan menautkannya ke X |
| SA-02 | Assessor mencoba meng-assign User ke Organisasi Y yang bukan akses Assessor tersebut | Ditolak (`403`) |
| SA-03 | Auditee membuka `/assessment` | Section **Assessment Ditugaskan** menampilkan Assessment yang di-assign dengan blok **Tugas Anda** (GAMO `EDM01`, `APO12`) dan tombol **Isi Self Assessment**; tidak ada tab Self Assessment terpisah |
| SA-04 | Auditee membuka `/assessment/{evalId}/self-assessment` | Hanya GAMO `EDM01` dan `APO12` yang tampil; GAMO lain dalam scope tidak muncul |
| SA-05 | Auditee mencoba mengirim payload `save` untuk `activity_id` milik GAMO `BAI01` (tidak di-assign) | Ditolak server; `trs_self_assessment_entries` & `trs_activityeval` tidak berubah |
| SA-06 | Auditee menyimpan Rating dan Evidence pada `EDM01` (payload Notes ikut terkirim) | Rating & Evidence tersimpan di `trs_self_assessment_entries`, Notes diabaikan (`null`); `trs_activityeval` dan skor resmi tetap tidak berubah |
| SA-07 | Auditee mencoba memanggil endpoint resmi `POST /assessment/{evalId}/save` | Tetap diblokir (`403`) oleh `assessments.input` + `Gate::before` |
| SA-08 | Assessor membuka Review & mengadopsi `EDM01` dari Self-Assessment Auditee | `trs_activityeval` untuk activity di `EDM01` terisi sesuai input Auditee, GAMO lain tidak terhapus, skor maturity/capability terhitung ulang |
| SA-09 | `MstEval` berstatus `finished`, Auditee mencoba simpan/submit Self-Assessment | Ditolak (`403`) |
| SA-10 | Dua Auditee ditugaskan pada GAMO `EDM01` yang sama, masing-masing mengisi rating berbeda | Assessor melihat kedua jawaban di kolom **Jawaban Auditee** pada Assessment Detail; `trs_activityeval` tidak berubah; tiap Auditee hanya memuat jawabannya sendiri |
| SA-11 | Auditee (read-only) membuka Assessment Detail resmi | Panel & kolom Jawaban Auditee tidak tampil |
