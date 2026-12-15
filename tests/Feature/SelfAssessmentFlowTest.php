<?php

namespace Tests\Feature;

use App\Enums\UserAccessProfile;
use App\Enums\UserRole;
use App\Models\MstEval;
use App\Models\MstEvidence;
use App\Models\MstOrganization;
use App\Models\SelfAssessmentAssignment;
use App\Models\SelfAssessmentEntry;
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

class SelfAssessmentFlowTest extends TestCase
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

    public function test_assessor_assigns_only_org_members_set_by_admin_and_is_blocked_from_other_orgs(): void
    {
        $assessor = $this->makeUser('assessor@example.com', UserRole::User, UserAccessProfile::Assessor, [1]);
        $auditee = $this->makeUser('auditee@example.com', UserRole::User, UserAccessProfile::Viewer, [1, 3]);
        $outsider = $this->makeUser('outsider@example.com', UserRole::User, UserAccessProfile::Viewer, [3]);
        $admin = $this->makeUser('admin@example.com', UserRole::Admin, null, [1]);

        $evalOrg1 = $this->makeEvaluation($assessor->id, 1, '2026', ['EDM01', 'APO12', 'BAI01']);
        $otherOwner = $this->makeUser('other-assessor@example.com', UserRole::User, UserAccessProfile::Assessor, [2]);
        $evalOrg2 = $this->makeEvaluation($otherOwner->id, 2, '2026', ['EDM01']);

        $this->actingAs($assessor);

        $this->get('/assessment/assignments')
            ->assertOk()
            ->assertSee('Eval #'.$evalOrg1->eval_id)
            ->assertDontSee('Eval #'.$evalOrg2->eval_id);

        $this->getJson('/assessment/assignments/context?organization_id=2')
            ->assertForbidden();

        // Candidate list only holds accounts Admin already placed in the organization.
        $context = $this->getJson('/assessment/assignments/context?organization_id=1&eval_id='.$evalOrg1->eval_id.'&user_id='.$auditee->id)
            ->assertOk()
            ->assertJsonPath('data.user_in_organization', true)
            ->assertJsonCount(3, 'data.gamos');
        $candidateIds = collect($context->json('data.users'))->pluck('id')->all();
        $this->assertContains($auditee->id, $candidateIds);
        $this->assertNotContains($outsider->id, $candidateIds);

        // Assessor cannot pull an account into the organization; that stays with Admin.
        $this->post('/assessment/assignments', [
            'organization_id' => 1,
            'eval_id' => $evalOrg1->eval_id,
            'user_id' => $outsider->id,
            'objective_ids' => ['EDM01'],
        ])->assertSessionHasErrors('user_id');
        $this->assertSame([3], $outsider->fresh()->organizationIds());
        $this->assertDatabaseMissing('trs_self_assessment_assignments', ['user_id' => $outsider->id]);

        $this->post('/assessment/assignments', [
            'organization_id' => 1,
            'eval_id' => $evalOrg1->eval_id,
            'user_id' => $auditee->id,
            'objective_ids' => ['EDM01', 'APO12'],
            'assessor_note' => 'Fokuskan pada bukti kontrol utama.',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertEqualsCanonicalizing([1, 3], $auditee->fresh()->organizationIds());

        $this->getJson('/assessment/assignments/context?organization_id=1&eval_id='.$evalOrg1->eval_id.'&user_id='.$auditee->id)
            ->assertOk()
            ->assertJsonCount(1, 'data.assignments');

        $assignment = SelfAssessmentAssignment::query()
            ->where('eval_id', $evalOrg1->eval_id)
            ->where('user_id', $auditee->id)
            ->firstOrFail();

        $this->assertSame(['APO12', 'EDM01'], $assignment->objectiveIds());
        $this->assertDatabaseHas('access_assignments', [
            'user_id' => $auditee->id,
            'assignable_type' => 'evaluation',
            'assignable_id' => $evalOrg1->eval_id,
        ]);

        // Assessor can update GAMOs on an existing assignment and revoke it cleanly.
        $this->put('/assessment/assignments/'.$assignment->id, [
            'objective_ids' => ['EDM01'],
            'assessor_note' => 'Fokus EDM01 saja.',
        ])->assertRedirect();
        $this->assertSame(['EDM01'], $assignment->fresh()->objectiveIds());

        // Cross-org assign must be rejected.
        $this->post('/assessment/assignments', [
            'organization_id' => 2,
            'eval_id' => $evalOrg2->eval_id,
            'user_id' => $auditee->id,
            'objective_ids' => ['EDM01'],
        ])->assertForbidden();

        // Revoking removes the self-assessment assignment while keeping organization access intact.
        $this->delete('/assessment/assignments/'.$assignment->id)->assertRedirect();
        $this->assertDatabaseMissing('trs_self_assessment_assignments', ['id' => $assignment->id]);
        $this->assertEqualsCanonicalizing([1, 3], $auditee->fresh()->organizationIds());

        // Admin owns organization membership, so Admin may assign and link a new member in one step.
        $this->actingAs($admin)->post('/assessment/assignments', [
            'organization_id' => 1,
            'eval_id' => $evalOrg1->eval_id,
            'user_id' => $outsider->id,
            'objective_ids' => ['EDM01'],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing([1, 3], $outsider->fresh()->organizationIds());
    }

    public function test_auditee_fills_self_assessment_from_assigned_assessment_row_only_for_assigned_gamos_and_cannot_tamper_other_gamos_or_official_scores(): void
    {
        $assessor = $this->makeUser('assessor@example.com', UserRole::User, UserAccessProfile::Assessor, [1]);
        $auditee = $this->makeUser('auditee@example.com', UserRole::User, UserAccessProfile::Viewer, [1]);
        $evaluation = $this->makeEvaluation($assessor->id, 1, '2026', ['EDM01', 'APO12', 'BAI01']);

        // Official score exists on BAI01 and must remain untouched.
        TrsActivityeval::create([
            'eval_id' => $evaluation->eval_id,
            'activity_id' => 201,
            'level_achieved' => 'F',
            'notes' => 'Official BAI01 note',
        ]);

        $assessorEvidence = MstEvidence::create([
            'eval_id' => $evaluation->eval_id,
            'organization_id' => 1,
            'created_by' => $assessor->id,
            'judul_dokumen' => 'Dokumen Assessor',
        ]);

        $this->actingAs($assessor)->post('/assessment/assignments', [
            'organization_id' => 1,
            'eval_id' => $evaluation->eval_id,
            'user_id' => $auditee->id,
            'objective_ids' => ['EDM01'],
            'assessor_note' => 'Isi EDM01 saja.',
        ])->assertRedirect();

        $this->actingAs($auditee);

        // The assigned assessment row is the auditee's self-assessment: no separate tab.
        $listResponse = $this->get('/assessment')
            ->assertOk()
            ->assertSee('Assessment Ditugaskan (1)')
            ->assertSee('Tugas Anda')
            ->assertSee('EDM01')
            ->assertSee('Isi Self Assessment')
            ->assertDontSee('Self Assessment (1)')
            ->assertDontSee('tab-panel-self-assessment', false);
        $this->assertMatchesRegularExpression('#/assessment/[0-9a-f]+/self-assessment"#', $listResponse->getContent());

        // Self-assessment workspace renders EDM01 including visible Notes column, and hides unassigned BAI01.
        $this->get('/assessment/'.$evaluation->encrypted_id.'/self-assessment')
            ->assertOk()
            ->assertSee('EDM01')
            ->assertSee('Review governance principles')
            ->assertSee('MODE SELF-ASSESSMENT')
            ->assertSee('id="note_101"', false)
            ->assertSee('Notes Auditor')
            ->assertSee('auditor-note-cell', false)
            ->assertSee('setupAutosave()', false)
            ->assertSee('Tersimpan otomatis', false)
            ->assertDontSee('notes-cell d-none', false)
            ->assertDontSee('Official BAI01 note')
            ->assertDontSee('Managed Programs')
            ->assertDontSee('Maintain program standards');

        // Tampering payload for unassigned activity 201 (BAI01) is blocked.
        $this->postJson('/assessment/'.$evaluation->encrypted_id.'/self-assessment/save', [
            'assessmentData' => [
                'BAI01' => [2 => ['activities' => [201 => 0.4]]],
            ],
        ])->assertForbidden();

        // Auditee can add and edit their own evidence, cannot edit Assessor's evidence, and cannot write to official save endpoint.
        $evidenceRes = $this->postJson('/assessment/'.$evaluation->encrypted_id.'/self-assessment/evidence', [
            'judul_dokumen' => 'SOP Auditee 2026',
            'grup' => 'EDM',
        ])->assertOk()->assertJsonPath('data.judul_dokumen', 'SOP Auditee 2026');

        $ownEvidenceId = (int) $evidenceRes->json('data.id');
        $this->putJson('/assessment/'.$evaluation->encrypted_id.'/self-assessment/evidence/'.$ownEvidenceId, [
            'judul_dokumen' => 'SOP Auditee 2026 Rev 1',
            'grup' => 'EDM',
        ])->assertOk()->assertJsonPath('data.judul_dokumen', 'SOP Auditee 2026 Rev 1');

        $this->putJson('/assessment/'.$evaluation->encrypted_id.'/self-assessment/evidence/'.$assessorEvidence->id, [
            'judul_dokumen' => 'Diubah Auditee',
        ])->assertForbidden();

        $this->postJson('/assessment/'.$evaluation->encrypted_id.'/save', [])
            ->assertForbidden();

        // Auditee saves draft and submits for assigned EDM01 activity 101.
        $this->postJson('/assessment/'.$evaluation->encrypted_id.'/self-assessment/submit', [
            'assessmentData' => [
                'EDM01' => [2 => ['activities' => [101 => 0.7]]],
            ],
            'notes' => [
                101 => 'Catatan self-assessment auditee',
            ],
            'evidence' => [
                101 => 'SOP Auditee 2026 Rev 1',
            ],
            'evidenceNames' => [
                101 => ['SOP Auditee 2026 Rev 1'],
            ],
        ])->assertOk()->assertJsonPath('status', SelfAssessmentAssignment::STATUS_SUBMITTED);

        $this->getJson('/assessment/'.$evaluation->encrypted_id.'/self-assessment/load')
            ->assertOk()
            ->assertJsonPath('data.activityData.101.level_achieved', 'L')
            ->assertJsonPath('data.activityData.101.evidence', 'SOP Auditee 2026 Rev 1')
            ->assertJsonPath('data.activityData.101.notes', 'Catatan self-assessment auditee')
            ->assertJsonPath('data.notes.101', 'Catatan self-assessment auditee');

        $this->assertDatabaseHas('trs_self_assessment_entries', [
            'eval_id' => $evaluation->eval_id,
            'user_id' => $auditee->id,
            'activity_id' => 101,
            'level_achieved' => 'L',
            'evidence' => 'SOP Auditee 2026 Rev 1',
            'notes' => 'Catatan self-assessment auditee',
        ]);

        // Official trs_activityeval must NOT have activity 101 yet.
        $this->assertDatabaseMissing('trs_activityeval', [
            'eval_id' => $evaluation->eval_id,
            'activity_id' => 101,
        ]);
    }

    public function test_assessor_can_review_and_adopt_self_assessment_without_purging_other_gamos_and_respects_finished_lock(): void
    {
        $admin = $this->makeUser('admin@example.com', UserRole::Admin, null, [1]);
        $assessor = $this->makeUser('assessor@example.com', UserRole::User, UserAccessProfile::Assessor, [1]);
        $auditee = $this->makeUser('auditee@example.com', UserRole::User, UserAccessProfile::Viewer, [1]);
        $evaluation = $this->makeEvaluation($assessor->id, 1, '2026', ['EDM01', 'APO12', 'BAI01']);

        TrsActivityeval::create([
            'eval_id' => $evaluation->eval_id,
            'activity_id' => 201,
            'level_achieved' => 'F',
            'notes' => 'Tetap ada',
        ]);
        TrsActivityeval::create([
            'eval_id' => $evaluation->eval_id,
            'activity_id' => 101,
            'level_achieved' => 'P',
            'notes' => 'Catatan resmi assessor',
        ]);

        // Admin can also see Manage Assessment directory with Assign button.
        $this->actingAs($admin)
            ->get('/admin/assessments')
            ->assertOk()
            ->assertSee('Assign');

        MstEvidence::create([
            'eval_id' => $evaluation->eval_id,
            'organization_id' => 1,
            'judul_dokumen' => 'Dokumen Kebijakan',
            'link' => 'https://docs.example.test/kebijakan',
        ]);
        MstEvidence::create([
            'eval_id' => $evaluation->eval_id,
            'organization_id' => 1,
            'judul_dokumen' => 'Daftar Risiko TI',
            'link' => 'javascript:alert(1)',
        ]);

        $this->actingAs($assessor)->post('/assessment/assignments', [
            'organization_id' => 1,
            'eval_id' => $evaluation->eval_id,
            'user_id' => $auditee->id,
            'objective_ids' => ['EDM01', 'APO12'],
        ])->assertRedirect();

        $assignment = SelfAssessmentAssignment::query()->firstOrFail();

        $this->actingAs($auditee)->postJson('/assessment/'.$evaluation->encrypted_id.'/self-assessment/submit', [
            'assessmentData' => [
                'EDM01' => [2 => ['activities' => [101 => 1.0]]],
                'APO12' => [2 => ['activities' => [102 => 0.7]]],
            ],
            'notes' => [
                101 => 'Catatan auditee diabaikan jika assessor sudah isi',
                102 => 'Catatan auditee untuk diadopsi',
            ],
            'evidence' => [
                101 => 'Dokumen Kebijakan',
                102 => 'Daftar Risiko TI',
            ],
        ])->assertOk();

        // Assessor reviews and sees Rating, Evidence, and Notes in separate clean columns.
        $this->actingAs($assessor)
            ->get('/assessment/'.$evaluation->encrypted_id.'/self-assessment/review')
            ->assertOk()
            ->assertSee('Dokumen Kebijakan')
            ->assertSee('Catatan auditee diabaikan jika assessor sudah isi')
            ->assertSee('Catatan auditee untuk diadopsi')
            ->assertSee('EDM01')
            // Pure self-assessment view: split Rating/Evidence/Notes columns, no combined column or official assessor column.
            ->assertSee('<th class="text-center" style="width: 48px;">NO</th>', false)
            ->assertSee('Capability Level')
            ->assertSee('<th class="text-center" style="width: 85px;">Rating</th>', false)
            ->assertSee('<th style="width: 18%;">Evidence</th>', false)
            ->assertSee('<th style="width: 18%;">Notes</th>', false)
            ->assertSee('rating-full', false)
            ->assertSee('rating-high', false)
            ->assertDontSee('Self-Assessment Auditee')
            ->assertDontSee('Nilai Resmi Assessor')
            ->assertDontSee('bg-primary-subtle', false)
            ->assertDontSee('Link Evidence')
            ->assertDontSee('data-evidence-link-toggle', false)
            ->assertSee('id="evidenceDetailPreviewModal"', false)
            ->assertSee('id="evidenceDetailPreviewFrame"', false)
            ->assertSee('class="evidence-detail-trigger"', false)
            ->assertSee('data-evidence-title="Dokumen Kebijakan"', false)
            ->assertSee('https:\/\/docs.example.test\/kebijakan', false)
            ->assertDontSee('href="javascript:alert(1)"', false)
            ->assertSee('js-translate-toggle', false)
            ->assertSee('data-translate', false);

        $this->post('/assessment/'.$evaluation->encrypted_id.'/self-assessment/review/adopt', [
            'assignment_id' => $assignment->id,
            'activity_ids' => [101, 102],
        ])->assertRedirect();

        $this->assertDatabaseHas('trs_activityeval', [
            'eval_id' => $evaluation->eval_id,
            'activity_id' => 101,
            'level_achieved' => 'F',
            'evidence' => 'Dokumen Kebijakan',
            // Existing official Assessor note must remain intact.
            'notes' => 'Catatan resmi assessor',
        ]);
        $this->assertDatabaseHas('trs_activityeval', [
            'eval_id' => $evaluation->eval_id,
            'activity_id' => 102,
            'level_achieved' => 'L',
            'evidence' => 'Daftar Risiko TI',
            // Empty official note picks up Auditee's note on adoption.
            'notes' => 'Catatan auditee untuk diadopsi',
        ]);
        // Unrelated BAI01 official row must NOT be purged.
        $this->assertDatabaseHas('trs_activityeval', [
            'eval_id' => $evaluation->eval_id,
            'activity_id' => 201,
            'level_achieved' => 'F',
            'notes' => 'Tetap ada',
        ]);
        $this->assertNotNull(SelfAssessmentEntry::where('activity_id', 101)->value('adopted_at'));

        // Locking evaluation blocks further Auditee saves & Assessor adoptions.
        $evaluation->status = 'finished';
        $evaluation->save();

        $this->actingAs($auditee)
            ->postJson('/assessment/'.$evaluation->encrypted_id.'/self-assessment/save', [
                'assessmentData' => ['EDM01' => [2 => ['activities' => [101 => 0.4]]]],
            ])
            ->assertForbidden();

        $this->actingAs($assessor)
            ->postJson('/assessment/'.$evaluation->encrypted_id.'/self-assessment/review/adopt', [
                'assignment_id' => $assignment->id,
                'activity_ids' => [101],
            ])
            ->assertForbidden();
    }

    public function test_assessor_sees_collective_auditee_answers_in_assessment_detail_while_each_auditee_sees_only_their_own(): void
    {
        $assessor = $this->makeUser('assessor@example.com', UserRole::User, UserAccessProfile::Assessor, [1]);
        $auditeeA = $this->makeUser('auditee.alpha@example.com', UserRole::User, UserAccessProfile::Viewer, [1]);
        $auditeeB = $this->makeUser('auditee.beta@example.com', UserRole::User, UserAccessProfile::Viewer, [1]);
        $evaluation = $this->makeEvaluation($assessor->id, 1, '2026', ['EDM01', 'APO12']);

        // One GAMO (EDM01) can be filled by several auditees.
        MstEvidence::create([
            'eval_id' => null,
            'organization_id' => 1,
            'judul_dokumen' => 'SOP Alpha',
            'link' => 'https://drive.example.test/sop-alpha',
        ]);
        MstEvidence::create([
            'eval_id' => $evaluation->eval_id,
            'organization_id' => 1,
            'judul_dokumen' => 'Dokumen Unsafe Link',
            'link' => 'javascript:alert(2)',
        ]);

        $this->actingAs($assessor);
        foreach ([[$auditeeA, ['EDM01']], [$auditeeB, ['EDM01', 'APO12']]] as [$auditee, $gamos]) {
            $this->post('/assessment/assignments', [
                'organization_id' => 1,
                'eval_id' => $evaluation->eval_id,
                'user_id' => $auditee->id,
                'objective_ids' => $gamos,
            ])->assertRedirect()->assertSessionHasNoErrors();
        }

        $this->actingAs($auditeeA)->postJson('/assessment/'.$evaluation->encrypted_id.'/self-assessment/submit', [
            'assessmentData' => ['EDM01' => [2 => ['activities' => [101 => 1.0]]]],
            'evidence' => [101 => "SOP Alpha\nDokumen Unsafe Link"],
            'evidenceNames' => [101 => ['SOP Alpha', 'Dokumen Unsafe Link']],
            'notes' => [101 => 'Catatan Alpha'],
        ])->assertOk();

        $this->actingAs($auditeeB)->postJson('/assessment/'.$evaluation->encrypted_id.'/self-assessment/save', [
            'assessmentData' => [
                'EDM01' => [2 => ['activities' => [101 => 0.4]]],
            ],
            'evidence' => [101 => 'Kebijakan Beta'],
            'evidenceNames' => [101 => ['Kebijakan Beta']],
            'notes' => [
                101 => 'Catatan Beta',
                // Auditee can also leave a note-only entry without rating or evidence.
                102 => 'Catatan khusus APO12 tanpa rating',
            ],
        ])->assertOk();

        // Assessor sees every auditee's rating, evidence, and notes per activity inside assessment detail.
        $this->actingAs($assessor)
            ->get('/assessment/'.$evaluation->encrypted_id)
            ->assertOk()
            ->assertSee('Jawaban Self-Assessment Auditee')
            ->assertSee('Jawaban Auditee')
            ->assertSee('Show Auditee')
            ->assertSee('assessment-table auditee-hidden', false)
            ->assertSee('auditee-subgrid-head', false)
            ->assertSee('auditee-rating-cell rating-full', false)
            ->assertSee('auditee-rating-cell rating-medium', false)
            ->assertSee('Auditee.alpha')
            ->assertSee('Auditee.beta')
            ->assertSee('SOP Alpha')
            ->assertSee('Kebijakan Beta')
            ->assertSee('Catatan Alpha')
            ->assertSee('Catatan Beta')
            ->assertSee('Catatan khusus APO12 tanpa rating')
            ->assertSee('auditee-avatar auditee-color-', false)
            ->assertDontSee('Link Evidence')
            ->assertDontSee('toggle-evidence-links', false)
            ->assertSee('id="evidenceDetailPreviewModal"', false)
            ->assertSee('id="evidenceDetailPreviewFrame"', false)
            ->assertSee('button.evidence-detail-trigger:not(.btn)', false)
            ->assertSee('id="auditeeApplyConfirmModal"', false)
            ->assertSee('id="auditeeApplyConfirmBtn"', false)
            ->assertSee('Konfirmasi Pakai Jawaban Auditee')
            ->assertSee('confirmAuditeeApply', false)
            ->assertSee('clearAuditeeAnswer', false)
            ->assertSee('syncAuditeeApplyButtons', false)
            ->assertSee('auditee-view-btn', false)
            ->assertSee('auditee-apply-btn', false)
            ->assertSee('>Lihat<', false)
            ->assertSee('>Pakai<', false)
            ->assertSee('data-evidence-title="SOP Alpha"', false)
            ->assertSee('data-evidence-title="Dokumen Unsafe Link"', false)
            ->assertSee('data-evidence-title="Kebijakan Beta"', false)
            ->assertSee('data-notes="Catatan Alpha"', false)
            ->assertSee('data-notes="Catatan Beta"', false)
            ->assertSee('https:\/\/drive.example.test\/sop-alpha', false)
            ->assertSee('id="toggle-recap-auditee" checked', false)
            ->assertSee('Tampilkan versi auditee')
            ->assertDontSee('id="toggle-recap-assessor"', false)
            ->assertSee('"rating_string":"2F"', false)
            ->assertSee('"rating_string":"2P"', false)
            ->assertSee('"value_label":"1.33"', false)
            ->assertDontSee('auditor-note-column', false)
            ->assertDontSee('href="javascript:alert(2)"', false)
            ->assertDontSee('auditee-consensus', false);

        // Answers are suggestions only: nothing reaches the official evaluation until the Assessor saves.
        $this->assertDatabaseMissing('trs_activityeval', ['eval_id' => $evaluation->eval_id]);

        // Each auditee only loads their own answers, while Summary Result exposes read-only peer GAMO progress without leaking peer notes/evidence.
        $this->actingAs($auditeeA)
            ->getJson('/assessment/'.$evaluation->encrypted_id.'/self-assessment/load')
            ->assertOk()
            ->assertJsonPath('data.activityData.101.level_achieved', 'F')
            ->assertJsonPath('data.activityData.101.evidence', "SOP Alpha\nDokumen Unsafe Link")
            ->assertJsonPath('data.activityData.101.notes', 'Catatan Alpha')
            ->assertJsonMissingPath('data.activityData.102');

        $this->actingAs($auditeeA)
            ->get('/assessment/'.$evaluation->encrypted_id.'/self-assessment')
            ->assertOk()
            ->assertSee('id="toggle-recap-other-auditees" checked', false)
            ->assertSee('Tampilkan auditee lain')
            ->assertSee('window.OTHER_AUDITEE_SUMMARY_ROWS =', false)
            ->assertSee('"user_name":"Auditee.beta"', false)
            ->assertDontSee('Kebijakan Beta')
            ->assertDontSee('Catatan Beta')
            ->assertDontSee('Catatan khusus APO12 tanpa rating');

        // A read-only auditee opening the official detail page never sees other auditees' answers.
        $this->actingAs($auditeeA)
            ->get('/assessment/'.$evaluation->encrypted_id)
            ->assertOk()
            ->assertDontSee('Jawaban Self-Assessment Auditee')
            ->assertDontSee('id="toggle-recap-auditee"', false)
            ->assertDontSee('Tampilkan versi auditee')
            ->assertDontSee('Kebijakan Beta')
            ->assertDontSee('Catatan Beta');
    }

    public function test_auditee_sees_readonly_auditor_notes_only_for_assigned_gamos(): void
    {
        $assessor = $this->makeUser('assessor@example.com', UserRole::User, UserAccessProfile::Assessor, [1]);
        $auditee = $this->makeUser('auditee@example.com', UserRole::User, UserAccessProfile::Viewer, [1]);
        $evaluation = $this->makeEvaluation($assessor->id, 1, '2026', ['EDM01', 'APO12', 'BAI01']);

        // Assessor writes notes on assigned GAMOs (plain text and legacy JSON format) plus an unassigned GAMO.
        TrsActivityeval::create([
            'eval_id' => $evaluation->eval_id,
            'activity_id' => 101,
            'level_achieved' => 'P',
            'notes' => 'Tambahkan evidence terkait pelaksanaan design factor.',
        ]);
        TrsActivityeval::create([
            'eval_id' => $evaluation->eval_id,
            'activity_id' => 102,
            'level_achieved' => null,
            'notes' => json_encode(['note' => 'Lampirkan bukti manajemen risiko tahun berjalan.']),
        ]);
        TrsActivityeval::create([
            'eval_id' => $evaluation->eval_id,
            'activity_id' => 201,
            'level_achieved' => 'F',
            'notes' => 'Catatan rahasia BAI01 yang tidak ditugaskan',
        ]);

        $this->actingAs($assessor)->post('/assessment/assignments', [
            'organization_id' => 1,
            'eval_id' => $evaluation->eval_id,
            'user_id' => $auditee->id,
            'objective_ids' => ['EDM01', 'APO12'],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $response = $this->actingAs($auditee)
            ->get('/assessment/'.$evaluation->encrypted_id.'/self-assessment')
            ->assertOk()
            ->assertSee('Rating Auditee')
            ->assertSee('Rating Auditor')
            ->assertSee('Notes Auditor')
            ->assertSee('Hide Auditor')
            ->assertSee('data-column-toggle="auditor"', false)
            ->assertSee('id="toggle-auditor-column" checked', false)
            ->assertSee('Tambahkan evidence terkait pelaksanaan design factor.')
            ->assertSee('Lampirkan bukti manajemen risiko tahun berjalan.')
            ->assertSee('id="toggle-recap-assessor" checked', false)
            ->assertSee('Tampilkan nilai auditor')
            ->assertSee('window.ASSESSOR_GAMO_SCORES =', false)
            ->assertSee('"EDM01":{"objective_id":"EDM01","status_label":"Draft","filled_count":1,"rated_count":1,"total_activities":1,"has_progress":true,"level":1,"value_label":"1.33","rating_string":"2P"}', false)
            ->assertDontSee('"BAI01":', false)
            ->assertDontSee('Catatan rahasia BAI01 yang tidak ditugaskan');

        // Auditor rating and notes are rendered in read-only cells, not as editable controls.
        $dom = new \DOMDocument();
        @$dom->loadHTML($response->getContent());
        $xpath = new \DOMXPath($dom);

        $auditorNoteCells = $xpath->query('//td[contains(concat(" ", normalize-space(@class), " "), " auditor-note-cell ")]');
        $auditorRatingCells = $xpath->query('//td[contains(concat(" ", normalize-space(@class), " "), " auditor-rating-cell ")]');
        $this->assertGreaterThanOrEqual(2, $auditorNoteCells->length);
        $this->assertGreaterThanOrEqual(2, $auditorRatingCells->length);
        $this->assertSame(0, $xpath->query('//td[contains(@class, "auditor-column")]//textarea | //td[contains(@class, "auditor-column")]//input | //td[contains(@class, "auditor-column")]//select')->length);
        $this->assertGreaterThanOrEqual(1, $xpath->query('//td[contains(@class, "auditor-rating-cell")]//span[contains(text(), "Partially")]')->length);
    }

    public function test_assessor_sets_auditees_per_gamo_from_user_checklist(): void
    {
        $assessor = $this->makeUser('assessor@example.com', UserRole::User, UserAccessProfile::Assessor, [1]);
        $alpha = $this->makeUser('alpha@example.com', UserRole::User, UserAccessProfile::Viewer, [1]);
        $beta = $this->makeUser('beta@example.com', UserRole::User, UserAccessProfile::Viewer, [1]);
        $outsider = $this->makeUser('outsider@example.com', UserRole::User, UserAccessProfile::Viewer, [3]);
        $evaluation = $this->makeEvaluation($assessor->id, 1, '2026', ['EDM01', 'APO12']);

        $this->actingAs($assessor);
        $sync = fn (string $gamo, array $userIds) => $this->postJson('/assessment/assignments/gamo', [
            'organization_id' => 1,
            'eval_id' => $evaluation->eval_id,
            'objective_id' => $gamo,
            'user_ids' => $userIds,
        ]);
        $gamosOf = fn (User $user): array => SelfAssessmentAssignment::query()
            ->where('eval_id', $evaluation->eval_id)
            ->where('user_id', $user->id)
            ->first()?->objectiveIds() ?? [];

        // One GAMO, several auditees; the response carries the refreshed board context.
        $sync('EDM01', [$alpha->id, $beta->id])
            ->assertOk()
            ->assertJsonPath('data.scopes.0.name', 'Scope Utama')
            ->assertJsonPath('data.scopes.0.gamo_count', 2)
            ->assertJsonCount(2, 'data.assignments');
        $sync('APO12', [$alpha->id])->assertOk();
        $this->assertSame(['APO12', 'EDM01'], $gamosOf($alpha));
        $this->assertSame(['EDM01'], $gamosOf($beta));

        // Unchecking a user removes only that GAMO; an assignment with no GAMO left is revoked.
        $sync('EDM01', [$beta->id])->assertOk();
        $this->assertSame(['APO12'], $gamosOf($alpha));
        $sync('APO12', [])->assertOk();
        $this->assertDatabaseMissing('trs_self_assessment_assignments', ['user_id' => $alpha->id]);
        $this->assertSame(['EDM01'], $gamosOf($beta));

        // Users outside the organization and GAMO outside the scope are rejected.
        $sync('EDM01', [$beta->id, $outsider->id])->assertUnprocessable()->assertJsonValidationErrors('user_ids');
        $sync('BAI01', [$beta->id])->assertUnprocessable()->assertJsonValidationErrors('objective_id');
        $this->assertSame(['EDM01'], $gamosOf($beta));

        // Pending accounts (no organization yet) are never offered as candidates.
        $pending = $this->makeUser('pending@example.com', UserRole::User, UserAccessProfile::Viewer, []);
        $admin = $this->makeUser('admin@example.com', UserRole::Admin, null, [1]);
        $candidateIds = collect(
            $this->actingAs($admin)
                ->getJson('/assessment/assignments/context?organization_id=1&eval_id='.$evaluation->eval_id)
                ->assertOk()
                ->json('data.users')
        )->pluck('id')->all();
        $this->assertContains($outsider->id, $candidateIds);
        $this->assertNotContains($pending->id, $candidateIds);

        // Picker rows read "nama - email - role"; COBIT 2019 roles come along when the user has them.
        DB::table('mst_roles')->insert(['role_id' => 7, 'role' => 'Chief Information Officer']);
        DB::table('trs_usercobitrole')->insert(['user_id' => $beta->id, 'role_id' => 7]);
        $betaRow = collect(
            $this->getJson('/assessment/assignments/context?organization_id=1&eval_id='.$evaluation->eval_id)->json('data.users')
        )->firstWhere('id', $beta->id);
        $this->assertSame('Auditee', $betaRow['access_profile_label']);
        $this->assertSame(['Chief Information Officer'], $betaRow['cobit_roles']);
    }

    public function test_create_modal_offers_reusable_scopes_from_accessible_assessments_in_user_organizations(): void
    {
        $assessor = $this->makeUser('assessor@example.com', UserRole::User, UserAccessProfile::Assessor, [1]);
        $firstEval = $this->makeEvaluation($assessor->id, 1, '2025', ['EDM01', 'APO12']);

        // A scope stored as a whole domain (BAI) is offered as its GAMO codes.
        $domainScopeId = DB::table('trs_scoping')->insertGetId([
            'eval_id' => $firstEval->eval_id,
            'nama_scope' => 'Domain BAI',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('trs_evaldetail')->insert([
            'eval_id' => $firstEval->eval_id,
            'scoping_id' => $domainScopeId,
            'domain_id' => 'BAI',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // The same scope reused on a later assessment appears once.
        $this->makeEvaluation($assessor->id, 1, '2026', ['APO12', 'EDM01']);

        // Scopes from another organization are never offered.
        $otherOwner = $this->makeUser('other-assessor@example.com', UserRole::User, UserAccessProfile::Assessor, [2]);
        $otherEval = $this->makeEvaluation($otherOwner->id, 2, '2026', ['MEA01']);
        DB::table('trs_scoping')->where('eval_id', $otherEval->eval_id)->update(['nama_scope' => 'Scope Beta']);

        $library = collect(app(\App\Services\Assessment\List\AssessmentListService::class)->getIndexData($assessor)['scopeLibrary'])
            ->mapWithKeys(fn (array $scope): array => [$scope['nama_scope'] => $scope['gamos']])
            ->sortKeys()
            ->all();

        $this->assertSame([
            'Domain BAI' => ['BAI01'],
            'Scope Utama' => ['APO12', 'EDM01'],
        ], $library);

        $this->actingAs($assessor)
            ->get('/assessment')
            ->assertOk()
            ->assertSee('Pilih Scope')
            ->assertDontSee('Target Domain')
            ->assertSee('"nama_scope":"Scope Utama"', false)
            ->assertDontSee('Scope Beta');
    }

    public function test_per_gamo_progress_colors_track_unlocked_levels_in_auditee_board_and_assessment_workspace(): void
    {
        $assessor = $this->makeUser('assessor@example.com', UserRole::User, UserAccessProfile::Assessor, [1]);
        $auditeeA = $this->makeUser('auditee.alpha@example.com', UserRole::User, UserAccessProfile::Viewer, [1]);
        $auditeeB = $this->makeUser('auditee.beta@example.com', UserRole::User, UserAccessProfile::Viewer, [1]);

        // Add a Level 3 activity under EDM01 so achieving 'F' on Level 2 unlocks Level 3.
        DB::table('mst_activities')->insert([
            ['activity_id' => 103, 'practice_id' => 'EDM01.01', 'description' => 'Monitor governance Level 3', 'capability_lvl' => 3],
        ]);

        $evaluation = $this->makeEvaluation($assessor->id, 1, '2026', ['EDM01', 'APO12']);

        $this->actingAs($assessor);
        $this->post('/assessment/assignments', [
            'organization_id' => 1,
            'eval_id' => $evaluation->eval_id,
            'user_id' => $auditeeA->id,
            'objective_ids' => ['EDM01', 'APO12'],
        ])->assertRedirect();
        $this->post('/assessment/assignments', [
            'organization_id' => 1,
            'eval_id' => $evaluation->eval_id,
            'user_id' => $auditeeB->id,
            'objective_ids' => ['APO12'],
        ])->assertRedirect();

        // Auditee A rates EDM01 Level 2 as 'F' -> unlocks Level 3 (1/2 in_progress), leaves APO12 unrated (0/1 not_started).
        $this->actingAs($auditeeA)->postJson('/assessment/'.$evaluation->encrypted_id.'/self-assessment/save', [
            'assessmentData' => [
                'EDM01' => [2 => ['activities' => [101 => 1.0]]],
            ],
        ])->assertOk();

        // Auditee B rates APO12 Level 2 as 'L' -> only Level 2 unlocked => 1/1 complete.
        $this->actingAs($auditeeB)->postJson('/assessment/'.$evaluation->encrypted_id.'/self-assessment/submit', [
            'assessmentData' => [
                'APO12' => [2 => ['activities' => [102 => 2 / 3]]],
            ],
        ])->assertOk();

        $officialHtml = $this->actingAs($assessor)
            ->get('/assessment/'.$evaluation->encrypted_id)
            ->assertOk()
            ->assertSee('id="gamo-tracker-summary"', false)
            ->assertSee('id="gamo-progress-badge-EDM01"', false)
            ->assertSee('id="level-progress-EDM01-2"', false)
            ->assertSee('id="level-progress-EDM01-3"', false)
            ->getContent();

        $dom = new \DOMDocument();
        @$dom->loadHTML($officialHtml);
        $xpath = new \DOMXPath($dom);

        $edmPartialPills = $xpath->query('//table[contains(@class, "auditee-board-table")]//button[contains(@class, "gamo-status-in-progress") and @data-jump-gamo="EDM01"]');
        $apoNotStartedPills = $xpath->query('//table[contains(@class, "auditee-board-table")]//button[contains(@class, "gamo-status-not-started") and @data-jump-gamo="APO12"]');
        $apoCompletePills = $xpath->query('//table[contains(@class, "auditee-board-table")]//button[contains(@class, "gamo-status-complete") and @data-jump-gamo="APO12"]');

        $this->assertSame(1, $edmPartialPills->length);
        $this->assertStringContainsString('1/2', $edmPartialPills->item(0)->textContent);

        $this->assertSame(1, $apoNotStartedPills->length);
        $this->assertStringContainsString('0/1', $apoNotStartedPills->item(0)->textContent);

        $this->assertSame(1, $apoCompletePills->length);
        $this->assertStringContainsString('1/1 ✓', $apoCompletePills->item(0)->textContent);

        // Auditee self-assessment workspace includes live per-GAMO banner pills and toolbar tracker.
        $this->actingAs($auditeeA)
            ->get('/assessment/'.$evaluation->encrypted_id.'/self-assessment')
            ->assertOk()
            ->assertSee('data-gamo-badge="EDM01"', false)
            ->assertSee('data-gamo-badge="APO12"', false)
            ->assertSee('id="gamo-tracker-summary"', false)
            ->assertSee('id="gamo-progress-badge-EDM01"', false);
    }

    public function test_auditee_board_includes_gamo_by_user_matrix_covering_all_scope_gamos_and_completion_counts(): void
    {
        $assessor = $this->makeUser('assessor@example.com', UserRole::User, UserAccessProfile::Assessor, [1]);
        $auditeeA = $this->makeUser('auditee.alpha@example.com', UserRole::User, UserAccessProfile::Viewer, [1]);
        $auditeeB = $this->makeUser('auditee.beta@example.com', UserRole::User, UserAccessProfile::Viewer, [1]);

        // Scope has EDM01, APO12, and BAI01; BAI01 stays unassigned to verify uncovered GAMOs appear in matrix.
        $evaluation = $this->makeEvaluation($assessor->id, 1, '2026', ['EDM01', 'APO12', 'BAI01']);

        $this->actingAs($assessor);
        $this->post('/assessment/assignments', [
            'organization_id' => 1,
            'eval_id' => $evaluation->eval_id,
            'user_id' => $auditeeA->id,
            'objective_ids' => ['EDM01', 'APO12'],
        ])->assertRedirect();
        $this->post('/assessment/assignments', [
            'organization_id' => 1,
            'eval_id' => $evaluation->eval_id,
            'user_id' => $auditeeB->id,
            'objective_ids' => ['EDM01'],
        ])->assertRedirect();

        // Auditee A finishes EDM01 (1/1) and leaves APO12 unrated (0/1).
        $this->actingAs($auditeeA)->postJson('/assessment/'.$evaluation->encrypted_id.'/self-assessment/save', [
            'assessmentData' => [
                'EDM01' => [2 => ['activities' => [101 => 1.0]]],
            ],
        ])->assertOk();

        // Auditee B finishes EDM01 (1/1).
        $this->actingAs($auditeeB)->postJson('/assessment/'.$evaluation->encrypted_id.'/self-assessment/submit', [
            'assessmentData' => [
                'EDM01' => [2 => ['activities' => [101 => 2 / 3]]],
            ],
        ])->assertOk();

        $html = $this->actingAs($assessor)
            ->get('/assessment/'.$evaluation->encrypted_id)
            ->assertOk()
            ->assertSee('id="auditee-tab-per-user"', false)
            ->assertSee('id="auditee-tab-gamo-matrix"', false)
            ->assertSee('Matriks GAMO × User')
            ->assertSee('id="auditee-panel-gamo-matrix"', false)
            ->assertSee('All (Tertinggi)')
            ->assertSee('id="btn-recap-auditee-highest"', false)
            ->assertSee('id="btn-diagram-toggle-auditee"', false)
            ->assertSee('id="diagram-auditee-maturity-value"', false)
            ->assertSee('Self-Assessment Auditee (Tertinggi)')
            ->getContent();

        $dom = new \DOMDocument();
        @$dom->loadHTML($html);
        $xpath = new \DOMXPath($dom);

        // Matrix panel starts hidden while Per Auditee tab is selected.
        $matrixPanel = $xpath->query('//*[@id="auditee-panel-gamo-matrix"]')->item(0);
        $this->assertNotNull($matrixPanel);
        $this->assertTrue($matrixPanel->hasAttribute('hidden'));

        // All 3 scope GAMOs appear in COBIT domain order: EDM01, APO12, BAI01.
        $rowButtons = $xpath->query('//table[contains(@class, "gamo-matrix-table")]/tbody/tr/th[1]//button[@data-jump-gamo]');
        $rowCodes = [];
        foreach ($rowButtons as $btn) {
            $rowCodes[] = trim($btn->getAttribute('data-jump-gamo'));
        }
        $this->assertSame(['EDM01', 'APO12', 'BAI01'], $rowCodes);

        $rows = $xpath->query('//table[contains(@class, "gamo-matrix-table")]/tbody/tr');
        $this->assertSame(3, $rows->length);

        // Row 1 (EDM01): Auditee A is Draft (1/1 - 2F without ✓), Auditee B is Submitted (✓ 1/1 - 2L), Jumlah = 1/2.
        $edmRow = $rows->item(0);
        $edmInProgressPills = $xpath->query('.//span[contains(@class, "gamo-status-in-progress")]', $edmRow);
        $edmCompletePills = $xpath->query('.//span[contains(@class, "gamo-status-complete")]', $edmRow);
        $this->assertSame(1, $edmInProgressPills->length);
        $this->assertSame(1, $edmCompletePills->length);
        $this->assertSame('1/1 - 2F', trim(preg_replace('/\s+/', ' ', $edmInProgressPills->item(0)->textContent)));
        $this->assertSame('✓ 1/1 - 2L', trim(preg_replace('/\s+/', ' ', $edmCompletePills->item(0)->textContent)));
        $edmTotal = preg_replace('/\s+/', '', $xpath->query('./td[contains(@class, "gamo-matrix-total-cell")]', $edmRow)->item(0)->textContent);
        $this->assertSame('1/2', $edmTotal);
        $edmAll = trim(preg_replace('/\s+/', ' ', $xpath->query('./td[contains(@class, "gamo-matrix-all-cell")]', $edmRow)->item(0)->textContent));
        $this->assertSame('2 · 2F Range: 2L – 2F', $edmAll);

        // Row 2 (APO12): Auditee A 0/1 not_started (without 0N suffix), Auditee B unassigned, All = 0, Jumlah = 0/1.
        $apoRow = $rows->item(1);
        $apoNotStartedPills = $xpath->query('.//span[contains(@class, "gamo-status-not-started")]', $apoRow);
        $this->assertSame(1, $apoNotStartedPills->length);
        $this->assertSame('0/1', trim(preg_replace('/\s+/', ' ', $apoNotStartedPills->item(0)->textContent)));
        $this->assertSame(1, $xpath->query('./td[contains(@class, "is-unassigned")]', $apoRow)->length);
        $apoAll = trim(preg_replace('/\s+/', ' ', $xpath->query('./td[contains(@class, "gamo-matrix-all-cell")]', $apoRow)->item(0)->textContent));
        $this->assertSame('0', $apoAll);
        $apoTotal = preg_replace('/\s+/', '', $xpath->query('./td[contains(@class, "gamo-matrix-total-cell")]', $apoRow)->item(0)->textContent);
        $this->assertSame('0/1', $apoTotal);

        // Row 3 (BAI01): both unassigned, All = 0, Jumlah = —.
        $baiRow = $rows->item(2);
        $this->assertSame(2, $xpath->query('./td[contains(@class, "is-unassigned")]', $baiRow)->length);
        $baiAll = trim(preg_replace('/\s+/', ' ', $xpath->query('./td[contains(@class, "gamo-matrix-all-cell")]', $baiRow)->item(0)->textContent));
        $this->assertSame('0', $baiAll);
        $baiTotal = trim(preg_replace('/\s+/', ' ', $xpath->query('./td[contains(@class, "gamo-matrix-total-cell")]', $baiRow)->item(0)->textContent));
        $this->assertSame('—', $baiTotal);

        // Column headers: All (Tertinggi) sits directly to the left of the first Auditee column.
        $headers = $xpath->query('//table[contains(@class, "gamo-matrix-table")]/thead/tr/th');
        $this->assertSame(5, $headers->length);
        $this->assertSame('GAMO', trim($headers->item(0)->textContent));
        $this->assertSame('All (Tertinggi)', trim($headers->item(1)->textContent));
        $this->assertStringContainsString('Auditee.alpha', trim($headers->item(2)->textContent));
        $this->assertStringContainsString('Auditee.beta', trim($headers->item(3)->textContent));
        $this->assertSame('Jumlah', trim($headers->item(4)->textContent));

        // Footer totals: All avg = Rata-rata: 0.67, Auditee A (Draft) = 0/2, Auditee B (Submitted) = 1/1, total submitted = 1.
        $footerCells = $xpath->query('//table[contains(@class, "gamo-matrix-table")]/tfoot/tr/td');
        $this->assertSame(4, $footerCells->length);
        $this->assertSame('Rata-rata: 0.67', trim(preg_replace('/\s+/', ' ', $footerCells->item(0)->textContent)));
        $this->assertSame('0/2', preg_replace('/\s+/', '', $footerCells->item(1)->textContent));
        $this->assertSame('1/1', preg_replace('/\s+/', '', $footerCells->item(2)->textContent));
        $this->assertSame('1', trim($footerCells->item(3)->textContent));
    }

    public function test_matrix_checkmark_tracks_submitted_status_even_when_partially_rated(): void
    {
        $assessor = $this->makeUser('assessor@example.com', UserRole::User, UserAccessProfile::Assessor, [1]);
        $auditeeDraftFull = $this->makeUser('auditee.draft@example.com', UserRole::User, UserAccessProfile::Viewer, [1]);
        $auditeeSubmittedPartial = $this->makeUser('auditee.partial@example.com', UserRole::User, UserAccessProfile::Viewer, [1]);

        DB::table('mst_activities')->insert([
            ['activity_id' => 103, 'practice_id' => 'EDM01.01', 'description' => 'Monitor governance Level 3', 'capability_lvl' => 3],
        ]);

        $evaluation = $this->makeEvaluation($assessor->id, 1, '2026', ['EDM01', 'APO12']);

        $this->actingAs($assessor);
        $this->post('/assessment/assignments', [
            'organization_id' => 1,
            'eval_id' => $evaluation->eval_id,
            'user_id' => $auditeeDraftFull->id,
            'objective_ids' => ['APO12'],
        ])->assertRedirect();
        $this->post('/assessment/assignments', [
            'organization_id' => 1,
            'eval_id' => $evaluation->eval_id,
            'user_id' => $auditeeSubmittedPartial->id,
            'objective_ids' => ['EDM01'],
        ])->assertRedirect();

        // Auditee Draft fills 100% of APO12 (1/1) in Draft without submitting => NO checkmark (1/1 - 2F, amber).
        $this->actingAs($auditeeDraftFull)->postJson('/assessment/'.$evaluation->encrypted_id.'/self-assessment/save', [
            'assessmentData' => [
                'APO12' => [2 => ['activities' => [102 => 1.0]]],
            ],
        ])->assertOk();

        // Auditee Partial fills only Level 2 of EDM01 (unlocking Level 3 => 1/2) and clicks Submit => GETS ✓ (✓ 1/2 - 2F).
        $this->actingAs($auditeeSubmittedPartial)->postJson('/assessment/'.$evaluation->encrypted_id.'/self-assessment/submit', [
            'assessmentData' => [
                'EDM01' => [2 => ['activities' => [101 => 1.0]]],
            ],
        ])->assertOk();

        $html = $this->actingAs($assessor)
            ->get('/assessment/'.$evaluation->encrypted_id)
            ->assertOk()
            ->getContent();

        $dom = new \DOMDocument();
        @$dom->loadHTML($html);
        $xpath = new \DOMXPath($dom);

        $rows = $xpath->query('//table[contains(@class, "gamo-matrix-table")]/tbody/tr');
        $edmRow = $rows->item(0);
        $apoRow = $rows->item(1);

        $edmSubmittedPills = $xpath->query('.//span[contains(@class, "gamo-status-complete")]', $edmRow);
        $this->assertSame(1, $edmSubmittedPills->length);
        $this->assertSame('✓ 1/2 - 2F', trim(preg_replace('/\s+/', ' ', $edmSubmittedPills->item(0)->textContent)));

        $apoDraftPills = $xpath->query('.//span[contains(@class, "gamo-status-in-progress")]', $apoRow);
        $this->assertSame(1, $apoDraftPills->length);
        $this->assertSame('1/1 - 2F', trim(preg_replace('/\s+/', ' ', $apoDraftPills->item(0)->textContent)));
        $this->assertSame(0, $xpath->query('.//span[contains(@class, "gamo-status-complete")]', $apoRow)->length);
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

        Schema::create('trs_practroles', function (Blueprint $table): void {
            $table->string('practice_id');
            $table->unsignedBigInteger('role_id');
            $table->string('r_a')->nullable();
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

        Schema::create('trs_summaryreport', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('eval_id');
            $table->string('objective_id');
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
    }

    private function seedPermissionsAndCobitMasterData(): void
    {
        foreach (PermissionCatalog::all() as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        $adminRole = Role::findOrCreate(UserRole::Admin->value, 'web');
        $adminRole->syncPermissions(PermissionCatalog::all());
        Role::findOrCreate(UserRole::User->value, 'web');

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach ([
            ['organization_id' => 1, 'organization_name' => 'PT Alpha'],
            ['organization_id' => 2, 'organization_name' => 'PT Beta'],
            ['organization_id' => 3, 'organization_name' => 'PT Gamma'],
        ] as $org) {
            MstOrganization::create($org);
        }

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
            ['activity_id' => 102, 'practice_id' => 'APO12.01', 'description' => 'Collect risk data', 'capability_lvl' => 2],
            ['activity_id' => 201, 'practice_id' => 'BAI01.01', 'description' => 'Maintain program standards', 'capability_lvl' => 2],
        ]);
    }

    public function test_auditee_sees_readonly_peer_progress_board_with_gamo_matrix_and_no_private_data(): void
    {
        $assessor = $this->makeUser('assessor@example.com', UserRole::User, UserAccessProfile::Assessor, [1]);
        $auditeeA = $this->makeUser('auditee.alpha@example.com', UserRole::User, UserAccessProfile::Viewer, [1]);
        $auditeeB = $this->makeUser('auditee.beta@example.com', UserRole::User, UserAccessProfile::Viewer, [1]);
        $auditeeC = $this->makeUser('auditee.gamma@example.com', UserRole::User, UserAccessProfile::Viewer, [1]);

        // Scope has EDM01, APO12, and BAI01. Auditee A has EDM01+APO12; Auditee B has BAI01; Auditee C has EDM01.
        $evaluation = $this->makeEvaluation($assessor->id, 1, '2026', ['EDM01', 'APO12', 'BAI01']);

        $this->actingAs($assessor);
        $this->post('/assessment/assignments', [
            'organization_id' => 1,
            'eval_id' => $evaluation->eval_id,
            'user_id' => $auditeeA->id,
            'objective_ids' => ['EDM01', 'APO12'],
        ])->assertRedirect();
        $this->post('/assessment/assignments', [
            'organization_id' => 1,
            'eval_id' => $evaluation->eval_id,
            'user_id' => $auditeeB->id,
            'objective_ids' => ['BAI01'],
        ])->assertRedirect();
        $this->post('/assessment/assignments', [
            'organization_id' => 1,
            'eval_id' => $evaluation->eval_id,
            'user_id' => $auditeeC->id,
            'objective_ids' => ['EDM01'],
        ])->assertRedirect();

        // Auditee A finishes EDM01 (1/1) in draft, leaves APO12 unrated (0/1).
        $this->actingAs($auditeeA)->postJson('/assessment/'.$evaluation->encrypted_id.'/self-assessment/save', [
            'assessmentData' => [
                'EDM01' => [2 => ['activities' => [101 => 1.0]]],
            ],
        ])->assertOk();

        // Auditee B submits BAI01 (1/1) with confidential evidence and notes.
        $this->actingAs($auditeeB)->postJson('/assessment/'.$evaluation->encrypted_id.'/self-assessment/submit', [
            'assessmentData' => [
                'BAI01' => [2 => ['activities' => [201 => 1.0]]],
            ],
            'evidence' => [201 => 'Kebijakan Rahasia Beta'],
            'evidenceNames' => [201 => ['Kebijakan Rahasia Beta']],
            'notes' => [201 => 'Catatan Rahasia Beta'],
        ])->assertOk();

        $html = $this->actingAs($auditeeA)
            ->get('/assessment/'.$evaluation->encrypted_id.'/self-assessment')
            ->assertOk()
            ->assertSee('id="auditee-board"', false)
            ->assertSee('Progres Pengisian Auditee')
            ->assertSee('Read-Only')
            ->assertSee('3 auditee')
            ->assertSee('id="auditee-tab-per-user"', false)
            ->assertSee('id="auditee-tab-gamo-matrix"', false)
            ->assertSee('Matriks GAMO × User')
            ->assertSee('Auditee.alpha')
            ->assertSee('Auditee.beta')
            ->assertSee('Auditee.gamma')
            ->assertSee('>Anda<', false)
            ->assertSee('In Progress')
            ->assertSee('Submitted')
            ->assertSee('Assigned')
            // Assessor-only controls must not appear in Self-Assessment Mode.
            ->assertDontSee('Jawaban Self-Assessment Auditee')
            ->assertDontSee('Review per Auditee')
            ->assertDontSee('Kelola Penugasan')
            ->assertDontSee('id="toggle-auditee-column"', false)
            ->assertDontSee('id="btn-recap-auditee-highest"', false)
            ->assertDontSee('id="btn-diagram-toggle-auditee"', false)
            ->assertDontSee('All (Tertinggi)')
            // Peer privacy & unassigned GAMO boundaries must hold.
            ->assertDontSee('auditee.beta@example.com')
            ->assertDontSee('auditee.gamma@example.com')
            ->assertDontSee('Kebijakan Rahasia Beta')
            ->assertDontSee('Catatan Rahasia Beta')
            ->assertDontSee('Maintain program standards')
            ->assertDontSee('"BAI01":', false)
            ->getContent();

        $dom = new \DOMDocument();
        @$dom->loadHTML($html);
        $xpath = new \DOMXPath($dom);

        // No email addresses, objective names, or peer confidential details appear inside #auditee-board.
        $boardNode = $xpath->query('//*[@id="auditee-board"]')->item(0);
        $this->assertNotNull($boardNode);
        $boardHtml = $dom->saveHTML($boardNode);
        $this->assertStringNotContainsString('@example.com', $boardHtml);
        $this->assertStringNotContainsString('Managed Programs', $boardHtml);
        $this->assertStringNotContainsString('Kebijakan Rahasia Beta', $boardHtml);
        $this->assertStringNotContainsString('Catatan Rahasia Beta', $boardHtml);
        $this->assertStringNotContainsString('gamo-matrix-score', $boardHtml);
        $this->assertStringNotContainsString('gamo-matrix-all-cell', $boardHtml);
        $this->assertStringNotContainsString('- 2F', $boardHtml);

        // Exactly one self row and only assigned GAMOs (EDM01, APO12) carry self-sync/jump hooks.
        $selfRows = $xpath->query('//tr[@data-peer-self-row="1"]');
        $this->assertSame(1, $selfRows->length);
        $this->assertStringContainsString('Auditee.alpha', $selfRows->item(0)->textContent);

        $selfPills = $xpath->query('.//*[@data-peer-self-pill]', $selfRows->item(0));
        $selfPillCodes = [];
        foreach ($selfPills as $pill) {
            $selfPillCodes[] = $pill->getAttribute('data-peer-self-pill');
        }
        $this->assertSame(['APO12', 'EDM01'], $selfPillCodes);

        // Unassigned BAI01 in Per Auditee pill list is non-interactive span (no .js-jump-gamo-btn).
        $baiJumpBtnsInBoard = $xpath->query('//*[@id="auditee-board"]//button[contains(@class, "js-jump-gamo-btn") and @data-jump-gamo="BAI01"]');
        $this->assertSame(0, $baiJumpBtnsInBoard->length);

        // Matrix covers all 3 scope GAMOs in COBIT order; only assigned ones are jump buttons.
        $matrixRowLabels = $xpath->query('//table[contains(@class, "gamo-matrix-table")]/tbody/tr/th[1]');
        $this->assertSame(3, $matrixRowLabels->length);
        $matrixCodes = [];
        foreach ($matrixRowLabels as $th) {
            $matrixCodes[] = trim($th->textContent);
        }
        $this->assertSame(['EDM01', 'APO12', 'BAI01'], $matrixCodes);

        // Self matrix cells exist only for Auditee A's assigned GAMOs (EDM01, APO12).
        $selfMatrixCells = $xpath->query('//td[@data-peer-self-matrix-cell]');
        $this->assertSame(2, $selfMatrixCells->length);

        // Matrix Jumlah column: EDM01 = 0/2 (Auditee A Draft, Auditee C Assigned), APO12 = 0/1, BAI01 = 1/1 (Auditee B Submitted).
        $rows = $xpath->query('//table[contains(@class, "gamo-matrix-table")]/tbody/tr');
        $this->assertSame('0/2', preg_replace('/\s+/', '', $xpath->query('./td[contains(@class, "gamo-matrix-total-cell")]', $rows->item(0))->item(0)->textContent));
        $this->assertSame('0/1', preg_replace('/\s+/', '', $xpath->query('./td[contains(@class, "gamo-matrix-total-cell")]', $rows->item(1))->item(0)->textContent));
        $this->assertSame('1/1', preg_replace('/\s+/', '', $xpath->query('./td[contains(@class, "gamo-matrix-total-cell")]', $rows->item(2))->item(0)->textContent));

        // Matrix footer totals: Auditee A (Draft) = 0/2, Auditee B (Submitted) = 1/1, Auditee C = 0/1, grand total = 1.
        $footerCells = $xpath->query('//table[contains(@class, "gamo-matrix-table")]/tfoot/tr/td');
        $this->assertSame(4, $footerCells->length);
        $this->assertSame('0/2', preg_replace('/\s+/', '', $footerCells->item(0)->textContent));
        $this->assertSame('1/1', preg_replace('/\s+/', '', $footerCells->item(1)->textContent));
        $this->assertSame('0/1', preg_replace('/\s+/', '', $footerCells->item(2)->textContent));
        $this->assertSame('1', preg_replace('/\s+/', '', $footerCells->item(3)->textContent));
    }

    /**
     * @param  list<int>  $organizationIds
     */
    private function makeUser(string $email, UserRole $role, ?UserAccessProfile $profile, array $organizationIds): User
    {
        $primaryOrgId = $organizationIds[0] ?? null;
        $user = User::create([
            'name' => ucfirst(strtok($email, '@')),
            'email' => $email,
            'password' => bcrypt('password'),
            'jabatan' => 'IT Staff',
            'role' => $role->value,
            'access_profile' => $profile?->value,
            'organization_id' => $primaryOrgId,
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

        if ($role === UserRole::Admin) {
            $user->assignRole(UserRole::Admin->value);
        } else {
            $user->assignRole(UserRole::User->value);
            $user->syncPermissions($profile?->defaultPermissions() ?? []);
        }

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
