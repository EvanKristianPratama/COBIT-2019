<?php

namespace Tests\Feature;

use App\Enums\CobitStakeholderGroup;
use App\Enums\UserAccessProfile;
use App\Models\MstActivities;
use App\Models\MstEval;
use App\Models\MstObjective;
use App\Models\MstOrganization;
use App\Models\MstPractice;
use App\Models\MstRoles;
use App\Models\TrsActivityeval;
use App\Models\User;
use App\Services\Assessment\Export\GamoExcelExport;
use App\Services\Assessment\Report\AssessmentReportService;
use App\Services\Assessment\Report\AssessmentResultService;
use App\Services\CobitRole\ActivityVisibility;
use App\Services\CobitRole\CobitRoleAccessService;
use App\Services\CobitRole\CobitRoleRaciService;
use App\Support\Authorization\PermissionCatalog;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class CobitRoleAccessTest extends TestCase
{
    private const BOARD = 1;

    private const CFO = 4;

    private const CIO = 7;

    protected function setUp(): void
    {
        parent::setUp();

        // Isolated in-memory DB; never touch the configured application database.
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'database.connections.sqlite.url' => null]);
        DB::purge('sqlite');

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('role')->nullable();
            $table->string('access_profile')->nullable();
            $table->string('jabatan')->nullable();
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
        Schema::create('mst_roles', function (Blueprint $table): void {
            $table->unsignedBigInteger('role_id')->primary();
            $table->string('role')->nullable();
            $table->text('description')->nullable();
        });
        Schema::create('mst_objective', function (Blueprint $table): void {
            $table->string('objective_id')->primary();
            $table->unsignedBigInteger('focus_area_id')->default(1);
            $table->string('objective')->nullable();
        });
        Schema::create('mst_practice', function (Blueprint $table): void {
            $table->string('practice_id')->primary();
            $table->string('objective_id');
            $table->string('practice_name')->nullable();
        });
        Schema::create('mst_activities', function (Blueprint $table): void {
            $table->id('activity_id');
            $table->string('practice_id');
            $table->text('description')->nullable();
            $table->string('capability_lvl')->nullable();
        });
        Schema::create('trs_practroles', function (Blueprint $table): void {
            $table->string('practice_id');
            $table->unsignedBigInteger('role_id');
            $table->string('r_a')->nullable();
            $table->primary(['practice_id', 'role_id']);
        });
        Schema::create('mst_infoflowinput', function (Blueprint $table): void {
            $table->unsignedBigInteger('input_id')->primary();
            $table->string('practice_id');
            $table->string('from')->nullable();
            $table->text('description')->nullable();
        });
        Schema::create('mst_infoflowoutput', function (Blueprint $table): void {
            $table->unsignedBigInteger('output_id')->primary();
            $table->string('practice_id');
            $table->string('to')->nullable();
            $table->text('description')->nullable();
            $table->unsignedBigInteger('work_product_id')->nullable();
        });
        Schema::create('trs_infoflowio', function (Blueprint $table): void {
            $table->unsignedBigInteger('input_id');
            $table->unsignedBigInteger('output_id');
        });
        Schema::create('mst_evidence_ref', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('focus_area_id');
            $table->string('objective_id');
            $table->string('nama_dokumen');
            $table->text('keterangan')->nullable();
            $table->string('referensi_sumber')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('trs_ref_evidence', function (Blueprint $table): void {
            $table->unsignedBigInteger('evidence_ref_id');
            $table->unsignedBigInteger('evidence_id');
        });
        Schema::create('trs_evidence_ref_infoflow', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('evidence_ref_id');
            $table->unsignedBigInteger('input_id')->nullable();
            $table->unsignedBigInteger('output_id')->nullable();
            $table->timestamps();
        });
        Schema::create('mst_eval', function (Blueprint $table): void {
            $table->id('eval_id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('organization_id')->nullable();
            $table->string('tahun')->default('2026');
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

        (require database_path('migrations/2026_04_02_034817_create_permission_tables.php'))->up();
        (require database_path('migrations/2026_11_30_000001_create_trs_usercobitrole_table.php'))->up();
        foreach (PermissionCatalog::all() as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        foreach (\App\Enums\UserRole::values() as $role) {
            Role::findOrCreate($role, 'web');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->seedRaci();
        $this->withoutVite();
    }

    public function test_every_cobit_role_belongs_to_exactly_one_stakeholder_group(): void
    {
        $assigned = collect(CobitStakeholderGroup::cases())->flatMap(fn ($group) => $group->roleIds());

        $this->assertSame(range(1, 33), $assigned->sort()->values()->all());
        $this->assertSame(33, $assigned->unique()->count());
    }

    public function test_stakeholder_group_follows_role_name_before_id(): void
    {
        // Deployed DBs may store roles in a different id order than the COBIT chart.
        $this->assertSame(CobitStakeholderGroup::ExecutiveManagement, CobitStakeholderGroup::forRole('"Chief Digital Officer"', 8));
        $this->assertSame(CobitStakeholderGroup::ItManagers, CobitStakeholderGroup::forRole('Unknown role', 8));
        $this->assertNull(CobitStakeholderGroup::forRole('Unknown role', 99));
    }

    public function test_design_factor_label_collapses_consecutive_numbers(): void
    {
        $this->assertSame('DF 1–6', CobitStakeholderGroup::formatDesignFactors([1, 2, 3, 4, 5, 6]));
        $this->assertSame('DF 4', CobitStakeholderGroup::formatDesignFactors([4]));
        $this->assertSame('DF 1–3, 5, 7–8', CobitStakeholderGroup::formatDesignFactors([8, 1, 2, 3, 5, 7]));
        $this->assertSame('-', CobitStakeholderGroup::formatDesignFactors([]));
    }

    public function test_home_shows_role_card_only_for_auditee(): void
    {
        view()->getFinder()->prependLocation(base_path('tests/Fixtures/views'));

        $this->actingAs($this->auditee([self::CFO]))->get('/home')->assertOk()
            ->assertSee('Role COBIT anda')
            ->assertSee('Chief Financial Officer')
            ->assertSee('DF 1–6')
            ->assertSee('2 GAMO');

        $this->actingAs($this->user(['access_profile' => 'assessor']))->get('/home')->assertOk()
            ->assertDontSee('Role COBIT anda');
    }

    public function test_auditee_only_sees_activities_of_practices_carrying_their_raci(): void
    {
        $cfo = $this->auditee([self::CFO]);

        $this->assertSame([1, 2, 3], $this->access()->visibleActivityIds($cfo));
    }

    public function test_auditee_without_cobit_role_sees_no_activity(): void
    {
        $this->assertSame([], $this->access()->visibleActivityIds($this->auditee()));
    }

    public function test_assessor_and_admin_are_not_limited_by_raci(): void
    {
        $assessor = $this->user(['access_profile' => 'assessor']);
        $admin = $this->user(['role' => 'admin']);

        $this->assertNull($this->access()->visibleActivityIds($assessor));
        $this->assertNull($this->access()->visibleActivityIds($admin));
    }

    public function test_blank_and_dash_raci_do_not_grant_access(): void
    {
        $board = $this->auditee([self::BOARD]);

        // Board: A on EDM01.01, "-" on APO01.01, blank on BAI01.01
        $this->assertSame([1, 2], $this->access()->visibleActivityIds($board));
    }

    public function test_objective_raci_prefers_accountable_across_multiple_roles(): void
    {
        $user = $this->auditee([self::BOARD, self::CFO]);

        $this->assertEquals(['EDM01' => 'A', 'APO01' => 'C'], $this->access()->objectiveRaciFor($user));
    }

    public function test_design_factor_access_follows_cobit_stakeholder_group(): void
    {
        $business = [1, 2, 3, 4, 5, 6];

        $this->assertSame($business, $this->access()->allowedDesignFactors($this->auditee([self::BOARD])));
        $this->assertSame(range(1, 10), $this->access()->allowedDesignFactors($this->auditee([self::CIO])));
        $this->assertSame(range(1, 10), $this->access()->allowedDesignFactors($this->auditee([self::BOARD, self::CIO])));
        $this->assertSame(range(1, 10), $this->access()->allowedDesignFactors($this->user(['role' => 'admin'])));
    }

    public function test_design_factor_access_falls_back_to_legacy_jabatan(): void
    {
        $this->assertSame([4], $this->access()->allowedDesignFactors($this->user(['jabatan' => 'Staff'])));
        $this->assertSame(range(1, 10), $this->access()->allowedDesignFactors($this->user(['jabatan' => 'IT Managers'])));
        $this->assertSame([], $this->access()->allowedDesignFactors($this->user(['jabatan' => 'Unknown'])));
    }

    public function test_role_matrix_groups_practices_and_activities_per_gamo(): void
    {
        $matrix = app(CobitRoleRaciService::class)->matrixFor(MstRoles::find(self::CFO));

        $this->assertSame(['EDM01', 'APO01'], array_column($matrix, 'objective_id'));
        $this->assertSame('R', $matrix[0]['raci']);
        $this->assertSame('EDM01.01', $matrix[0]['practices'][0]['practice_id']);
        $this->assertCount(2, $matrix[0]['practices'][0]['activities']);
        $this->assertSame('Govern stuff', $matrix[0]['practices'][0]['activities'][0]['description']);
    }

    public function test_role_matrix_pairs_information_flows_with_mapped_master_evidence(): void
    {
        DB::table('mst_infoflowinput')->insert([
            ['input_id' => 1, 'practice_id' => 'EDM01.01', 'from' => '"MEA03.02"', 'description' => '"Changed compliance requirements"'],
        ]);
        DB::table('mst_infoflowoutput')->insert([
            ['output_id' => 10, 'practice_id' => 'EDM01.01', 'to' => 'All EDM', 'description' => 'Guiding principles'],
            ['output_id' => 11, 'practice_id' => 'EDM01.01', 'to' => 'APO07.03', 'description' => 'Reward system approach'],
        ]);
        DB::table('trs_infoflowio')->insert(['input_id' => 1, 'output_id' => 10]);
        DB::table('mst_evidence_ref')->insert([
            ['id' => 94, 'focus_area_id' => 1, 'objective_id' => 'EDM01', 'nama_dokumen' => 'Pedoman Tata Kelola TI', 'keterangan' => 'Aturan keputusan', 'is_active' => true],
            ['id' => 95, 'focus_area_id' => 1, 'objective_id' => 'EDM01', 'nama_dokumen' => 'Laporan Monitoring Kinerja TI', 'keterangan' => null, 'is_active' => true],
            ['id' => 96, 'focus_area_id' => 1, 'objective_id' => 'EDM01', 'nama_dokumen' => 'Nonaktif', 'keterangan' => null, 'is_active' => false],
        ]);
        DB::table('trs_evidence_ref_infoflow')->insert(['evidence_ref_id' => 94, 'output_id' => 10]);

        $edm01 = app(CobitRoleRaciService::class)->matrixFor(MstRoles::find(self::CFO))[0];
        $flows = $edm01['practices'][0]['flows'];

        $this->assertSame(['MEA03.02', 'Changed compliance requirements', 'Guiding principles', 'All EDM'], array_slice(array_values($flows[0]), 0, 4));
        $this->assertSame([['code' => 'REF-0094', 'name' => 'Pedoman Tata Kelola TI', 'note' => 'Aturan keputusan']], $flows[0]['refs']);
        $this->assertSame(['', '', 'Reward system approach', 'APO07.03'], array_slice(array_values($flows[1]), 0, 4));
        $this->assertSame([], $flows[1]['refs']);
        $this->assertSame(['REF-0095'], array_column($edm01['unmapped_refs'], 'code'));
    }

    public function test_sync_roles_stores_assigner(): void
    {
        $admin = $this->user(['role' => 'admin']);
        $user = $this->auditee();

        $this->access()->syncRoles($user, [self::CFO, '7', 0], $admin);

        $this->assertSame([self::CFO, self::CIO], $this->access()->roleIdsFor($user));
        $this->assertSame($admin->id, (int) DB::table('trs_usercobitrole')->where('role_id', self::CFO)->value('assigned_by'));
    }

    public function test_role_matrix_page_lists_only_own_roles_for_auditee(): void
    {
        view()->getFinder()->prependLocation(base_path('tests/Fixtures/views'));

        $this->actingAs($this->auditee([self::CFO]))
            ->get('/cobit-roles')
            ->assertOk()
            ->assertSee('Chief Financial Officer')
            ->assertDontSee('Chief Information Officer')
            ->assertSee('EDM01.01');
    }

    public function test_result_page_allows_opening_every_gamo_detail_for_auditee_while_keeping_raci_badge(): void
    {
        $user = $this->auditee([self::BOARD]);
        $evaluation = MstEval::create(['user_id' => $user->id, 'organization_id' => 1]);

        $this->mock(AssessmentReportService::class)->shouldReceive('buildSingleAssessmentReport')->andReturn([
            'objectives' => collect([
                (object) ['objective_id' => 'EDM01', 'objective' => '"Governance"'],
                (object) ['objective_id' => 'BAI01', 'objective' => 'Programs'],
                (object) ['objective_id' => 'DSS01', 'objective' => 'Out of scope'],
            ]),
            'allScopes' => collect([(object) ['id' => 10, 'nama_scope' => 'Scope A']]),
            'scopeMaturityData' => [10 => ['EDM01' => 3, 'BAI01' => 2, 'DSS01' => null]],
            'targetCapabilityMap' => ['EDM01' => 4],
            'targetMaturity' => 3,
        ]);

        $result = app(AssessmentResultService::class)->build($evaluation, $user);

        $this->assertFalse($result['isRaciScoped']);
        $this->assertSame(['EDM01', 'BAI01'], $result['radar']['labels']);
        $this->assertSame([3.0, 2.0], $result['radar']['datasets'][0]['data']);
        $this->assertSame('Governance', $result['gamoRows'][0]['objective_name']);
        $this->assertSame('A', $result['gamoRows'][0]['raci']);
        $this->assertNull($result['gamoRows'][1]['raci']);
        $this->assertTrue($result['gamoRows'][0]['can_open_detail']);
        $this->assertTrue($result['gamoRows'][1]['can_open_detail']);
    }

    public function test_activity_visibility_prunes_invisible_activities_and_empty_practices(): void
    {
        $objective = $this->objectiveWithActivities();

        ActivityVisibility::only([1])->pruneObjective($objective);

        $this->assertSame(['EDM01.01'], $objective->practices->pluck('practice_id')->all());
        $this->assertSame([1], $objective->practices->first()->activities->pluck('activity_id')->all());
    }

    public function test_unrestricted_visibility_keeps_every_activity(): void
    {
        $objective = $this->objectiveWithActivities();

        ActivityVisibility::all()->pruneObjective($objective);

        $this->assertCount(2, $objective->practices);
        $this->assertFalse(ActivityVisibility::all()->isRestricted());
    }

    public function test_access_service_builds_visibility_from_raci(): void
    {
        $visibility = $this->access()->activityVisibilityFor($this->auditee([self::CFO]));

        $this->assertTrue($visibility->isRestricted());
        $this->assertTrue($visibility->allows(3));
        $this->assertFalse($visibility->allows(4));
        $this->assertFalse($this->access()->activityVisibilityFor($this->user(['access_profile' => 'assessor']))->isRestricted());
    }

    public function test_gamo_excel_only_lists_activity_rows_inside_raci_but_keeps_full_capability(): void
    {
        $activityData = collect([
            1 => (new TrsActivityeval)->forceFill(['activity_id' => 1, 'level_achieved' => 'F', 'notes' => 'visible note']),
            2 => (new TrsActivityeval)->forceFill(['activity_id' => 2, 'level_achieved' => 'F', 'notes' => 'secret note']),
            3 => (new TrsActivityeval)->forceFill(['activity_id' => 3, 'level_achieved' => 'F', 'notes' => 'secret note']),
        ]);
        $export = app(GamoExcelExport::class);

        $full = $this->sheetText($export->build(collect([$this->objectiveWithActivities()]), $activityData));
        $limited = $this->sheetText($export->build(collect([$this->objectiveWithActivities()]), $activityData, ActivityVisibility::only([1])));

        $this->assertStringContainsString('secret note', $full);
        $this->assertStringContainsString('visible note', $limited);
        $this->assertStringNotContainsString('secret note', $limited);
        $this->assertStringNotContainsString('Design stuff', $limited);
        $this->assertSame($this->capabilityRow($full), $this->capabilityRow($limited));
    }

    private function objectiveWithActivities(): MstObjective
    {
        $practices = collect([
            ['EDM01.01', [[1, 'Govern stuff', '2'], [2, 'Govern more', '2']]],
            ['EDM01.02', [[3, 'Design stuff', '2']]],
        ])->map(function (array $practice): MstPractice {
            [$practiceId, $activities] = $practice;

            return (new MstPractice)->forceFill(['practice_id' => $practiceId, 'objective_id' => 'EDM01', 'practice_name' => 'Practice '.$practiceId])
                ->setRelation('infoflowoutput', collect())
                ->setRelation('activities', collect($activities)->map(
                    fn (array $activity) => (new MstActivities)->forceFill([
                        'activity_id' => $activity[0],
                        'practice_id' => $practiceId,
                        'description' => $activity[1],
                        'capability_lvl' => $activity[2],
                    ])
                ));
        });

        return (new MstObjective)->forceFill(['objective_id' => 'EDM01', 'objective' => 'Governance'])
            ->setRelation('practices', $practices);
    }

    private function sheetText(\PhpOffice\PhpSpreadsheet\Spreadsheet $book): string
    {
        return collect($book->getActiveSheet()->toArray())->flatten()->filter()->implode("\n");
    }

    private function capabilityRow(string $sheetText): string
    {
        return (string) collect(explode("\n", $sheetText))->skipUntil('Capability')->take(4)->implode('|');
    }

    private function seedRaci(): void
    {
        DB::table('mst_roles')->insert([
            ['role_id' => self::BOARD, 'role' => '"Board"', 'description' => '"Board desc"'],
            ['role_id' => self::CFO, 'role' => '"Chief Financial Officer"', 'description' => 'CFO desc'],
            ['role_id' => self::CIO, 'role' => '"Chief Information Officer"', 'description' => 'CIO desc'],
        ]);
        DB::table('mst_objective')->insert([
            ['objective_id' => 'EDM01', 'focus_area_id' => 1, 'objective' => 'Governance Framework'],
            ['objective_id' => 'APO01', 'focus_area_id' => 1, 'objective' => 'I&T Management Framework'],
            ['objective_id' => 'BAI01', 'focus_area_id' => 1, 'objective' => 'Programs'],
        ]);
        DB::table('mst_practice')->insert([
            ['practice_id' => 'EDM01.01', 'objective_id' => 'EDM01', 'practice_name' => '"Evaluate"'],
            ['practice_id' => 'APO01.01', 'objective_id' => 'APO01', 'practice_name' => 'Design'],
            ['practice_id' => 'BAI01.01', 'objective_id' => 'BAI01', 'practice_name' => 'Maintain'],
        ]);
        DB::table('mst_activities')->insert([
            ['activity_id' => 1, 'practice_id' => 'EDM01.01', 'description' => '"Govern stuff"', 'capability_lvl' => '2'],
            ['activity_id' => 2, 'practice_id' => 'EDM01.01', 'description' => 'Govern more', 'capability_lvl' => '3'],
            ['activity_id' => 3, 'practice_id' => 'APO01.01', 'description' => 'Design stuff', 'capability_lvl' => '2'],
            ['activity_id' => 4, 'practice_id' => 'BAI01.01', 'description' => 'Program stuff', 'capability_lvl' => '2'],
        ]);
        DB::table('trs_practroles')->insert([
            ['practice_id' => 'EDM01.01', 'role_id' => self::BOARD, 'r_a' => 'A'],
            ['practice_id' => 'APO01.01', 'role_id' => self::BOARD, 'r_a' => '-'],
            ['practice_id' => 'BAI01.01', 'role_id' => self::BOARD, 'r_a' => ''],
            ['practice_id' => 'EDM01.01', 'role_id' => self::CFO, 'r_a' => 'r'],
            ['practice_id' => 'APO01.01', 'role_id' => self::CFO, 'r_a' => 'C'],
            ['practice_id' => 'BAI01.01', 'role_id' => self::CIO, 'r_a' => 'A'],
        ]);
        // CFO sees EDM01.01 (R) and APO01.01 (C): activities 1, 2, 3
    }

    private function access(): CobitRoleAccessService
    {
        return app(CobitRoleAccessService::class);
    }

    /**
     * @param  list<int>  $roleIds
     */
    private function auditee(array $roleIds = []): User
    {
        $user = $this->user();
        $this->access()->syncRoles($user, $roleIds);

        return $user;
    }

    private function user(array $attributes = []): User
    {
        $user = User::create([...['name' => 'Test user', 'role' => 'user', 'access_profile' => 'viewer', 'organization_id' => 1], ...$attributes]);
        $user->isActivated = true;
        $user->setRelation('organizations', collect([(new MstOrganization)->forceFill(['organization_id' => $user->organization_id])]));

        if ($user->role === 'admin') {
            $user->assignRole('admin');
        } elseif (! $user->requiresAdminApproval()) {
            $user->syncPermissions(UserAccessProfile::Viewer->defaultPermissions());
        }

        return $user;
    }
}
