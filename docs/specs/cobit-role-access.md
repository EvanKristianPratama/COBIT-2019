# SPS — Akses Auditee Berbasis 33 Role COBIT 2019 (RACI-Driven)

| Atribut | Isi |
|---|---|
| Modul | `CobitRole` (baru) + perluasan `Assessment` & `Design Factor` |
| Status | v1.0 — draft implementasi |
| Acuan | COBIT 2019 Framework: Governance & Management Objectives (RACI per *management practice*), COBIT 2019 Design Guide (Design Factor 1–10), COBIT 2019 Introduction & Methodology (kelompok stakeholder internal) |

## 1. Latar belakang

Saat ini akses user hanya ditentukan oleh:

- `users.role` (`admin` / `user`)
- `users.access_profile` (`viewer` = Auditee, `df_editor`, `assessor`), lewat `UserAccessProfile` dan `PermissionCatalog`
- organisasi user (`trs_userorganization`), dipakai `AssessmentAccessService` untuk membatasi assessment per perusahaan
- `users.jabatan` (teks bebas), dipakai `JabatanDFMiddleware` untuk membatasi DF 1–10

Data COBIT sudah punya **33 role** (`mst_roles`) dan **RACI per practice** (`trs_practroles`: `practice_id`, `role_id`, `r_a`). Practice punya activity (`mst_activities.practice_id`). Data RACI ini belum dipakai untuk otorisasi.

## 2. Tujuan

1. Auditee diberi satu atau lebih dari 33 role COBIT.
2. Auditee hanya melihat **activity** dari practice yang memuat RACI role-nya.
3. Ada halaman khusus: **Role → GAMO → Practice (RACI) → Activity**.
4. Akses Design Factor ditentukan oleh role COBIT (lewat kelompok stakeholder COBIT), menggantikan teks `jabatan`.
5. Auditee read-only secara default: hanya hasil assessment perusahaannya, tanpa ubah data.
6. Halaman hasil auditee dibuka dengan **spiderweb nilai GAMO**, lalu turun ke **detail per activity**.

## 3. Aturan bisnis

| Kode | Aturan |
|---|---|
| BR-01 | Auditee hanya melihat assessment milik organisasi yang di-assign ke akunnya. Aturan ini sudah ada di `AssessmentAccessService` dan tidak diubah. |
| BR-02 | Auditee (`access_profile = viewer`) tidak pernah punya permission tulis maupun `assessments.view` (halaman Detail & Evidence), lewat `PermissionCatalog::readOnlyBlocked()` dan `Gate::before`. Halaman Detail menampilkan semua activity tanpa filter RACI, jadi auditee membuka detail lewat Hasil → Activity. |
| BR-03 | Satu user boleh punya banyak role COBIT (contoh: CIO yang juga CTO). |
| BR-04 | Activity terlihat oleh auditee jika practice induknya punya RACI `R`, `A`, `C`, atau `I` untuk salah satu role auditee. Nilai kosong atau `-` berarti tidak terlibat. |
| BR-05 | Auditee **tanpa** role COBIT tetap melihat spiderweb (nilai GAMO perusahaan). Daftar activity-nya kosong dengan pesan "Role COBIT belum di-assign". Prinsipnya *deny by default* di level activity. |
| BR-06 | Admin, Assessor, dan DF Editor tidak dibatasi RACI. Pembatasan RACI hanya untuk profil read-only (Auditee). |
| BR-07 | Akses DF = gabungan DF dari kelompok stakeholder semua role COBIT user (tabel §5). Admin selalu DF 1–10. Tanpa role COBIT, dipakai peta `jabatan` lama (kompatibilitas). |
| BR-08 | Saklar "Jabatan Validation" (`akses-df.toggle`) hanya untuk admin. Sebelumnya semua user DF bisa mematikan validasi, sehingga validasi bisa dilewati. |
| BR-09 | Hanya admin yang meng-assign role COBIT ke user (form Manage User). |

## 4. Model data

### 4.1 Tabel baru `trs_usercobitrole`

