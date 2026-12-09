<?php

namespace Tests\Feature;

use App\Enums\UserAccessProfile;
use App\Models\MstAccessProfile;
use App\Models\MstEval;
use App\Models\MstOrganization;
use App\Models\User;
use App\Services\Assessment\Access\AssessmentAccessService;
use App\Services\Assessment\Eval\AssessmentManagementService;
use App\Services\Assessment\Eval\AssessmentDuplicationService;
use App\Services\Assessment\Eval\EvaluationReadService;
use App\Services\Auth\AccessProfilePermissionService;
use App\Support\Authorization\PermissionCatalog;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Fluent;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class AuditeeAssessmentAccessTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Use an isolated database; never run these checks against the configured application DB.
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'database.connections.sqlite.url' => null]);
        DB::purge('sqlite');

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('role')->nullable();
            $table->string('access_profile')->nullable();
            $table->unsignedBigInteger('organization_id')->nullable();
            $table->boolean('isActivated')->default(true);
            $table->timestamps();
        });
        Schema::create('mst_organization', function (Blueprint $table): void {
            $table->id('organization_id');
            $table->string('organization_name');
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
            $table->string('tahun')->default('2026');
            $table->string('status')->default('draft');
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('access_assignments', function (Blueprint $table): void {
            $table->id();
            $table->morphs('assignable');
            $table->unsignedBigInteger('user_id');
            $table->string('access_profile');
            $table->unsignedBigInteger('assigned_by')->nullable();
            $table->timestamps();
        });

        Schema::create('mst_roles', function (Blueprint $table): void {
            $table->unsignedBigInteger('role_id')->primary();
            $table->string('role')->nullable();
            $table->text('description')->nullable();
        });

        (require database_path('migrations/2026_04_02_034817_create_permission_tables.php'))->up();
        (require database_path('migrations/2026_04_06_101500_create_access_profile_settings_tables.php'))->up();
        (require database_path('migrations/2026_11_30_000001_create_trs_usercobitrole_table.php'))->up();
        foreach (PermissionCatalog::all() as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        foreach (\App\Enums\UserRole::values() as $role) {
            Role::findOrCreate($role, 'web');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->withoutVite();
    }

    public function test_auditee_default_permissions_allow_readonly_assessment_detail_and_results(): void
    {
        $user = $this->user();

        $this->assertTrue($user->can(PermissionCatalog::CobitView));
        $this->assertTrue($user->can(PermissionCatalog::AssessmentsResultView));
        $this->assertTrue($user->can(PermissionCatalog::AssessmentsView));
        $this->assertFalse($user->can(PermissionCatalog::DesignFactorsView));
        $this->assertFalse($user->can(PermissionCatalog::DesignFactorsInput));
        $this->assertFalse($user->can(PermissionCatalog::AssessmentsInput));
        $this->assertFalse($user->can(PermissionCatalog::SpreadsheetUse));
        $this->assertFalse($user->can(PermissionCatalog::UsersManage));
        $this->assertFalse($user->can(PermissionCatalog::RolesManage));
    }

    public function test_auditee_cannot_write_even_with_an_older_direct_or_role_grant(): void
    {
        $user = $this->user();
        $user->givePermissionTo([
            PermissionCatalog::AssessmentsInput,
            PermissionCatalog::DesignFactorsInput,
            PermissionCatalog::UsersManage,
            PermissionCatalog::RolesManage,
        ]);
        $role = Role::findOrCreate('user', 'web');
        $role->givePermissionTo([
            PermissionCatalog::AssessmentsInput,
            PermissionCatalog::DesignFactorsInput,
        ]);
        $user->assignRole($role);

        $this->assertFalse($user->can(PermissionCatalog::AssessmentsInput));
        $this->assertFalse($user->can(PermissionCatalog::DesignFactorsInput));
        $this->assertFalse($user->can(PermissionCatalog::UsersManage));
        $this->assertFalse($user->can(PermissionCatalog::RolesManage));

        $this->actingAs($user);
        foreach ([
            ['post', '/assessment/create'],
            ['post', '/assessment/1/duplicate'],
            ['post', '/assessment/1/update-scope'],
            ['delete', '/assessment/delete-scope'],
            ['post', '/assessment/1/save'],
            ['delete', '/assessment/1'],
            ['post', '/assessment/1/finish'],
            ['post', '/assessment/1/unlock'],
            ['post', '/assessment/1/evidence'],
            ['put', '/assessment/evidence/1'],
            ['post', '/assessment/1/summary/save-note'],
            ['post', '/assessment/target-maturity'],
            ['delete', '/assessment/target-maturity/1'],
            ['post', '/objectives/cobit4/create'],
            ['post', '/objectives/cobit4/save'],
            ['post', '/objectives/cobit4/reset'],
            ['delete', '/objectives/cobit4/PO1'],
            ['post', '/design_factor/cobit5/scope/save'],
            ['post', '/design_factor/cobit5/scope/reset'],
            ['post', '/assessment/join'],
            ['post', '/assessment/request'],
            ['get', '/akses-df/toggle'],
            ['get', '/clear-semua'],
            ['get', '/spreadsheet'],
        ] as [$method, $url]) {
            $this->json($method, $url, [])->assertForbidden();
        }

        $readOnlyViewer = $this->user([], [
            PermissionCatalog::CobitView,
            PermissionCatalog::AssessmentsResultView,
            PermissionCatalog::AssessmentsView,
        ]);
        $this->actingAs($readOnlyViewer);
        foreach ([
            ['post', '/master-evidence'],
            ['post', '/master-evidence/suggest-gamo'],
            ['put', '/master-evidence/1'],
            ['delete', '/master-evidence/1'],
        ] as [$method, $url]) {
            $this->json($method, $url, [])->assertForbidden();
        }
    }

    public function test_pending_auditee_is_not_granted_assessment_access(): void
    {
        $user = $this->user(['organization_id' => null]);
        $this->assertFalse($user->can(PermissionCatalog::CobitView));
        $this->assertFalse($user->can(PermissionCatalog::AssessmentsResultView));
        $this->assertFalse($user->can(PermissionCatalog::AssessmentsView));
        $this->actingAs($user)->getJson('/assessment/1/load')->assertForbidden();
        $this->actingAs($user)->getJson('/assessment/1/score')->assertForbidden();
    }

    public function test_admin_and_assessor_keep_their_existing_input_permissions(): void
    {
        foreach ([['role' => 'admin'], ['access_profile' => 'assessor']] as $attributes) {
            $user = $this->user($attributes);
            $user->givePermissionTo([PermissionCatalog::AssessmentsView, PermissionCatalog::AssessmentsInput]);
            $this->assertTrue($user->can(PermissionCatalog::AssessmentsView));
            $this->assertTrue($user->can(PermissionCatalog::AssessmentsInput));
        }
    }

    public function test_duplicate_requires_access_and_a_valid_year(): void
    {
        $assessor = $this->user(['access_profile' => 'assessor']);
        $assessor->givePermissionTo([PermissionCatalog::AssessmentsView, PermissionCatalog::AssessmentsInput]);
        $source = MstEval::create(['user_id' => $assessor->id, 'organization_id' => 1, 'tahun' => 2025]);
        $other = MstEval::create(['user_id' => $this->user(['organization_id' => 2])->id, 'organization_id' => 2]);
        $this->actingAs($assessor)->post('/assessment/'.$other->eval_id.'/duplicate', ['tahun' => 2026])->assertNotFound();
        $this->post('/assessment/'.$source->eval_id.'/duplicate', ['tahun' => 2100])->assertSessionHasErrors('tahun');

        $copy = MstEval::create(['user_id' => $assessor->id, 'organization_id' => 1, 'tahun' => 2026]);
        $this->mock(AssessmentDuplicationService::class)->shouldReceive('duplicate')->once()->andReturn($copy);
        $this->post('/assessment/'.$source->eval_id.'/duplicate', ['tahun' => 2026])
            ->assertRedirect()->assertSessionHas('success');
    }

    public function test_company_assigned_auditee_can_view_full_readonly_detail_and_evidence_without_mutation_buttons(): void
    {
        $auditee = $this->user();
        $evaluation = MstEval::create(['user_id' => $this->user(['access_profile' => 'assessor'])->id, 'organization_id' => 1, 'status' => 'draft', 'tahun' => '2026']);
        $otherCompanyEval = MstEval::create(['user_id' => $this->user(['organization_id' => 2])->id, 'organization_id' => 2, 'status' => 'draft', 'tahun' => '2026']);
        $access = app(AssessmentAccessService::class);

        $this->assertTrue($auditee->can(PermissionCatalog::AssessmentsView));
        $this->assertTrue($access->canView($auditee, $evaluation));
        $this->assertFalse($access->canManage($auditee, $evaluation));
        $this->assertFalse($access->canView($auditee, $otherCompanyEval));

        $this->mock(EvaluationReadService::class)->shouldReceive('getEvaluationById')
            ->andReturnUsing(fn ($id) => (int) $id === $evaluation->eval_id ? $evaluation : $otherCompanyEval);
        $management = $this->mock(AssessmentManagementService::class);
        $management->shouldReceive('loadAssessment')->once()->andReturn(['notes' => ['1' => 'Auditor note']]);
        $management->shouldReceive('buildShowData')->once()->andReturn([...$this->detailData(), 'evaluation' => $evaluation]);

        $this->actingAs($auditee);
        $this->getJson('/assessment/'.$evaluation->eval_id.'/load')
            ->assertOk()
            ->assertJsonPath('data.canManageAssessment', false)
            ->assertJsonPath('data.notes.1', 'Auditor note');
        $this->getJson('/assessment/'.$otherCompanyEval->eval_id.'/load')->assertForbidden();

        $this->useMinimalLayout();
        $detailHtml = $this->get('/assessment/'.$evaluation->eval_id)
            ->assertOk()
            ->assertSee('Mode baca saja.')
            ->assertSee('Test governance')
            ->assertSee('Test activity')
            ->assertSee('Export Excel')
            ->getContent();
        $this->assertStringNotContainsString('id="save-assessment"', $detailHtml);
        $this->assertStringNotContainsString('id="btn-finish-assessment"', $detailHtml);
        $this->assertStringNotContainsString('id="btn-unlock-assessment"', $detailHtml);
        $this->assertStringNotContainsString('id="editScopeModal"', $detailHtml);
        $this->assertStringNotContainsString('id="evidenceModal"', $detailHtml);

        $detailDom = new \DOMDocument();
        @$detailDom->loadHTML($detailHtml);
        $detailXpath = new \DOMXPath($detailDom);
        $this->assertSame(0, $detailXpath->query('//button[contains(@class, "evidence-modal-trigger")]')->length);
        $this->assertSame(0, $detailXpath->query('//select[not(@disabled)] | //textarea[not(@disabled)]')->length);

        if (! Schema::hasTable('mst_evidence')) {
            Schema::create('mst_evidence', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('eval_id')->nullable();
                $table->unsignedBigInteger('organization_id');
                $table->string('judul_dokumen');
                foreach (['no_dokumen', 'tahun_terbit', 'tahun_kadaluarsa', 'tipe', 'pengesahan', 'pemilik_dokumen', 'klasifikasi', 'grup', 'link', 'ket_tipe', 'summary'] as $field) {
                    $table->text($field)->nullable();
                }
                $table->timestamps();
                $table->softDeletes();
            });
        }
        DB::table('mst_evidence')->insert([
            'eval_id' => $evaluation->eval_id,
            'organization_id' => 1,
            'judul_dokumen' => 'Dokumen Kebijakan TI',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $evidenceHtml = $this->get('/assessment/'.$evaluation->eval_id.'/evidence')
            ->assertOk()
            ->assertSee('List of Evidence')
            ->assertSee('Dokumen Kebijakan TI')
            ->getContent();
        $this->assertStringNotContainsString('id="btn-add-new"', $evidenceHtml);
        $this->assertStringNotContainsString('id="btn-import-prev"', $evidenceHtml);
        $this->assertStringNotContainsString('id="addEvidenceModal"', $evidenceHtml);
        $this->assertStringNotContainsString('id="importEvidenceModal"', $evidenceHtml);
    }

    public function test_manage_akses_ui_enables_detail_view_checkbox_by_default_while_keeping_write_permissions_disabled_for_auditee(): void
    {
        $admin = $this->user(['role' => 'admin', 'access_profile' => null]);
        $adminRole = Role::findOrCreate('admin', 'web');
        $admin->assignRole($adminRole);

        $this->actingAs($admin);
        $this->useMinimalLayout();
        $html = $this->get(route('admin.access.index'))
            ->assertOk()
            ->getContent();

        $dom = new \DOMDocument();
        @$dom->loadHTML($html);
        $xpath = new \DOMXPath($dom);

        $detailCheckbox = $xpath->query('//*[@id="profile-viewer-assessments-view"]')->item(0);
        $this->assertNotNull($detailCheckbox);
        $this->assertTrue($detailCheckbox->hasAttribute('checked'));
        $this->assertFalse($detailCheckbox->hasAttribute('disabled'));

        foreach (['profile-viewer-assessments-input', 'profile-viewer-design-factors-input'] as $blockedId) {
            $blockedCheckbox = $xpath->query('//*[@id="'.$blockedId.'"]')->item(0);
            $this->assertNotNull($blockedCheckbox, "Expected checkbox {$blockedId} to exist");
            $this->assertTrue($blockedCheckbox->hasAttribute('disabled'), "Expected checkbox {$blockedId} to remain disabled");
        }
    }

    public function test_auditee_receives_unfiltered_activity_report_summary_and_gamo_excel_without_raci_scoping(): void
    {
        $this->ensureFullReportTables();
        DB::connection('sqlite')->getPdo()->sqliteCreateFunction('FIELD', static function ($needle, ...$haystack): int {
            $index = array_search($needle, $haystack, false);

            return $index === false ? 0 : ($index + 1);
        });

        $assessor = $this->user(['role' => 'user', 'access_profile' => 'assessor', 'organization_id' => 1]);
        $auditee = $this->user(['organization_id' => 1]);

        DB::table('mst_roles')->insertOrIgnore(['role_id' => 1, 'role' => 'Board', 'description' => 'Board']);
        DB::table('trs_usercobitrole')->insert([
            'user_id' => $auditee->id,
            'role_id' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $evaluation = MstEval::create([
            'user_id' => $assessor->id,
            'organization_id' => 1,
            'tahun' => '2026',
            'status' => 'finished',
        ]);
        $scopeId = DB::table('trs_scoping')->insertGetId([
            'eval_id' => $evaluation->eval_id,
            'nama_scope' => 'Scope Utama',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('trs_evaldetail')->insert([
            'eval_id' => $evaluation->eval_id,
            'scoping_id' => $scopeId,
            'domain_id' => 'EDM01',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('mst_focusarea')->insertOrIgnore(['id' => 1, 'name' => 'Core Model', 'version' => '2019']);
        DB::table('mst_objective')->insertOrIgnore([
            'objective_id' => 'EDM01',
            'focus_area_id' => 1,
            'objective' => 'Ensured Governance Framework Setting and Maintenance',
        ]);
        DB::table('trs_domain')->insertOrIgnore([
            'focus_area_id' => 1,
            'area' => 'EDM',
            'objective_id' => 'EDM01',
            'domain' => 'Governance',
        ]);
        DB::table('mst_practice')->insertOrIgnore([
            ['practice_id' => 'EDM01.01', 'objective_id' => 'EDM01', 'practice_name' => 'Evaluate governance system'],
            ['practice_id' => 'EDM01.02', 'objective_id' => 'EDM01', 'practice_name' => 'Direct governance system'],
        ]);
        DB::table('mst_activities')->insertOrIgnore([
            ['activity_id' => 901, 'practice_id' => 'EDM01.01', 'description' => 'Activity pertama tanpa filter', 'capability_lvl' => 2],
            ['activity_id' => 902, 'practice_id' => 'EDM01.02', 'description' => 'Activity kedua tetap tampil', 'capability_lvl' => 3],
        ]);
        $evalAct1 = DB::table('trs_activityeval')->insertGetId([
            'eval_id' => $evaluation->eval_id,
            'activity_id' => 901,
            'level_achieved' => 'F',
            'evidence' => 'SK Tata Kelola',
            'notes' => 'Catatan lengkap satu',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $evalAct2 = DB::table('trs_activityeval')->insertGetId([
            'eval_id' => $evaluation->eval_id,
            'activity_id' => 902,
            'level_achieved' => 'L',
            'evidence' => 'Notulen Rapat',
            'notes' => 'Catatan lengkap dua',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $summaryId = DB::table('trs_summaryreport')->insertGetId([
            'eval_id' => $evaluation->eval_id,
            'objective_id' => 'EDM01',
            'kesimpulan' => 'Ringkasan penuh untuk auditee',
            'rekomendasi' => 'Rekomendasi penuh untuk auditee',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('trs_summaryactivity')->insert([
            ['summary_id' => $summaryId, 'activityeval_id' => $evalAct1, 'created_at' => now(), 'updated_at' => now()],
            ['summary_id' => $summaryId, 'activityeval_id' => $evalAct2, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->actingAs($auditee);
        $this->useMinimalLayout();

        $activityHtml = $this->get('/assessment/'.$evaluation->eval_id.'/report-activity/EDM01?scope_id='.$scopeId)
            ->assertOk()
            ->assertSee('Activity pertama tanpa filter')
            ->assertSee('Activity kedua tetap tampil')
            ->assertSee('Catatan lengkap satu')
            ->assertSee('Catatan lengkap dua')
            ->getContent();
        $this->assertStringNotContainsString('raci-scope-notice', $activityHtml);

        $summaryHtml = $this->get('/assessment/'.$evaluation->eval_id.'/summary/EDM01')
            ->assertOk()
            ->assertSee('Ringkasan penuh untuk auditee')
            ->assertSee('Rekomendasi penuh untuk auditee')
            ->assertSee('Activity pertama tanpa filter')
            ->assertSee('Activity kedua tetap tampil')
            ->getContent();
        $this->assertStringNotContainsString('raci-scope-notice', $summaryHtml);
        $this->assertStringNotContainsString('summary-save-btn', $summaryHtml);

        $this->getJson('/assessment/'.$evaluation->eval_id.'/summary-json/EDM01')
            ->assertOk();

        $excelResponse = $this->get('/assessment/'.$evaluation->eval_id.'/gamo/excel?scope_id='.$scopeId)
            ->assertOk();
        $tmpPath = tempnam(sys_get_temp_dir(), 'auditee-full-gamo-');
        try {
            file_put_contents($tmpPath, $excelResponse->streamedContent());
            $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($tmpPath);
            $sheet = $spreadsheet->getSheetByName('EDM01');
            $this->assertNotNull($sheet);
            $sheetText = collect($sheet->toArray())->flatten()->implode(' ');
            $this->assertStringContainsString('Activity pertama tanpa filter', $sheetText);
            $this->assertStringContainsString('Activity kedua tetap tampil', $sheetText);
        } finally {
            @unlink($tmpPath);
        }
    }

    public function test_company_assigned_auditee_can_view_readonly_master_evidence_without_mutation_buttons(): void
    {
        $this->ensureFullReportTables();

        DB::table('mst_organization')->insertOrIgnore([
            ['organization_id' => 1, 'organization_name' => 'Company A', 'created_at' => now(), 'updated_at' => now()],
            ['organization_id' => 2, 'organization_name' => 'Company B', 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('mst_focusarea')->insertOrIgnore(['id' => 1, 'name' => 'Core Model', 'version' => '2019']);
        DB::table('mst_objective')->insertOrIgnore([
            'objective_id' => 'EDM01',
            'focus_area_id' => 1,
            'objective' => 'Ensured Governance Framework Setting and Maintenance',
        ]);

        $auditee = $this->user(['organization_id' => 1], [
            PermissionCatalog::CobitView,
            PermissionCatalog::AssessmentsResultView,
            PermissionCatalog::AssessmentsView,
        ]);
        DB::table('mst_evidence')->insert([
            [
                'eval_id' => null,
                'organization_id' => 1,
                'judul_dokumen' => 'Kebijakan Perusahaan A',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'eval_id' => null,
                'organization_id' => 2,
                'judul_dokumen' => 'Rahasia Perusahaan B',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $this->actingAs($auditee);
        $this->useMinimalLayout();

        $html = $this->get(route('master-evidence.index', ['organization_id' => 1]))
            ->assertOk()
            ->assertSee('Kebijakan Perusahaan A')
            ->assertDontSee('Rahasia Perusahaan B')
            ->getContent();

        $this->assertStringNotContainsString('Tambah Evidence', $html);
        $this->assertStringNotContainsString('id="addMasterEvidenceModal"', $html);
        $this->assertStringNotContainsString('id="quickCompanyEvidenceCard"', $html);
        $this->assertStringNotContainsString('id="editMasterEvidenceModal"', $html);
        $this->assertStringNotContainsString('id="btn-add-master-evidence"', $html);
    }

    private function ensureFullReportTables(): void
    {
        if (! Schema::hasTable('mst_focusarea')) {
            Schema::create('mst_focusarea', function (Blueprint $table): void {
                $table->increments('id');
                $table->string('code')->nullable();
                $table->string('name');
                $table->string('version')->default('2019');
                $table->text('description')->nullable();
            });
        }
        if (! Schema::hasTable('mst_objective')) {
            Schema::create('mst_objective', function (Blueprint $table): void {
                $table->string('objective_id')->primary();
                $table->integer('focus_area_id')->default(1);
                $table->string('objective');
                $table->text('objective_description')->nullable();
                $table->text('objective_purpose')->nullable();
            });
        }
        if (! Schema::hasTable('trs_domain')) {
            Schema::create('trs_domain', function (Blueprint $table): void {
                $table->integer('focus_area_id')->default(1);
                $table->string('area');
                $table->string('objective_id');
                $table->string('domain');
            });
        }
        if (! Schema::hasTable('mst_practice')) {
            Schema::create('mst_practice', function (Blueprint $table): void {
                $table->string('practice_id')->primary();
                $table->string('objective_id');
                $table->string('practice_name');
                $table->text('practice_description')->nullable();
            });
        }
        if (! Schema::hasTable('mst_activities')) {
            Schema::create('mst_activities', function (Blueprint $table): void {
                $table->unsignedBigInteger('activity_id')->primary();
                $table->string('practice_id');
                $table->text('description');
                $table->integer('capability_lvl')->default(1);
            });
        }
        if (! Schema::hasTable('mst_infoflowoutput')) {
            Schema::create('mst_infoflowoutput', function (Blueprint $table): void {
                $table->id('output_id');
                $table->string('practice_id');
                $table->text('description');
            });
        }
        if (! Schema::hasTable('mst_practicemetr')) {
            Schema::create('mst_practicemetr', function (Blueprint $table): void {
                $table->id();
                $table->string('practice_id');
                $table->text('description');
            });
        }
        if (! Schema::hasTable('mst_policy')) {
            Schema::create('mst_policy', function (Blueprint $table): void {
                $table->id('policy_id');
                $table->string('objective_id');
                $table->text('policy');
                $table->text('description')->nullable();
            });
        }
        if (! Schema::hasTable('mst_SIA')) {
            Schema::create('mst_SIA', function (Blueprint $table): void {
                $table->id('sia_id');
                $table->string('objective_id');
                $table->text('description');
            });
        }
        if (! Schema::hasTable('trs_scoping')) {
            Schema::create('trs_scoping', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('eval_id');
                $table->string('nama_scope');
                $table->timestamps();
                $table->softDeletes();
            });
        }
        if (! Schema::hasTable('trs_evaldetail')) {
            Schema::create('trs_evaldetail', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('eval_id');
                $table->unsignedBigInteger('scoping_id');
                $table->string('domain_id');
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('trs_activityeval')) {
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
        }
        if (! Schema::hasTable('trs_summaryreport')) {
            Schema::create('trs_summaryreport', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('eval_id');
                $table->string('objective_id');
                $table->text('kesimpulan')->nullable();
                $table->text('rekomendasi')->nullable();
                $table->text('roadmap_rekomendasi')->nullable();
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('trs_summaryactivity')) {
            Schema::create('trs_summaryactivity', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('summary_id');
                $table->unsignedBigInteger('activityeval_id');
                $table->unsignedBigInteger('evidence_id')->nullable();
                $table->string('miss_evidence')->nullable();
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('mst_evidence')) {
            Schema::create('mst_evidence', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('eval_id')->nullable();
                $table->unsignedBigInteger('organization_id');
                $table->string('judul_dokumen');
                foreach (['no_dokumen', 'tahun_terbit', 'tahun_kadaluarsa', 'tipe', 'pengesahan', 'pemilik_dokumen', 'klasifikasi', 'grup', 'link', 'ket_tipe', 'summary'] as $field) {
                    $table->text($field)->nullable();
                }
                $table->timestamps();
                $table->softDeletes();
            });
        }
        if (! Schema::hasTable('mst_evidence_ref')) {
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
        }
        if (! Schema::hasTable('trs_ref_evidence')) {
            Schema::create('trs_ref_evidence', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('evidence_id');
                $table->unsignedBigInteger('evidence_ref_id');
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('mst_targetcap')) {
            Schema::create('mst_targetcap', function (Blueprint $table): void {
                $table->id('target_id');
                $table->unsignedBigInteger('user_id')->nullable();
                $table->unsignedBigInteger('organization_id')->nullable();
                $table->string('organisasi')->nullable();
                $table->integer('tahun');
                foreach ([
                    'EDM01', 'EDM02', 'EDM03', 'EDM04', 'EDM05',
                    'APO01', 'APO02', 'APO03', 'APO04', 'APO05', 'APO06', 'APO07', 'APO08', 'APO09', 'APO10', 'APO11', 'APO12', 'APO13', 'APO14',
                    'BAI01', 'BAI02', 'BAI03', 'BAI04', 'BAI05', 'BAI06', 'BAI07', 'BAI08', 'BAI09', 'BAI10', 'BAI11',
                    'DSS01', 'DSS02', 'DSS03', 'DSS04', 'DSS05', 'DSS06',
                    'MEA01', 'MEA02', 'MEA03', 'MEA04',
                ] as $gamo) {
                    $table->integer($gamo)->nullable();
                }
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('trs_roadmap')) {
            Schema::create('trs_roadmap', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('organization_id')->nullable();
                $table->integer('focus_area_id')->nullable();
                $table->string('objective_id');
                $table->integer('year')->nullable();
                $table->integer('level')->nullable();
                $table->string('rating')->nullable();
                $table->timestamps();
            });
        }
    }

    public function test_detail_reader_can_list_and_load_an_assessment_in_their_organization(): void
    {
        $user = $this->user(['access_profile' => 'assessor'], [
            PermissionCatalog::CobitView,
            PermissionCatalog::AssessmentsResultView,
            PermissionCatalog::AssessmentsView,
        ]);
        $evaluation = MstEval::create(['user_id' => $this->user()->id, 'organization_id' => 1]);
        $other = MstEval::create(['user_id' => $this->user(['organization_id' => 2])->id, 'organization_id' => 2]);
        $access = app(AssessmentAccessService::class);

        $this->assertSame([$evaluation->eval_id], $access->queryAccessible($user)->pluck('eval_id')->all());
        $this->assertTrue($access->canViewResult($user, $evaluation));
        $this->assertTrue($access->canView($user, $evaluation));
        $this->assertFalse($access->canView($user, $other));
        $this->assertFalse($access->canManage($user, $evaluation));

        $this->mock(EvaluationReadService::class)->shouldReceive('getEvaluationById')
            ->andReturnUsing(fn ($id) => (int) $id === $evaluation->eval_id ? $evaluation : $other);
        $management = $this->mock(AssessmentManagementService::class);
        $management->shouldReceive('loadAssessment')->once()->andReturn(['notes' => ['1' => 'Existing note']]);
        $this->actingAs($user)->getJson('/assessment/'.$evaluation->eval_id.'/load')
            ->assertOk()->assertJsonPath('data.canManageAssessment', false)->assertJsonPath('data.notes.1', 'Existing note');
        $this->getJson('/assessment/'.$other->eval_id.'/load')->assertForbidden();

        $this->useMinimalLayout();
        $management->shouldReceive('buildShowData')->once()->andReturn([...$this->detailData(), 'evaluation' => $evaluation]);
        $this->get('/assessment/'.$evaluation->eval_id)->assertOk()->assertSee('Mode baca saja.');
    }

    public function test_result_only_auditee_can_access_results_but_is_blocked_from_detail_evidence_design_factor_and_spreadsheet(): void
    {
        $user = $this->user([], [
            PermissionCatalog::CobitView,
            PermissionCatalog::AssessmentsResultView,
        ]);
        $evaluation = MstEval::create(['user_id' => $this->user()->id, 'organization_id' => 1]);
        $access = app(AssessmentAccessService::class);

        $this->assertTrue($access->canViewResult($user, $evaluation));
        $this->assertFalse($access->canView($user, $evaluation));

        $this->mock(EvaluationReadService::class)->shouldReceive('getEvaluationById')
            ->andReturn($evaluation);
        $this->mock(AssessmentManagementService::class)->shouldReceive('getMaturityScore')
            ->once()->with($evaluation)->andReturn(3.25);

        $this->actingAs($user);
        $this->getJson('/assessment/'.$evaluation->eval_id.'/score')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('score', 3.25);

        foreach ([
            '/assessment/'.$evaluation->eval_id,
            '/assessment/'.$evaluation->eval_id.'/load',
            '/assessment/'.$evaluation->eval_id.'/evidence',
            '/master-evidence',
            '/master-evidence/dictionary',
            '/design_factor/cobit_home',
            '/design_factor/list',
            '/design_factor/cobit5/scope',
            '/spreadsheet',
        ] as $forbiddenUrl) {
            $this->getJson($forbiddenUrl)->assertForbidden();
        }
    }

    public function test_read_only_owner_and_explicitly_assigned_auditee_can_still_view_results(): void
    {
        $user = $this->user();
        $owned = MstEval::create(['user_id' => $user->id, 'organization_id' => 2]);
        $assigned = MstEval::create(['user_id' => $this->user(['organization_id' => 2])->id, 'organization_id' => 2]);
        $assigned->accessAssignments()->create(['user_id' => $user->id, 'access_profile' => 'viewer']);
        $access = app(AssessmentAccessService::class);

        $this->assertTrue($access->canViewResult($user, $owned));
        $this->assertTrue($access->canViewResult($user, $assigned));
        $this->assertTrue($access->canView($user, $owned));
        $this->assertTrue($access->canView($user, $assigned));
        $this->assertFalse($access->canManage($user, $owned));
        $this->assertSame([$owned->eval_id, $assigned->eval_id], $access->queryAccessible($user)->orderBy('eval_id')->pluck('eval_id')->all());
    }

    public function test_gamo_excel_requires_assessment_access_and_valid_scope(): void
    {
        $user = $this->user();
        $evaluation = MstEval::create(['user_id' => $this->user()->id, 'organization_id' => 1]);
        $other = MstEval::create(['user_id' => $this->user(['organization_id' => 2])->id, 'organization_id' => 2]);
        $reader = $this->mock(EvaluationReadService::class);
        $reader->shouldReceive('getEvaluationById')->andReturnUsing(
            fn ($id) => (int) $id === $evaluation->eval_id ? $evaluation : $other
        );
        $management = $this->mock(AssessmentManagementService::class);
        $management->shouldReceive('buildShowData')->once()->with($evaluation, 99)->andReturn([
            'activeScope' => (object) ['id' => 5],
            'objectives' => collect([(object) ['objective_id' => 'EDM01']]),
        ]);

        $this->actingAs($user)->get('/assessment/'.$other->eval_id.'/gamo/excel')->assertNotFound();
        $this->get('/assessment/'.$evaluation->eval_id.'/gamo/excel?scope_id=99')->assertNotFound();
    }

    public function test_auditee_can_download_gamo_excel(): void
    {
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
        $user = $this->user();
        $evaluation = MstEval::create(['user_id' => $this->user()->id, 'organization_id' => 1]);
        $objective = (new \App\Models\MstObjective)->forceFill(['objective_id' => 'EDM01', 'objective' => 'Governance']);
        $objective->setRelation('practices', collect());
        $second = (new \App\Models\MstObjective)->forceFill(['objective_id' => 'APO01', 'objective' => 'Management']);
        $second->setRelation('practices', collect());
        $this->mock(EvaluationReadService::class)->shouldReceive('getEvaluationById')->once()->andReturn($evaluation);
        $this->mock(AssessmentManagementService::class)->shouldReceive('buildShowData')->once()->with($evaluation, 5)->andReturn([
            'activeScope' => (object) ['id' => 5],
            'selectedDomains' => ['EDM01', 'APO01'],
            'objectives' => collect([$second, $objective]),
        ]);

        $response = $this->actingAs($user)->get('/assessment/'.$evaluation->eval_id.'/gamo/excel?scope_id=5');
        $response->assertOk()->assertDownload('Assessment-'.$evaluation->eval_id.'-Scope-5.xlsx');
        $path = tempnam(sys_get_temp_dir(), 'gamo-scope-');
        try {
            file_put_contents($path, $response->streamedContent());
            $book = \PhpOffice\PhpSpreadsheet\IOFactory::load($path);
            $this->assertSame(['EDM01', 'APO01'], $book->getSheetNames());
            $this->assertSame('EDM01 - Governance', $book->getSheet(0)->getCell('A1')->getValue());
            $this->assertSame('APO01 - Management', $book->getSheet(1)->getCell('A1')->getValue());
        } finally {
            @unlink($path);
        }
    }

    public function test_empty_scope_does_not_export_all_objectives(): void
    {
        $user = $this->user();
        $evaluation = MstEval::create(['user_id' => $user->id, 'organization_id' => 1]);
        $this->mock(EvaluationReadService::class)->shouldReceive('getEvaluationById')->twice()->andReturn($evaluation);
        $this->mock(AssessmentManagementService::class)->shouldReceive('buildShowData')->twice()->with($evaluation, 5)->andReturn([
            'activeScope' => (object) ['id' => 5],
            'selectedDomains' => [],
            'objectives' => collect([(object) ['objective_id' => 'EDM01']]),
        ]);

        $this->actingAs($user)->get('/assessment/'.$evaluation->eval_id.'/gamo/excel?scope_id=5')
            ->assertRedirect()->assertSessionHas('export_error');
        $this->getJson('/assessment/'.$evaluation->eval_id.'/gamo/excel?scope_id=5')
            ->assertStatus(422)->assertJsonPath('message', 'Scope belum memiliki GAMO untuk diekspor.');
    }

    public function test_permission_matrix_and_saved_auditee_profile_remain_read_only(): void
    {
        $profile = MstAccessProfile::where('access_profile_key', 'viewer')->firstOrFail();
        $profile->permissions()->delete();
        $profile->permissions()->createMany([
            ['permission_name' => PermissionCatalog::AssessmentsInput],
            ['permission_name' => PermissionCatalog::DesignFactorsInput],
            ['permission_name' => PermissionCatalog::AssessmentsResultView],
            ['permission_name' => PermissionCatalog::AssessmentsView],
        ]);
        $service = app(AccessProfilePermissionService::class);
        $this->assertSame(
            [PermissionCatalog::AssessmentsResultView, PermissionCatalog::AssessmentsView],
            $service->permissionsForProfile('viewer')
        );

        $service->replacePermissions($profile, [
            PermissionCatalog::CobitView,
            PermissionCatalog::AssessmentsResultView,
            PermissionCatalog::AssessmentsView,
            PermissionCatalog::AssessmentsInput,
            PermissionCatalog::DesignFactorsInput,
        ]);
        $this->assertEqualsCanonicalizing(
            [PermissionCatalog::CobitView, PermissionCatalog::AssessmentsResultView, PermissionCatalog::AssessmentsView],
            $profile->permissions()->pluck('permission_name')->all()
        );
    }

    public function test_home_modules_and_evaluation_rows_respect_separated_permissions(): void
    {
        $this->useMinimalLayout();
        $defaultAuditee = $this->user();
        $this->actingAs($defaultAuditee);

        $homeResponse = $this->get(route('home'))->assertOk();
        $modules = collect($homeResponse->viewData('modules'))->pluck('title')->all();
        $this->assertSame([
            'Governance System Component',
            'Assessment Maturity & Capability',
        ], $modules);

        $evaluation = MstEval::create(['user_id' => $defaultAuditee->id, 'organization_id' => 1, 'status' => 'finished', 'tahun' => '2026']);
        $evaluation->scope_summaries = collect([[
            'id' => 1,
            'number' => 1,
            'name' => 'Default',
            'gamo_count' => 1,
            'maturity_score' => 3.5,
            'avg_target_capability' => 4,
        ]]);

        $defaultRowHtml = view('assessment.partials.evaluation-rows', ['evaluation' => $evaluation])->render();
        $this->assertMatchesRegularExpression('#/assessment/[0-9a-f]+/result"#', $defaultRowHtml);
        $this->assertMatchesRegularExpression('#/assessment/[0-9a-f]+/report"#', $defaultRowHtml);
        $this->assertStringContainsString('Detail', $defaultRowHtml);
        $this->assertStringNotContainsString('Duplikasi', $defaultRowHtml);
        $this->assertStringNotContainsString('Hapus', $defaultRowHtml);

        $resultOnlyUser = $this->user([], [
            PermissionCatalog::CobitView,
            PermissionCatalog::AssessmentsResultView,
        ]);
        $this->actingAs($resultOnlyUser);
        $rowHtml = view('assessment.partials.evaluation-rows', ['evaluation' => $evaluation])->render();
        // encrypted_id is re-encrypted on every access, so match the route shape instead of the exact URL.
        $this->assertMatchesRegularExpression('#/assessment/[0-9a-f]+/result"#', $rowHtml);
        $this->assertDoesNotMatchRegularExpression('#/assessment/[0-9a-f]+/report"#', $rowHtml);
        $this->assertStringNotContainsString(route('assessment.show', ['evalId' => $evaluation->encrypted_id, 'scope_id' => 1]), $rowHtml);
    }

    public function test_admin_can_configure_auditee_permissions_and_migration_enables_detail_view_by_default(): void
    {
        $admin = $this->user(['role' => 'admin', 'access_profile' => null]);
        $adminRole = Role::findOrCreate('admin', 'web');
        $admin->assignRole($adminRole);

        $auditee = $this->user();
        $this->actingAs($admin)
            ->put(route('admin.access.update-profile', 'viewer'), [
                'permissions' => [
                    PermissionCatalog::CobitView,
                    PermissionCatalog::AssessmentsResultView,
                    PermissionCatalog::DesignFactorsView,
                    PermissionCatalog::AssessmentsInput,
                ],
            ])
            ->assertRedirect(route('admin.access.index'));

        $auditee->refresh();
        $this->assertTrue($auditee->can(PermissionCatalog::CobitView));
        $this->assertTrue($auditee->can(PermissionCatalog::AssessmentsResultView));
        $this->assertTrue($auditee->can(PermissionCatalog::DesignFactorsView));
        $this->assertFalse($auditee->can(PermissionCatalog::AssessmentsView));
        $this->assertFalse($auditee->can(PermissionCatalog::AssessmentsInput));

        (require database_path('migrations/2026_12_03_000001_enable_auditee_readonly_detail_view.php'))->up();
        $auditee->refresh();
        $this->assertTrue($auditee->can(PermissionCatalog::CobitView));
        $this->assertTrue($auditee->can(PermissionCatalog::AssessmentsResultView));
        $this->assertTrue($auditee->can(PermissionCatalog::AssessmentsView));
        $this->assertFalse($auditee->can(PermissionCatalog::AssessmentsInput));
    }

    public function test_report_views_avoid_detail_links_for_result_only_auditee_and_keep_them_for_default_auditee(): void
    {
        $this->useMinimalLayout();
        $evaluation = (new MstEval)->forceFill(['eval_id' => 1, 'status' => 'finished', 'tahun' => '2026']);

        $this->actingAs($this->user([], [PermissionCatalog::CobitView, PermissionCatalog::AssessmentsResultView]));
        $reportHtml = view('assessment.report.index', [
            'evaluation' => $evaluation,
            'objectives' => collect(),
            'targetCapabilityMap' => [],
            'allScopes' => collect(),
            'scopeMaturityData' => [],
            'targetMaturity' => null,
        ])->render();
        $noteHtml = view('assessment.report.note', [
            'evaluation' => $evaluation,
            'reports' => collect(),
            'objectives' => [],
        ])->render();

        $this->assertStringContainsString('Back to List', $reportHtml);
        $this->assertStringContainsString('Back to List', $noteHtml);
        $this->assertStringNotContainsString('Back to Assessment', $reportHtml);
        $this->assertStringNotContainsString('Back to Assessment', $noteHtml);

        $this->actingAs($this->user());
        $defaultReportHtml = view('assessment.report.index', [
            'evaluation' => $evaluation,
            'objectives' => collect(),
            'targetCapabilityMap' => [],
            'allScopes' => collect(),
            'scopeMaturityData' => [],
            'targetMaturity' => null,
        ])->render();
        $defaultNoteHtml = view('assessment.report.note', [
            'evaluation' => $evaluation,
            'reports' => collect(),
            'objectives' => [],
        ])->render();
        $this->assertStringContainsString('Back to Assessment', $defaultReportHtml);
        $this->assertStringContainsString('Back to Assessment', $defaultNoteHtml);
    }

    public function test_read_only_detail_has_no_visible_edit_fields_or_mutation_buttons(): void
    {
        $this->useMinimalLayout();
        $data = $this->detailData();
        $html = view('assessment.assessmentDetail.index', $data)->render();
        $dom = new \DOMDocument;
        @$dom->loadHTML($html);
        $xpath = new \DOMXPath($dom);
        $this->assertSame(0, $xpath->query('//select[not(@disabled)] | //textarea[not(@disabled)]')->length);
        foreach (['save-assessment', 'btn-finish-assessment', 'btn-unlock-assessment', 'editScopeModal', 'evidenceModal'] as $id) {
            $this->assertSame(0, $xpath->query('//*[@id="'.$id.'"]')->length);
        }
        $this->assertSame(0, $xpath->query('//button[contains(@class,"evidence-modal-trigger")]')->length);
        $this->assertStringContainsString('activity-rating-display', $html);
        $this->assertStringContainsString('activity-note-display', $html);
        $this->assertSame(1, $xpath->query('//*[@id="export-assessment-excel"]')->length);
        $this->assertSame(1, $xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " hero-header ")]//*[@id="export-assessment-excel"]')->length);

        $html = view('assessment.assessmentDetail.index', [...$data, 'canManageAssessment' => true])->render();
        $this->assertStringContainsString('id="save-assessment"', $html);
        $this->assertStringContainsString('evidence-modal-trigger', $html);
    }

    private function user(array $attributes = [], ?array $permissions = null): User
    {
        $user = User::create([...['name' => 'Test user', 'role' => 'user', 'access_profile' => 'viewer', 'organization_id' => 1], ...$attributes]);
        $user->isActivated = true;
        $user->setRelation('organizations', collect([(new MstOrganization)->forceFill(['organization_id' => $user->organization_id])]));

        if ($user->role === 'user' && ! $user->requiresAdminApproval()) {
            $user->syncPermissions($permissions ?? UserAccessProfile::Viewer->defaultPermissions());
        }

        return $user;
    }

    public function test_summary_preserves_saved_content_without_forms_or_an_editable_roadmap(): void
    {
        $this->useMinimalLayout();
        $data = $this->detailData();
        foreach ([
            'current_score' => 3,
            'max_level' => 4,
            'rating_string' => '3F',
            'target_level' => 4,
            'saved_note' => [
                'kesimpulan' => 'Existing conclusion',
                'rekomendasi' => 'Existing recommendation',
                'roadmap_rekomendasi' => ['cells' => [['Existing roadmap', '2027']]],
            ],
        ] as $key => $value) {
            $data['objectives']->first()->{$key} = $value;
        }
        $html = view('assessment.report.summary', $data)->render();
        $dom = new \DOMDocument;
        @$dom->loadHTML($html);
        $xpath = new \DOMXPath($dom);

        $this->assertStringContainsString('Existing conclusion', $html);
        $this->assertStringContainsString('Existing recommendation', $html);
        $this->assertStringContainsString('Existing roadmap', $html);
        $this->assertSame(0, $xpath->query('//form | //textarea | //*[@id="saveAllNotesBtn"] | //div[starts-with(@id,"roadmap-rekomendasi-container-")]')->length);
        $this->assertSame(2, $xpath->query('//a[@target="_blank"]')->length);

        $html = view('assessment.report.summary', [...$data, 'canManageAssessment' => true])->render();
        $this->assertStringContainsString('id="saveAllNotesBtn"', $html);
        $this->assertStringContainsString('name="kesimpulan"', $html);
    }

    public function test_evidence_library_and_target_maturity_hide_mutation_forms_for_auditee(): void
    {
        $this->useMinimalLayout();
        $this->actingAs($this->user());
        $data = [...$this->detailData(), 'evidences' => collect(), 'targets' => collect()];

        foreach (['assessment.assessmentDetail.evidence', 'design_factor.targetMaturity'] as $view) {
            $html = view($view, $data)->render();
            $dom = new \DOMDocument;
            @$dom->loadHTML($html);
            $xpath = new \DOMXPath($dom);
            $this->assertSame(0, $xpath->query('//form | //*[@id="addEvidenceModal"] | //*[@id="importEvidenceModal"] | //*[@id="btn-add-new"] | //*[@id="btn-save-evidence"]')->length);
        }
    }

    private function useMinimalLayout(): void
    {
        view()->getFinder()->prependLocation(base_path('tests/Fixtures/views'));
    }

    private function detailData(): array
    {
        $activity = new Fluent(['activity_id' => 1, 'capability_lvl' => 2, 'description' => 'Test activity']);
        $practice = new Fluent(['practice_id' => 'EDM01.01', 'practice_name' => 'Test practice', 'activities' => collect([$activity])]);
        $objective = new Fluent(['objective_id' => 'EDM01', 'objective' => 'Test governance', 'practices' => collect([$practice])]);

        return [
            'evalId' => 1,
            'evaluation' => (new MstEval)->forceFill(['eval_id' => 1, 'status' => 'draft', 'tahun' => '2026']),
            'activeScope' => null,
            'allScopes' => collect(),
            'allObjectives' => collect([$objective]),
            'objectives' => collect([$objective]),
            'canManageAssessment' => false,
        ];
    }
}
