<?php

namespace Tests\Feature;

use App\Enums\UserAccessProfile;
use App\Enums\UserRole;
use App\Models\AssessmentConfirmation;
use App\Models\MstEval;
use App\Models\MstOrganization;
use App\Models\TrsActivityeval;
use App\Models\User;
use App\Support\Authorization\PermissionCatalog;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class AssessmentConfirmationFlowTest extends TestCase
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

        $this->createIsolatedSchema();
        $this->seedPermissionsAndCobitMasterData();
        $this->withoutVite();
    }

    public function test_confirmation_requires_finished_assessment_and_external_flow_reaches_final_confirmed_after_all_auditees_confirm(): void
    {
        $assessor = $this->makeUser('assessor@example.com', UserRole::User, UserAccessProfile::Assessor, [1]);
        $auditeeA = $this->makeUser('auditee.alpha@example.com', UserRole::User, UserAccessProfile::Viewer, [1]);
        $auditeeB = $this->makeUser('auditee.beta@example.com', UserRole::User, UserAccessProfile::Viewer, [1]);
        $evaluation = $this->makeEvaluation($assessor->id, 1, '2026', ['EDM01', 'APO12', 'BAI01']);

        // External assessment: Assessor rates directly without prior self-assessment entries.
        TrsActivityeval::create([
            'eval_id' => $evaluation->eval_id,
            'activity_id' => 101,
            'level_achieved' => 'F',
            'notes' => 'Catatan resmi 101',
        ]);
        TrsActivityeval::create([
            'eval_id' => $evaluation->eval_id,
            'activity_id' => 102,
            'level_achieved' => 'L',
            'notes' => 'Catatan resmi 102',
        ]);
        // Activity 103 in APO12 has no rating yet; Activity 201 is in unassigned BAI01.
        TrsActivityeval::create([
            'eval_id' => $evaluation->eval_id,
            'activity_id' => 201,
            'level_achieved' => 'P',
            'notes' => 'Catatan rahasia BAI01',
        ]);

        $this->actingAs($assessor);
        $this->post('/assessment/assignments', [
            'organization_id' => 1,
            'eval_id' => $evaluation->eval_id,
            'user_id' => $auditeeA->id,
            'objective_ids' => ['EDM01', 'APO12'],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->post('/assessment/assignments', [
            'organization_id' => 1,
            'eval_id' => $evaluation->eval_id,
            'user_id' => $auditeeB->id,
            'objective_ids' => ['EDM01'],
        ])->assertRedirect()->assertSessionHasNoErrors();

        // Confirmation cannot run before Assessor finishes the assessment.
        $this->actingAs($auditeeA)
            ->get('/assessment/'.$evaluation->encrypted_id.'/confirmation')
            ->assertOk()
            ->assertSee('Sesi konfirmasi belum dibuka.');

        $this->postJson('/assessment/'.$evaluation->encrypted_id.'/confirmation/confirm', [
            'activity_id' => 101,
        ])->assertForbidden();

        // Assessor finishes -> confirmation session opens automatically.
        $this->actingAs($assessor)
            ->postJson('/assessment/'.$evaluation->eval_id.'/finish')
            ->assertOk();

        $this->assertSame(MstEval::CONFIRMATION_AWAITING, $evaluation->fresh()->confirmation_status);

        // Assessment list surfaces the confirmation button and assigned GAMO view stays scoped.
        $this->actingAs($auditeeA)
            ->get('/assessment')
            ->assertOk()
            ->assertSee('Konfirmasi Penilaian')
            ->assertSee('Menunggu Konfirmasi');

        $confirmPage = $this->get('/assessment/'.$evaluation->encrypted_id.'/confirmation')
            ->assertOk()
            ->assertSee('MODE KONFIRMASI PENILAIAN')
            ->assertSee('EDM01')
            ->assertSee('APO12')
            ->assertSee('id="btn-confirm-all-activities"', false)
            ->assertDontSee('Managed Programs')
            ->assertDontSee('Maintain program standards')
            ->assertDontSee('Catatan rahasia BAI01')
            ->getContent();
        $this->assertStringNotContainsString('id="save-assessment"', $confirmPage);

        // Load endpoint returns Assessor ratings for assigned GAMOs only.
        $this->getJson('/assessment/'.$evaluation->encrypted_id.'/confirmation/load')
            ->assertOk()
            ->assertJsonPath('data.activityData.101.level_achieved', 'F')
            ->assertJsonPath('data.activityData.102.level_achieved', 'L')
            ->assertJsonMissingPath('data.activityData.201');

        // Unrated activity cannot be confirmed; unassigned activity is forbidden.
        $this->postJson('/assessment/'.$evaluation->encrypted_id.'/confirmation/confirm', [
            'activity_id' => 103,
        ])->assertStatus(422);

        $this->postJson('/assessment/'.$evaluation->encrypted_id.'/confirmation/confirm', [
            'activity_id' => 201,
        ])->assertForbidden();

        // Auditee A confirms 101 individually, then uses Confirm All for remaining rated activities.
        $this->postJson('/assessment/'.$evaluation->encrypted_id.'/confirmation/confirm', [
            'activity_id' => 101,
        ])->assertOk()
            ->assertJsonPath('data.summary.confirmed_count', 1)
            ->assertJsonPath('data.summary.confirmation_status', MstEval::CONFIRMATION_AWAITING);

        $this->assertDatabaseHas('trs_assessment_confirmations', [
            'eval_id' => $evaluation->eval_id,
            'user_id' => $auditeeA->id,
            'activity_id' => 101,
            'status' => AssessmentConfirmation::STATUS_CONFIRMED,
            'confirmed_level' => 'F',
        ]);

        $this->postJson('/assessment/'.$evaluation->encrypted_id.'/confirmation/confirm-all', [])
            ->assertOk()
            ->assertJsonPath('data.confirmed_count', 1)
            ->assertJsonPath('data.skipped_unrated_count', 1)
            ->assertJsonPath('data.summary.confirmed_count', 2);

        // Multi-auditee rule: Auditee B has not confirmed yet, so evaluation is NOT final_confirmed.
        $this->assertSame(MstEval::CONFIRMATION_AWAITING, $evaluation->fresh()->confirmation_status);
        $this->assertNull($evaluation->fresh()->final_confirmed_at);

        // Auditee B confirms all rated EDM01 activities -> evaluation becomes Final - Confirmed.
        $this->actingAs($auditeeB)
            ->postJson('/assessment/'.$evaluation->encrypted_id.'/confirmation/confirm-all', [])
            ->assertOk()
            ->assertJsonPath('data.confirmed_count', 2)
            ->assertJsonPath('data.skipped_unrated_count', 0)
            ->assertJsonPath('data.summary.is_final_confirmed', true)
            ->assertJsonPath('data.summary.confirmation_status', MstEval::CONFIRMATION_FINAL);

        $this->assertSame(MstEval::CONFIRMATION_FINAL, $evaluation->fresh()->confirmation_status);
        $this->assertNotNull($evaluation->fresh()->final_confirmed_at);

        // Final-confirmed assessments reject further auditee mutations and show Final - Confirmed in list.
        $this->postJson('/assessment/'.$evaluation->encrypted_id.'/confirmation/object', [
            'activity_id' => 101,
            'objection_note' => 'Terlambat keberatan',
        ])->assertForbidden();

        $this->get('/assessment')
            ->assertOk()
            ->assertSee('Final - Confirmed');
    }

    public function test_auditee_objection_triggers_needs_revision_and_unlock_refinish_only_invalidates_changed_or_objected_items(): void
    {
        $assessor = $this->makeUser('assessor@example.com', UserRole::User, UserAccessProfile::Assessor, [1]);
        $auditee = $this->makeUser('auditee@example.com', UserRole::User, UserAccessProfile::Viewer, [1]);
        $evaluation = $this->makeEvaluation($assessor->id, 1, '2026', ['EDM01']);

        $eval101 = TrsActivityeval::create([
            'eval_id' => $evaluation->eval_id,
            'activity_id' => 101,
            'level_achieved' => 'F',
            'notes' => 'Sesuai dokumen governance',
        ]);
        $eval102 = TrsActivityeval::create([
            'eval_id' => $evaluation->eval_id,
            'activity_id' => 102,
            'level_achieved' => 'P',
            'notes' => 'Perlu perbaikan bukti',
        ]);

        $this->actingAs($assessor)->post('/assessment/assignments', [
            'organization_id' => 1,
            'eval_id' => $evaluation->eval_id,
            'user_id' => $auditee->id,
            'objective_ids' => ['EDM01'],
        ])->assertRedirect();

        $this->actingAs($assessor)
            ->postJson('/assessment/'.$evaluation->eval_id.'/finish')
            ->assertOk();

        // Auditee confirms 101, and submits an objection with notes on 102.
        $this->actingAs($auditee)
            ->postJson('/assessment/'.$evaluation->encrypted_id.'/confirmation/confirm', [
                'activity_id' => 101,
            ])->assertOk();

        $this->postJson('/assessment/'.$evaluation->encrypted_id.'/confirmation/object', [
            'activity_id' => 102,
            'objection_note' => '   ',
        ])->assertStatus(422);

        $this->postJson('/assessment/'.$evaluation->encrypted_id.'/confirmation/object', [
            'activity_id' => 102,
            'objection_note' => 'Bukti audit log tahun berjalan sudah dilengkapi.',
        ])->assertOk()
            ->assertJsonPath('data.summary.objected_count', 1)
            ->assertJsonPath('data.summary.confirmation_status', MstEval::CONFIRMATION_NEEDS_REVISION);

        $this->assertSame(MstEval::CONFIRMATION_NEEDS_REVISION, $evaluation->fresh()->confirmation_status);

        // Assessor sees the objection status & note directly on the official assessment detail page.
        $this->actingAs($assessor)
            ->get('/assessment/'.$evaluation->encrypted_id)
            ->assertOk()
            ->assertSee('Ada Keberatan')
            ->assertSee('Bukti audit log tahun berjalan sudah dilengkapi.');

        // Assessor unlocks, updates 102 (keeping 101 untouched), then finishes again.
        $this->postJson('/assessment/'.$evaluation->eval_id.'/unlock')->assertOk();
        $eval102->level_achieved = 'L';
        $eval102->notes = 'Sudah direvisi menjadi Largely.';
        $eval102->save();

        $this->postJson('/assessment/'.$evaluation->eval_id.'/finish')->assertOk();

        // Unchanged 101 remains confirmed; previously objected 102 resets to pending for re-confirmation.
        $this->assertDatabaseHas('trs_assessment_confirmations', [
            'eval_id' => $evaluation->eval_id,
            'user_id' => $auditee->id,
            'activity_id' => 101,
            'status' => AssessmentConfirmation::STATUS_CONFIRMED,
        ]);
        $this->assertDatabaseHas('trs_assessment_confirmations', [
            'eval_id' => $evaluation->eval_id,
            'user_id' => $auditee->id,
            'activity_id' => 102,
            'status' => AssessmentConfirmation::STATUS_PENDING,
        ]);
        $this->assertSame(MstEval::CONFIRMATION_AWAITING, $evaluation->fresh()->confirmation_status);

        // If Assessor unlocks and modifies a confirmed item (101), only 101 invalidates to pending.
        $this->postJson('/assessment/'.$evaluation->eval_id.'/unlock')->assertOk();
        $eval101->level_achieved = 'L';
        $eval101->save();
        $this->postJson('/assessment/'.$evaluation->eval_id.'/finish')->assertOk();

        $this->assertDatabaseHas('trs_assessment_confirmations', [
            'eval_id' => $evaluation->eval_id,
            'user_id' => $auditee->id,
            'activity_id' => 101,
            'status' => AssessmentConfirmation::STATUS_PENDING,
        ]);

        // Auditee confirms all revised activities -> reaches Final - Confirmed.
        $this->actingAs($auditee)
            ->postJson('/assessment/'.$evaluation->encrypted_id.'/confirmation/confirm-all', [])
            ->assertOk()
            ->assertJsonPath('data.confirmed_count', 2)
            ->assertJsonPath('data.summary.is_final_confirmed', true);
    }

    public function test_self_assessment_then_confirmation_preserves_original_self_assessment_entries(): void
    {
        $assessor = $this->makeUser('assessor@example.com', UserRole::User, UserAccessProfile::Assessor, [1]);
        $auditee = $this->makeUser('auditee@example.com', UserRole::User, UserAccessProfile::Viewer, [1]);
        $evaluation = $this->makeEvaluation($assessor->id, 1, '2026', ['EDM01']);

        $this->actingAs($assessor)->post('/assessment/assignments', [
            'organization_id' => 1,
            'eval_id' => $evaluation->eval_id,
            'user_id' => $auditee->id,
            'objective_ids' => ['EDM01'],
        ])->assertRedirect();

        // Phase 1: Auditee fills Self-Assessment with P.
        $this->actingAs($auditee)->postJson('/assessment/'.$evaluation->encrypted_id.'/self-assessment/submit', [
            'assessmentData' => [
                'EDM01' => [2 => ['activities' => [101 => 1 / 3]]],
            ],
            'notes' => [
                101 => 'Isian awal self-assessment auditee',
            ],
        ])->assertOk();

        // Assessor saves official rating L and finishes.
        TrsActivityeval::create([
            'eval_id' => $evaluation->eval_id,
            'activity_id' => 101,
            'level_achieved' => 'L',
            'notes' => 'Hasil evaluasi final assessor',
        ]);
        TrsActivityeval::create([
            'eval_id' => $evaluation->eval_id,
            'activity_id' => 102,
            'level_achieved' => 'F',
        ]);

        $this->actingAs($assessor)->postJson('/assessment/'.$evaluation->eval_id.'/finish')->assertOk();

        // Phase 2: Auditee confirms Assessor's values without overwriting initial self-assessment entries.
        $this->actingAs($auditee)
            ->postJson('/assessment/'.$evaluation->encrypted_id.'/confirmation/confirm-all', [])
            ->assertOk()
            ->assertJsonPath('data.confirmed_count', 2)
            ->assertJsonPath('data.summary.is_final_confirmed', true);

        $this->assertDatabaseHas('trs_self_assessment_entries', [
            'eval_id' => $evaluation->eval_id,
            'user_id' => $auditee->id,
            'activity_id' => 101,
            'level_achieved' => 'P',
            'notes' => 'Isian awal self-assessment auditee',
        ]);
        $this->assertDatabaseHas('trs_assessment_confirmations', [
            'eval_id' => $evaluation->eval_id,
            'user_id' => $auditee->id,
            'activity_id' => 101,
            'status' => AssessmentConfirmation::STATUS_CONFIRMED,
            'confirmed_level' => 'L',
        ]);
    }

    private function createIsolatedSchema(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('jabatan')->default('Staff');
            $table->string('organisasi')->nullable();
            $table->unsignedBigInteger('organization_id')->nullable();
            $table->string('role')->default('user');
            $table->string('access_profile')->nullable();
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
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('organization_id');
            $table->boolean('is_primary')->default(true);
            $table->unsignedBigInteger('assigned_by')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'organization_id']);
        });

        Schema::create('mst_eval', function (Blueprint $table): void {
            $table->id('eval_id');
            $table->unsignedBigInteger('focus_area_id')->default(1);
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('organization_id')->nullable();
            $table->string('tahun')->default('2026');
            $table->string('status')->default('draft');
            $table->boolean('show_on_user_page')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('trs_scoping', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('eval_id');
            $table->string('nama_scope');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('trs_evaldetail', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('eval_id');
            $table->unsignedBigInteger('scoping_id');
            $table->string('domain_id');
            $table->timestamps();
        });

        Schema::create('mst_objective', function (Blueprint $table): void {
            $table->string('objective_id')->primary();
            $table->unsignedBigInteger('focus_area_id')->default(1);
            $table->string('objective');
            $table->text('objective_description')->nullable();
            $table->text('objective_purpose')->nullable();
        });

        Schema::create('mst_practice', function (Blueprint $table): void {
            $table->string('practice_id')->primary();
            $table->string('objective_id');
            $table->string('practice_name')->nullable();
            $table->text('practice_description')->nullable();
        });

        Schema::create('mst_activities', function (Blueprint $table): void {
            $table->id('activity_id');
            $table->string('practice_id');
            $table->text('description')->nullable();
            $table->integer('capability_lvl')->default(2);
        });

        Schema::create('mst_infoflowoutput', function (Blueprint $table): void {
            $table->id('output_id');
            $table->string('practice_id');
            $table->text('description')->nullable();
            $table->string('to')->nullable();
        });

        Schema::create('mst_evidence', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('eval_id')->nullable();
            $table->unsignedBigInteger('organization_id')->nullable();
            $table->string('judul_dokumen');
            $table->string('no_dokumen')->nullable();
            $table->integer('tahun_terbit')->nullable();
            $table->integer('tahun_kadaluarsa')->nullable();
            $table->string('tipe')->nullable();
            $table->string('pengesahan')->nullable();
            $table->string('pemilik_dokumen')->nullable();
            $table->string('klasifikasi')->nullable();
            $table->string('grup')->nullable();
            $table->text('link')->nullable();
            $table->string('ket_tipe')->nullable();
            $table->text('summary')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('trs_activityeval', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('eval_id');
            $table->unsignedBigInteger('activity_id');
            $table->enum('level_achieved', ['N', 'P', 'L', 'F'])->nullable();
            $table->text('evidence')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('trs_objective_score', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('eval_id');
            $table->string('objective_id');
            $table->double('level')->default(0);
            $table->timestamps();
        });

        Schema::create('trs_maturity_score', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('eval_id');
            $table->double('score')->default(0);
            $table->timestamps();
        });

        Schema::create('mst_targetcap', function (Blueprint $table): void {
            $table->id('target_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('organization_id')->nullable();
            $table->string('tahun')->nullable();
            $table->timestamps();
        });

        Schema::create('target_maturities', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('organization_id')->nullable();
            $table->string('tahun')->nullable();
            $table->double('target_maturity')->nullable();
            $table->timestamps();
        });

        (require database_path('migrations/2026_04_02_034817_create_permission_tables.php'))->up();
        (require database_path('migrations/2026_04_02_040200_create_access_assignments_table.php'))->up();
        (require database_path('migrations/2026_04_06_101500_create_access_profile_settings_tables.php'))->up();
        (require database_path('migrations/2026_12_04_000001_create_self_assessment_tables.php'))->up();
        (require database_path('migrations/2026_12_10_000001_create_assessment_confirmation_tables.php'))->up();
    }

    private function seedPermissionsAndCobitMasterData(): void
    {
        foreach (PermissionCatalog::all() as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        Role::findOrCreate(UserRole::User->value, 'web');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        MstOrganization::create(['organization_id' => 1, 'organization_name' => 'PT Alpha']);

        DB::table('mst_objective')->insert([
            ['objective_id' => 'EDM01', 'focus_area_id' => 1, 'objective' => 'Ensured Governance Framework'],
            ['objective_id' => 'APO12', 'focus_area_id' => 1, 'objective' => 'Managed Risk'],
            ['objective_id' => 'BAI01', 'focus_area_id' => 1, 'objective' => 'Managed Programs'],
        ]);

        DB::table('mst_practice')->insert([
            ['practice_id' => 'EDM01.01', 'objective_id' => 'EDM01', 'practice_name' => 'Evaluate Governance System'],
            ['practice_id' => 'APO12.01', 'objective_id' => 'APO12', 'practice_name' => 'Collect Data'],
            ['practice_id' => 'BAI01.01', 'objective_id' => 'BAI01', 'practice_name' => 'Maintain Standard'],
        ]);

        DB::table('mst_activities')->insert([
            ['activity_id' => 101, 'practice_id' => 'EDM01.01', 'description' => 'Review governance principles', 'capability_lvl' => 2],
            ['activity_id' => 102, 'practice_id' => 'EDM01.01', 'description' => 'Align governance decision making', 'capability_lvl' => 2],
            ['activity_id' => 103, 'practice_id' => 'APO12.01', 'description' => 'Collect risk data', 'capability_lvl' => 2],
            ['activity_id' => 201, 'practice_id' => 'BAI01.01', 'description' => 'Maintain program standards', 'capability_lvl' => 2],
        ]);
    }

    /**
     * @param  list<int>  $organizationIds
     */
    private function makeUser(string $email, UserRole $role, ?UserAccessProfile $profile, array $organizationIds): User
    {
        $user = User::create([
            'name' => ucfirst(strtok($email, '@')),
            'email' => $email,
            'password' => bcrypt('password'),
            'jabatan' => 'IT Staff',
            'role' => $role->value,
            'access_profile' => $profile?->value,
            'organization_id' => $organizationIds[0] ?? null,
            'isActivated' => true,
        ]);

        foreach ($organizationIds as $index => $orgId) {
            DB::table('trs_userorganization')->insert([
                'user_id' => $user->id,
                'organization_id' => $orgId,
                'is_primary' => $index === 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $user->assignRole(UserRole::User->value);
        $user->syncPermissions($profile?->defaultPermissions() ?? []);

        return $user->fresh(['organizations']);
    }

    /**
     * @param  list<string>  $objectiveIds
     */
    private function makeEvaluation(int $userId, int $organizationId, string $tahun, array $objectiveIds): MstEval
    {
        $evaluation = MstEval::create([
            'focus_area_id' => 1,
            'user_id' => $userId,
            'organization_id' => $organizationId,
            'tahun' => $tahun,
            'status' => 'draft',
            'show_on_user_page' => true,
        ]);

        $scopeId = DB::table('trs_scoping')->insertGetId([
            'eval_id' => $evaluation->eval_id,
            'nama_scope' => 'Scope Utama',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ($objectiveIds as $objectiveId) {
            DB::table('trs_evaldetail')->insert([
                'eval_id' => $evaluation->eval_id,
                'scoping_id' => $scopeId,
                'domain_id' => $objectiveId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $evaluation;
    }
}