| Kolom | Tipe | Keterangan |
|---|---|---|
| `user_id` | FK `users.id` | cascade delete |
| `role_id` | FK `mst_roles.role_id` | cascade delete |
| `assigned_by` | FK `users.id` nullable | admin yang meng-assign |
| `created_at`, `updated_at` | timestamp | |
| PK | (`user_id`, `role_id`) | |

Penamaan mengikuti `trs_userorganization`.

### 4.2 Relasi

- `User::cobitRoles()` → `belongsToMany(MstRoles, 'trs_usercobitrole')`
- `MstRoles::practices()` → `belongsToMany(MstPractice, 'trs_practroles')->withPivot('r_a')` (kebalikan `MstPractice::roles()` yang sudah ada)

Rantai akses: `user → trs_usercobitrole → mst_roles → trs_practroles(r_a) → mst_practice → mst_activities`.

## 5. Role COBIT → kelompok stakeholder → Design Factor

Kelompok stakeholder internal diambil dari COBIT 2019 Introduction & Methodology. Nama kelompok sama persis dengan nilai `jabatan` lama di `JabatanDFMiddleware`, jadi peta DF lama dipakai ulang tanpa duplikasi.

| Kelompok (`CobitStakeholderGroup`) | DF | Role COBIT (`mst_roles.role_id`) |
|---|---|---|
| Board | 1–6 | 1 Board |
| Executive Management | 1–6 | 2 Executive Committee, 3 CEO, 4 CFO, 5 COO, 9 CDO, 10 I&T Governance Board, 21 Head HR |
| Business Managers | 1–6 | 14 Business Process Owners, 15 Portfolio Manager, 16 Steering Committee, 17 Program Manager, 18 Project Manager, 19 PMO, 22 Relationship Manager |
| IT Managers | 1–10 | 7 CIO, 8 CTO, 11 Architecture Board, 20 Data Management Function, 23 Head Architect, 24 Head Development, 25 Head IT Operations, 26 Head IT Administration, 27 Service Manager |
| Risk Management | 1–6 | 6 CRO, 12 Enterprise Risk Committee, 13 CISO, 28 Information Security Manager, 29 Business Continuity Manager, 30 Privacy Officer |
| Assurance Providers | 1–6 | 31 Legal Counsel, 32 Compliance, 33 Audit |

Alasan pembagian DF:

- DF1–DF4 (strategi, tujuan, risiko, isu I&T) adalah tahap 2 Design Guide dan butuh input bisnis.
- DF5–DF6 (ancaman, kepatuhan) juga butuh input bisnis.
- DF7–DF10 (peran TI, sourcing, metode implementasi TI, adopsi teknologi) bersifat teknis TI, jadi hanya untuk kelompok IT Managers.

Peta ini ada di satu tempat (`CobitStakeholderGroup`) dan bisa disesuaikan.

## 6. Kebutuhan fungsional

| Kode | Kebutuhan | Penerimaan |
|---|---|---|
| FR-01 | Admin memilih role COBIT (checkbox per kelompok stakeholder) di form tambah/ubah user. | Role tersimpan di `trs_usercobitrole` beserta `assigned_by`. |
| FR-02 | Halaman **Role COBIT** (`/cobit-roles`): daftar role di kiri. Di kanan: GAMO → practice (badge RACI) → activity (level kapabilitas). | Auditee hanya melihat role miliknya. Admin dan Assessor melihat 33 role. |
| FR-03 | Halaman **Hasil Assessment** (`/assessment/{evalId}/result`): radar (spiderweb) nilai GAMO per scope, lalu tabel GAMO (nilai, target, RACI user), lalu tombol detail activity. | Radar tampil pertama. GAMO tanpa RACI user tidak punya tombol detail. |
| FR-04 | Detail activity (`assessment.report-activity`, view dan PDF) memfilter activity sesuai BR-04 untuk auditee. | Auditee CFO tidak melihat activity practice yang tidak memuat RACI CFO. |
| FR-05 | Daftar assessment: tombol hasil mengarah ke FR-03. | Auditee masuk ke spiderweb lebih dulu. |
| FR-06 | Middleware DF memakai BR-07. Saklar validasi hanya untuk admin (BR-08). | User Board yang membuka DF7 dialihkan ke DF1 dengan peringatan. |
| FR-07 | Summary (view, JSON, PDF, detail PDF) dan GAMO Excel memakai filter BR-04 yang sama. Nilai capability tetap dihitung dari seluruh activity. | Bukti, catatan, dan baris activity di luar RACI tidak muncul. Nilai capability sama dengan yang dilihat Assessor. |

