<?php

namespace Tests\Unit\Services\Assessment;

use App\Services\Assessment\Scoring\AssessmentRatingService;
use App\Services\Assessment\Scoring\ObjectiveAssessmentService;
use PHPUnit\Framework\TestCase;

class ObjectiveAssessmentServiceTest extends TestCase
{
    private ObjectiveAssessmentService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new ObjectiveAssessmentService(new AssessmentRatingService);
    }

    public function test_unlocked_progress_tracks_only_unlocked_levels_and_updates_when_next_level_unlocks(): void
    {
        $objective = $this->makeObjective('APO02', [
            2 => [101, 102],
            3 => [201, 202],
            4 => [301],
        ]);

        // No ratings yet: only Level 2 (2 activities) is unlocked.
        $notStarted = $this->service->calculateUnlockedProgress($objective, []);
        $this->assertSame('not_started', $notStarted['status']);
        $this->assertSame(0, $notStarted['unlocked_rated_count']);
        $this->assertSame(2, $notStarted['unlocked_total_activities']);
        $this->assertSame(5, $notStarted['total_activities']);
        $this->assertSame(0, $notStarted['percent']);
        $this->assertSame([2], $notStarted['unlocked_levels']);

        // Note-only (null level_achieved) does not count as rated; 1 rated F of 2 => 50% in_progress.
        $partial = $this->service->calculateUnlockedProgress($objective, [
            101 => ['level_achieved' => 'F'],
            102 => ['level_achieved' => null],
        ]);
        $this->assertSame('in_progress', $partial['status']);
        $this->assertSame(1, $partial['unlocked_rated_count']);
        $this->assertSame(2, $partial['unlocked_total_activities']);
        $this->assertSame(50, $partial['percent']);
        $this->assertSame([2], $partial['unlocked_levels']);

        // Level 2 fully rated but below 'F' threshold (P + L): Level 3 remains locked => 100% complete!
        // Orphan rating on locked Level 3 must be ignored.
        $completeAtLevel2 = $this->service->calculateUnlockedProgress($objective, [
            101 => ['level_achieved' => 'P'],
            102 => ['level_achieved' => 'L'],
            201 => ['level_achieved' => 'F'],
        ]);
        $this->assertSame('complete', $completeAtLevel2['status']);
        $this->assertSame(2, $completeAtLevel2['unlocked_rated_count']);
        $this->assertSame(2, $completeAtLevel2['unlocked_total_activities']);
        $this->assertSame(100, $completeAtLevel2['percent']);
        $this->assertSame([2], $completeAtLevel2['unlocked_levels']);

        // Both Level 2 activities rated 'F' => Level 3 unlocks, dropping progress to 2/4 (50% in_progress).
        $unlockedLevel3 = $this->service->calculateUnlockedProgress($objective, [
            101 => ['level_achieved' => 'F'],
            102 => ['level_achieved' => 'F'],
        ]);
        $this->assertSame('in_progress', $unlockedLevel3['status']);
        $this->assertSame(2, $unlockedLevel3['unlocked_rated_count']);
        $this->assertSame(4, $unlockedLevel3['unlocked_total_activities']);
        $this->assertSame(50, $unlockedLevel3['percent']);
        $this->assertSame([2, 3], $unlockedLevel3['unlocked_levels']);

        // Level 3 all rated 'N' (explicitly rated None): Level 4 stays locked, 4/4 => complete.
        $completeAtLevel3 = $this->service->calculateUnlockedProgress($objective, [
            101 => ['level_achieved' => 'F'],
            102 => ['level_achieved' => 'F'],
            201 => ['level_achieved' => 'N'],
            202 => ['level_achieved' => 'N'],
        ]);
        $this->assertSame('complete', $completeAtLevel3['status']);
        $this->assertSame(4, $completeAtLevel3['unlocked_rated_count']);
        $this->assertSame(4, $completeAtLevel3['unlocked_total_activities']);
        $this->assertSame(100, $completeAtLevel3['percent']);
        $this->assertSame([2, 3], $completeAtLevel3['unlocked_levels']);
    }

    /**
     * @param  array<int, list<int>>  $activitiesByLevel
     */
    private function makeObjective(string $objectiveId, array $activitiesByLevel): object
    {
        $activities = [];
        foreach ($activitiesByLevel as $level => $ids) {
            foreach ($ids as $id) {
                $activities[] = (object) [
                    'activity_id' => $id,
                    'capability_lvl' => $level,
                ];
            }
        }

        return (object) [
            'objective_id' => $objectiveId,
            'practices' => [
                (object) [
                    'activities' => $activities,
                ],
            ],
        ];
    }
}
