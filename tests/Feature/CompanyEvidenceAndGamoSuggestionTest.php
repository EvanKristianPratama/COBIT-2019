<?php

namespace Tests\Feature;

use App\Enums\UserAccessProfile;
use App\Enums\UserRole;
use App\Models\MstEval;
use App\Models\MstEvidence;
use App\Models\MstEvidenceRef;
use App\Models\MstOrganization;
use App\Models\SelfAssessmentAssignment;
use App\Models\TrsEvalDetail;
use App\Models\TrsScoping;
use App\Models\User;
use App\Services\Assessment\Eval\ActivityEvaluationService;
use App\Services\Assessment\Evidence\EvidenceGamoSuggestionService;
use App\Support\Authorization\PermissionCatalog;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class CompanyEvidenceAndGamoSuggestionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null,
        ]);
        DB::purge('sqlite');

        $this->createSchema();
        $this->seedPermissionsAndCobitData();
        $this->withoutVite();
    }

    public function test_gamo_suggestion_engine_matches_indonesian_keywords_urls_refs_and_activities(): void
    {
        $service = app(EvidenceGamoSuggestionService::class);

        $incidentSuggestion = $service->suggest([
            'judul_dokumen' => 'SOP Penanganan Insiden Siber',
            'no_dokumen' => 'SOP-01',
            'summary' => 'Prosedur tiket dan penyelesaian insiden layanan TI',
        ], ['include_activities' => true]);

        $this->assertNotEmpty($incidentSuggestion['suggestions']);
        $this->assertSame('DSS02', $incidentSuggestion['suggestions'][0]['objective_id']);
        $this->assertContains('DSS', $incidentSuggestion['suggested_groups']);
        $this->assertNotEmpty($incidentSuggestion['suggestions'][0]['matched_references']);
        $this->assertNotEmpty($incidentSuggestion['suggestions'][0]['matched_activities']);
        $this->assertTrue($incidentSuggestion['suggestions'][0]['matched_activities'][0]['recommended']);

        // Detects explicit GAMO code inside SharePoint-style URL path
        $urlCodeSuggestion = $service->suggest([
            'judul_dokumen' => 'SOP Permintaan Aplikasi Baru',
            'link' => 'https://sharepoint.example/Data%20Dukung/APO12/Risk-Register-2026.pdf',
        ]);
        $this->assertSame('APO12', $urlCodeSuggestion['suggestions'][0]['objective_id']);

        // Generic unrelated text yields empty suggestions cleanly
        $emptySuggestion = $service->suggest(['judul_dokumen' => 'Lampiran 123']);
        $this->assertSame([], $emptySuggestion['suggestions']);
    }

    public function test_master_evidence_auto_opens_users_selected_active_company(): void
    {
        $multiOrgAssessor = $this->makeUser('multi@example.com', UserRole::User, UserAccessProfile::Assessor, [1, 2]);

        MstEvidence::create([
            'eval_id' => null,
            'organization_id' => 1,
            'created_by' => $multiOrgAssessor->id,
            'judul_dokumen' => 'Evidence Perusahaan 1',
        ]);
        MstEvidence::create([
            'eval_id' => null,
            'organization_id' => 2,
            'created_by' => $multiOrgAssessor->id,
            'judul_dokumen' => 'Evidence Perusahaan 2',
        ]);

        // Without query param, opens primary organization (1) automatically
        $this->actingAs($multiOrgAssessor)
            ->get(route('master-evidence.index'))
            ->assertOk()
            ->assertSee('Evidence Perusahaan 1')
            ->assertDontSee('Evidence Perusahaan 2')
            ->assertDontSee('Pilih company di atas untuk melihat atau menambahkan evidence.');

        // After selecting company 2 in navbar switcher (active_organization_id = 2), /master-evidence opens company 2 directly
        $this->withSession([
            'active_organization_id' => 2,
            'active_organization_ids' => [2],
        ])->actingAs($multiOrgAssessor)
            ->get(route('master-evidence.index'))
            ->assertOk()
            ->assertSee('Evidence Perusahaan 2')
            ->assertDontSee('Evidence Perusahaan 1')
            ->assertSee('id="quickCompanyEvidenceCard"', false);
    }

    public function test_auditee_can_add_suggest_and_manage_only_own_company_evidence(): void
    {
        $assessor = $this->makeUser('assessor@example.com', UserRole::User, UserAccessProfile::Assessor, [1]);
        $auditee = $this->makeUser('auditee@example.com', UserRole::User, UserAccessProfile::Viewer, [1]);
        $outsider = $this->makeUser('outsider@example.com', UserRole::User, UserAccessProfile::Viewer, [2]);

        $assessorEvidence = MstEvidence::create([
            'eval_id' => null,
            'organization_id' => 1,
            'created_by' => $assessor->id,
            'judul_dokumen' => 'Pedoman Assessor Company 1',
        ]);

        // Auditee views Evidence Company and sees inline form + Suggest endpoint
        $this->actingAs($auditee);
        $this->get(route('master-evidence.index', ['organization_id' => 1]))
            ->assertOk()
            ->assertSee('id="quickCompanyEvidenceCard"', false)
            ->assertSee('Pedoman Assessor Company 1')
            ->assertSee('Read-only');

        $suggestRes = $this->postJson(route('master-evidence.suggest-gamo'), [
            'organization_id' => 1,
            'judul_dokumen' => 'Risk Register TI 2026',
            'summary' => 'Daftar risiko teknologi informasi perusahaan',
        ])->assertOk();
        $this->assertSame('APO12', $suggestRes->json('data.suggestions.0.objective_id'));

        $refId = (int) MstEvidenceRef::where('objective_id', 'APO12')->value('id');
        $createRes = $this->postJson(route('master-evidence.store'), [
            'organization_id' => 1,
            'judul_dokumen' => 'Risk Register Auditee 2026',
            'grup' => 'APO',
            'reference_ids' => [$refId],
        ])->assertCreated()
            ->assertJsonPath('data.source_scope', 'company')
            ->assertJsonPath('data.reference_gamos.0', 'APO12');

        $ownId = (int) $createRes->json('data.id');
        $this->assertDatabaseHas('mst_evidence', [
            'id' => $ownId,
            'eval_id' => null,
            'organization_id' => 1,
            'created_by' => $auditee->id,
        ]);

        // Suggesting from an existing company row sends only organization_id + evidence_id
        $existingSuggestRes = $this->postJson(route('master-evidence.suggest-gamo'), [
            'organization_id' => 1,
            'evidence_id' => $ownId,
        ])->assertOk();
        $this->assertContains('APO12', collect($existingSuggestRes->json('data.suggestions'))->pluck('objective_id')->all());

        // Auditee can edit and delete their own company evidence
        $this->putJson(route('master-evidence.update', $ownId), [
            'organization_id' => 1,
            'judul_dokumen' => 'Risk Register Auditee 2026 Rev 1',
            'grup' => 'APO',
        ])->assertOk()->assertJsonPath('data.judul_dokumen', 'Risk Register Auditee 2026 Rev 1');

        // Auditee CANNOT edit or delete Assessor's company evidence
        $this->putJson(route('master-evidence.update', $assessorEvidence->id), [
            'organization_id' => 1,
            'judul_dokumen' => 'Diubah Auditee',
        ])->assertForbidden();

        $this->deleteJson(route('master-evidence.destroy', $assessorEvidence->id), [
            'organization_id' => 1,
            'confirmation' => 'Saya Yakin',
        ])->assertForbidden();

        // Auditee CANNOT post or suggest for Company 2
        $this->postJson(route('master-evidence.store'), [
            'organization_id' => 2,
            'judul_dokumen' => 'Cross Org',
        ])->assertForbidden();

        $this->postJson(route('master-evidence.suggest-gamo'), [
            'organization_id' => 2,
            'judul_dokumen' => 'Cross Org',
        ])->assertForbidden();

        // Auditee can delete their own company evidence
        $this->deleteJson(route('master-evidence.destroy', $ownId), [
            'organization_id' => 1,
            'confirmation' => 'Saya Yakin',
        ])->assertOk();
        $this->assertSoftDeleted('mst_evidence', ['id' => $ownId]);

        // Outsider from org 2 cannot touch org 1
        $this->actingAs($outsider)->get(route('master-evidence.index', ['organization_id' => 1]))->assertForbidden();
    }

    public function test_company_evidence_appears_in_pilih_evidence_and_suggest_is_scoped_per_role(): void
    {
        $assessor = $this->makeUser('assessor@example.com', UserRole::User, UserAccessProfile::Assessor, [1]);
        $auditee = $this->makeUser('auditee@example.com', UserRole::User, UserAccessProfile::Viewer, [1]);

        $evaluation = $this->makeEvaluation($assessor->id, 1, '2026', ['EDM01', 'APO12', 'DSS02']);

        $companyEvidenceOrg1 = MstEvidence::create([
            'eval_id' => null,
            'organization_id' => 1,
            'created_by' => $auditee->id,
            'judul_dokumen' => 'Risk Register Company 1',
            'grup' => 'APO',
        ]);

        MstEvidence::create([
            'eval_id' => null,
            'organization_id' => 2,
            'created_by' => $assessor->id,
            'judul_dokumen' => 'Rahasia Company 2',
        ]);

        // Assign ONLY APO12 to Auditee (not DSS02)
        $assignment = SelfAssessmentAssignment::create([
            'eval_id' => $evaluation->eval_id,
            'user_id' => $auditee->id,
            'assigned_by' => $assessor->id,
            'status' => SelfAssessmentAssignment::STATUS_ASSIGNED,
        ]);
        $assignment->gamos()->create(['objective_id' => 'APO12']);

        // Official assessment detail sees Company 1 master evidence but never Company 2
        $this->actingAs($assessor)
            ->get('/assessment/'.$evaluation->encrypted_id)
            ->assertOk()
            ->assertSee('Risk Register Company 1')
            ->assertDontSee('Rahasia Company 2')
            ->assertSee('id="suggestEvidenceModal"', false);

        // Self-assessment workspace sees Company 1 master evidence too
        $this->actingAs($auditee)
            ->get('/assessment/'.$evaluation->encrypted_id.'/self-assessment')
            ->assertOk()
            ->assertSee('Risk Register Company 1')
            ->assertDontSee('Rahasia Company 2')
            ->assertSee('id="suggestEvidenceModal"', false);

        // Auditee suggest-gamo returns activities ONLY for assigned APO12, and puts DSS02 in out_of_scope_hints
        $auditeeSuggest = $this->postJson('/assessment/'.$evaluation->encrypted_id.'/evidence/suggest-gamo', [
            'mode' => 'self_assessment',
            'judul_dokumen' => 'Risk Register dan Penanganan Insiden Siber',
            'summary' => 'Daftar risiko TI serta prosedur tiket insiden',
        ])->assertOk();

        $suggestedObjectiveIds = collect($auditeeSuggest->json('data.suggestions'))->pluck('objective_id')->all();
        $this->assertContains('APO12', $suggestedObjectiveIds);
        $this->assertNotContains('DSS02', $suggestedObjectiveIds);
        $this->assertContains('DSS02', collect($auditeeSuggest->json('data.out_of_scope_hints'))->pluck('objective_id')->all());

        // Saving evidence from self-assessment with save_as_company_master stores eval_id = null for company reuse
        $savedMasterRes = $this->postJson('/assessment/'.$evaluation->encrypted_id.'/self-assessment/evidence', [
            'judul_dokumen' => 'Kebijakan Risiko Lintas Tahun',
            'grup' => 'APO',
            'save_as_company_master' => true,
        ])->assertOk()->assertJsonPath('data.source_scope', 'company');

        $this->assertDatabaseHas('mst_evidence', [
            'id' => $savedMasterRes->json('data.id'),
            'eval_id' => null,
            'organization_id' => 1,
            'created_by' => $auditee->id,
        ]);

        // ActivityEvaluationService links summary activity to company master evidence ID cleanly
        app(ActivityEvaluationService::class)->upsertSingleActivity($evaluation, [
            'activity_id' => 201,
            'level_achieved' => 'L',
            'evidence' => 'Risk Register Company 1',
            'notes' => null,
        ]);

        $this->assertDatabaseHas('trs_summaryactivity', [
            'evidence_id' => $companyEvidenceOrg1->id,
            'miss_evidence' => null,
        ]);

        // Assessor suggest-gamo sees scoped GAMOs including DSS02
        $assessorSuggest = $this->actingAs($assessor)->postJson('/assessment/'.$evaluation->encrypted_id.'/evidence/suggest-gamo', [
            'judul_dokumen' => 'SOP Penanganan Insiden & Tiket Service Desk',
        ])->assertOk();
        $this->assertSame('DSS02', $assessorSuggest->json('data.suggestions.0.objective_id'));

        // Suggesting by existing evidence_id alone works without passing judul_dokumen
        $existingEvalSuggest = $this->actingAs($assessor)->postJson('/assessment/'.$evaluation->encrypted_id.'/evidence/suggest-gamo', [
            'evidence_id' => $companyEvidenceOrg1->id,
        ])->assertOk();
        $this->assertContains('APO12', collect($existingEvalSuggest->json('data.suggestions'))->pluck('objective_id')->all());
    }

    private function createSchema(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->nullable()->unique();
            $table->string('password')->nullable();
            $table->string('role')->default('user');
            $table->string('access_profile')->nullable();
            $table->unsignedBigInteger('organization_id')->nullable();
            $table->string('organisasi')->nullable();
            $table->string('jabatan')->nullable();
            $table->boolean('isActivated')->default(true);
            $table->timestamps();
        });
        Schema::create('mst_organization', function (Blueprint $table): void {
            $table->id('organization_id');
            $table->string('organization_name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('trs_userorganization', function (Blueprint $table): void {
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('organization_id');
            $table->boolean('is_primary')->default(true);
            $table->unsignedBigInteger('assigned_by')->nullable();
            $table->timestamps();
        });
        Schema::create('mst_eval', function (Blueprint $table): void {
            $table->id('eval_id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('organization_id')->nullable();
            $table->integer('focus_area_id')->default(1);
            $table->string('tahun')->default('2026');
            $table->string('status')->default('draft');
            $table->boolean('show_on_user_page')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('trs_scoping', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('eval_id');
            $table->string('nama_scope')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('mst_targetcap', function (Blueprint $table): void {
            $table->id('target_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('organization_id')->nullable();
            $table->string('tahun')->nullable();
            $table->timestamps();
        });
        Schema::create('mst_roles', function (Blueprint $table): void {
            $table->unsignedBigInteger('role_id')->primary();
            $table->string('role')->nullable();
            $table->text('description')->nullable();
        });
        Schema::create('trs_usercobitrole', function (Blueprint $table): void {
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('role_id');
            $table->unsignedBigInteger('assigned_by')->nullable();
            $table->timestamps();
        });
        Schema::create('trs_practroles', function (Blueprint $table): void {
            $table->string('practice_id');
            $table->unsignedBigInteger('role_id');
            $table->string('r_a')->nullable();
        });
        Schema::create('trs_evaldetail', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('eval_id');
            $table->unsignedBigInteger('scoping_id');
            $table->string('domain_id');
            $table->timestamps();
        });
        Schema::create('access_assignments', function (Blueprint $table): void {
            $table->id();
            $table->morphs('assignable');
            $table->unsignedBigInteger('user_id');
            $table->string('access_profile');
            $table->unsignedBigInteger('assigned_by')->nullable();
            $table->timestamps();
        });
        Schema::create('mst_focusarea', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->string('version')->default('2019');
        });
        Schema::create('mst_objective', function (Blueprint $table): void {
            $table->string('objective_id')->primary();
            $table->integer('focus_area_id')->default(1);
            $table->string('objective');
            $table->text('objective_description')->nullable();
            $table->text('objective_purpose')->nullable();
        });
        Schema::create('mst_practice', function (Blueprint $table): void {
            $table->string('practice_id')->primary();
            $table->string('objective_id');
            $table->integer('focus_area_id')->default(1);
            $table->string('practice_name');
        });
        Schema::create('mst_practicemetr', function (Blueprint $table): void {
            $table->id();
            $table->string('practice_id');
            $table->text('description');
        });
        Schema::create('mst_activities', function (Blueprint $table): void {
            $table->unsignedBigInteger('activity_id')->primary();
            $table->string('practice_id');
            $table->text('description');
            $table->integer('capability_lvl')->default(2);
        });
        Schema::create('mst_infoflowoutput', function (Blueprint $table): void {
            $table->id('output_id');
            $table->string('practice_id');
            $table->text('description');
            $table->text('to')->nullable();
        });
        Schema::create('mst_policy', function (Blueprint $table): void {
            $table->id('policy_id');
            $table->string('objective_id');
            $table->text('policy');
            $table->text('description')->nullable();
        });
        Schema::create('mst_SIA', function (Blueprint $table): void {
            $table->id('sia_id');
            $table->string('objective_id');
            $table->text('description');
        });
        Schema::create('mst_evidence', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('eval_id')->nullable();
            $table->unsignedBigInteger('organization_id')->nullable();
            foreach (['no_dokumen', 'tahun_terbit', 'tahun_kadaluarsa', 'tipe', 'pengesahan', 'pemilik_dokumen', 'klasifikasi', 'grup', 'link', 'ket_tipe', 'summary'] as $field) {
                $table->text($field)->nullable();
            }
            $table->string('judul_dokumen');
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('mst_evidence_ref', function (Blueprint $table): void {
            $table->id();
            $table->integer('focus_area_id');
            $table->string('objective_id');
            $table->string('nama_dokumen');
            $table->text('keterangan')->nullable();
            $table->text('referensi_sumber')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('trs_ref_evidence', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('evidence_id')->constrained('mst_evidence');
            $table->foreignId('evidence_ref_id')->constrained('mst_evidence_ref');
            $table->timestamps();
        });
        Schema::create('trs_activityeval', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('eval_id');
            $table->unsignedBigInteger('activity_id');
            $table->string('level_achieved')->nullable();
            $table->text('evidence')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('trs_summaryreport', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('eval_id');
            $table->string('objective_id');
            $table->text('kesimpulan')->nullable();
            $table->text('rekomendasi')->nullable();
            $table->timestamps();
        });
        Schema::create('trs_summaryactivity', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('summary_id');
            $table->unsignedBigInteger('activityeval_id');
            $table->unsignedBigInteger('evidence_id')->nullable();
            $table->string('miss_evidence')->nullable();
            $table->timestamps();
        });

        (require database_path('migrations/2026_04_02_034817_create_permission_tables.php'))->up();
        (require database_path('migrations/2026_04_06_101500_create_access_profile_settings_tables.php'))->up();
        (require database_path('migrations/2026_12_04_000001_create_self_assessment_tables.php'))->up();
    }

    private function seedPermissionsAndCobitData(): void
    {
        foreach (PermissionCatalog::all() as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        foreach (UserRole::values() as $role) {
            Role::findOrCreate($role, 'web');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        MstOrganization::create(['organization_id' => 1, 'organization_name' => 'PT Angkasa Pura Indonesia']);
        MstOrganization::create(['organization_id' => 2, 'organization_name' => 'PT Lainnya']);
        DB::table('mst_focusarea')->insert(['id' => 1, 'name' => 'Core Model', 'version' => '2019']);

        DB::table('mst_objective')->insert([
            ['objective_id' => 'EDM01', 'focus_area_id' => 1, 'objective' => 'Ensured Governance Framework Setting and Maintenance'],
            ['objective_id' => 'APO12', 'focus_area_id' => 1, 'objective' => 'Managed Risk'],
            ['objective_id' => 'DSS02', 'focus_area_id' => 1, 'objective' => 'Managed Service Requests and Incidents'],
        ]);
        DB::table('mst_practice')->insert([
            ['practice_id' => 'EDM01.01', 'objective_id' => 'EDM01', 'focus_area_id' => 1, 'practice_name' => 'Evaluate the governance system'],
            ['practice_id' => 'APO12.01', 'objective_id' => 'APO12', 'focus_area_id' => 1, 'practice_name' => 'Collect risk data'],
            ['practice_id' => 'DSS02.02', 'objective_id' => 'DSS02', 'focus_area_id' => 1, 'practice_name' => 'Record, classify and prioritize requests and incidents'],
        ]);
        DB::table('mst_activities')->insert([
            ['activity_id' => 101, 'practice_id' => 'EDM01.01', 'description' => 'Analyze governance framework principles', 'capability_lvl' => 2],
            ['activity_id' => 201, 'practice_id' => 'APO12.01', 'description' => 'Record significant I&T risk register data', 'capability_lvl' => 2],
            ['activity_id' => 301, 'practice_id' => 'DSS02.02', 'description' => 'Log all service requests and incident tickets', 'capability_lvl' => 2],
        ]);
        MstEvidenceRef::create([
            'focus_area_id' => 1,
            'objective_id' => 'APO12',
            'nama_dokumen' => 'Daftar Risiko TI',
            'keterangan' => 'Risiko, dampak, dan pemilik risiko TI.',
            'is_active' => true,
        ]);
        MstEvidenceRef::create([
            'focus_area_id' => 1,
            'objective_id' => 'DSS02',
            'nama_dokumen' => 'Prosedur Penanganan Permintaan dan Insiden TI',
            'keterangan' => 'Cara mencatat, mengelompokkan, dan menutup tiket insiden.',
            'is_active' => true,
        ]);
    }

    private function makeUser(string $email, UserRole $role, ?UserAccessProfile $profile, array $orgIds): User
    {
        $user = User::create([
            'name' => explode('@', $email)[0],
            'email' => $email,
            'password' => 'secret',
            'role' => $role->value,
            'access_profile' => $profile?->value,
            'organization_id' => $orgIds[0] ?? null,
        ]);
        $user->forceFill(['isActivated' => true])->save();
        foreach ($orgIds as $idx => $orgId) {
            DB::table('trs_userorganization')->insert([
                'user_id' => $user->id,
                'organization_id' => $orgId,
                'is_primary' => $idx === 0,
            ]);
        }
        $user->assignRole($role->value);
        if ($profile) {
            $user->syncPermissions($profile->defaultPermissions());
        }

        return $user;
    }

    private function makeEvaluation(int $ownerId, int $orgId, string $year, array $gamos): MstEval
    {
        $evaluation = MstEval::create([
            'user_id' => $ownerId,
            'organization_id' => $orgId,
            'focus_area_id' => 1,
            'tahun' => $year,
            'status' => 'draft',
        ]);
        $scope = TrsScoping::create(['eval_id' => $evaluation->eval_id, 'nama_scope' => 'Scope Utama']);
        foreach ($gamos as $gamo) {
            TrsEvalDetail::create([
                'eval_id' => $evaluation->eval_id,
                'scoping_id' => $scope->id,
                'domain_id' => $gamo,
            ]);
        }

        return $evaluation;
    }
}