## 7. Arsitektur (per fitur)

```
app/Enums/CobitStakeholderGroup.php                  # role → kelompok → DF
app/Services/CobitRole/CobitRoleRaciService.php      # baca RACI: matriks role→GAMO→practice→activity
app/Services/CobitRole/CobitRoleAccessService.php    # per user: role, sync, activity yang boleh, DF yang boleh
app/Services/CobitRole/ActivityVisibility.php        # filter activity yang dipakai bersama (report, summary, Excel)
app/Services/Assessment/Report/AssessmentResultService.php  # view-model halaman hasil (radar + tabel GAMO)
app/Http/Controllers/CobitRole/CobitRoleMatrixController.php
app/Http/Controllers/Assessment/AssessmentResultController.php
app/Http/Middleware/JabatanDFMiddleware.php           # diubah: pakai CobitRoleAccessService
routes/web/cobit_role.php
resources/views/cobit_role/index.blade.php (+ partials/role-list, role-detail, practice-table)
resources/views/assessment/result/index.blade.php (+ partials/gamo-table)
resources/views/admin/users/partials/cobit-role-fields.blade.php
resources/views/components/page-hero.blade.php        # <x-page-hero> header biru yang dipakai ulang
resources/views/components/raci-badge.blade.php       # <x-raci-badge letter="A">
resources/views/components/report/radar-chart.blade.php
database/migrations/2026_11_30_000001_create_trs_usercobitrole_table.php
tests/Feature/CobitRoleAccessTest.php
```

Yang dipakai ulang (tidak diduplikasi):

- `AssessmentReportService::buildSingleAssessmentReport()` untuk nilai GAMO per scope
- `ActivityReportService::build()`, `AssessmentSummaryService::getSummary()`, `GamoExcelExport::build()`: semuanya menerima `ActivityVisibility` yang sama
- `AssessmentAccessService::canViewResult()` untuk izin organisasi
- layout `layouts.app` dan gaya `hero-card` / `card` yang sudah ada

## 8. Keamanan

- Semua halaman baru wajib lolos `canViewResult()` (BR-01) sebelum filter RACI.
- Filter RACI diterapkan di service (server-side), bukan disembunyikan di UI.
- Validasi `cobit_role_ids.*` wajib `exists:mst_roles,role_id`.
- Saklar validasi DF dikunci ke admin (BR-08).

## 9. Di luar cakupan v1 (fase berikut)

- Fitur membaca RACI langsung dari tabel `trs_practroles` di database (yang diisi lewat menu Practice / `PracticeController`). File `csv/trs_practroles.csv` di repo hanya contoh EDM01.01–EDM01.03; seeder dari CSV itu jangan dijalankan ulang di DB produksi karena `TrsPractRolesSeeder` melakukan `truncate()`.
- Pemisahan Reviewer/Approver (A) untuk Assessor (segregation of duties penilaian).

## 10. Skenario uji

| Kode | Skenario | Hasil |
|---|---|---|
| TC-01 | Auditee dengan role CFO membuka detail activity GAMO yang RACI-nya memuat CFO | Hanya activity practice ber-RACI CFO yang tampil |
| TC-02 | Auditee tanpa role COBIT membuka detail activity | Daftar kosong |
| TC-03 | Assessor membuka detail activity | Semua activity tampil |
| TC-04 | User role Board membuka DF7 | Dialihkan, akses ditolak |
| TC-05 | User role CIO membuka DF10 | Diizinkan |
| TC-06 | Non-admin memanggil `akses-df.toggle` | 403 |
| TC-07 | Auditee perusahaan A membuka hasil assessment perusahaan B | Ditolak (BR-01) |
| TC-08 | Auditee mengunduh GAMO Excel | Hanya baris activity ber-RACI. Baris Capability sama dengan versi lengkap. |
