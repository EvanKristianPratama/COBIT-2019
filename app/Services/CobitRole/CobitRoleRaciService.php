<?php

namespace App\Services\CobitRole;

use App\Models\MstPractice;
use App\Models\MstRoles;
use App\Models\TrsPractRoles;
use App\Services\Assessment\Objective\AssessmentObjectiveService;
use Illuminate\Support\Collection;

/**
 * Reads the COBIT 2019 RACI chart (trs_practroles) and resolves it down to activities.
 */
class CobitRoleRaciService
{
    /** RACI letters that mean a role is involved in a practice (blank / "-" means not involved). */
    public const VISIBLE_RACI = ['R', 'A', 'C', 'I'];

    /** Order used when a user's roles carry different letters on the same practice/GAMO. */
    private const RACI_PRIORITY = ['A', 'R', 'C', 'I'];

    private const CORE_FOCUS_AREA_ID = 1;

    public function __construct(
        private readonly PracticeInfoflowService $infoflows
    ) {
    }

    /**
     * @param  list<int>|null  $roleIds  null = all roles
     * @return Collection<int, MstRoles>
     */
    public function roles(?array $roleIds = null): Collection
    {
        return MstRoles::query()
            ->when($roleIds !== null, fn ($query) => $query->whereIn('role_id', $roleIds))
            ->orderBy('role_id')
            ->get();
    }

    /**
     * Practice id => strongest RACI letter across the given roles.
     *
     * @param  list<int>  $roleIds
     * @return array<string, string>
     */
    public function practiceRaci(array $roleIds): array
    {
        if ($roleIds === []) {
            return [];
        }

        return TrsPractRoles::query()
            ->whereIn('role_id', $roleIds)
            ->get(['practice_id', 'r_a'])
            ->map(fn (TrsPractRoles $row): array => [
                'practice_id' => (string) $row->practice_id,
                'raci' => self::normalizeRaci($row->r_a),
            ])
            ->filter(fn (array $row): bool => $row['raci'] !== null)
            ->groupBy('practice_id')
            ->map(fn (Collection $rows): string => self::strongestRaci($rows->pluck('raci')->all()))
            ->all();
    }

    /**
     * @param  list<int>  $roleIds
     * @return list<int>
     */
    public function visibleActivityIds(array $roleIds): array
    {
        $practiceIds = array_keys($this->practiceRaci($roleIds));

        if ($practiceIds === []) {
            return [];
        }

        return MstPractice::query()
            ->whereIn('practice_id', $practiceIds)
            ->with('activities:activity_id,practice_id')
            ->get()
            ->flatMap(fn (MstPractice $practice) => $practice->activities->pluck('activity_id'))
            ->map(fn ($activityId): int => (int) $activityId)
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /**
     * Objective id => strongest RACI letter of the given roles in that GAMO.
     *
     * @param  list<int>  $roleIds
     * @return array<string, string>
     */
    public function objectiveRaci(array $roleIds): array
    {
        $practiceRaci = $this->practiceRaci($roleIds);

        if ($practiceRaci === []) {
            return [];
        }

        return MstPractice::query()
            ->whereIn('practice_id', array_keys($practiceRaci))
            ->get(['practice_id', 'objective_id'])
            ->groupBy('objective_id')
            ->map(fn (Collection $practices): string => self::strongestRaci(
                $practices->map(fn (MstPractice $practice): string => $practiceRaci[(string) $practice->practice_id])->all()
            ))
            ->all();
    }

    /**
     * Role → GAMO → practice (RACI) → activities + information flows (with mapped master evidence), core COBIT model only.
     *
     * @return list<array{objective_id: string, objective_name: string, raci: string, practices: list<array<string, mixed>>, unmapped_refs: list<array<string, string>>}>
     */
    public function matrixFor(MstRoles $role): array
    {
        $practiceRaci = $this->practiceRaci([(int) $role->role_id]);

        if ($practiceRaci === []) {
            return [];
        }

        $practices = MstPractice::query()
            ->whereIn('practice_id', array_keys($practiceRaci))
            ->whereHas('objective', fn ($query) => $query->where('focus_area_id', self::CORE_FOCUS_AREA_ID))
            ->with(['objective', 'activities', ...PracticeInfoflowService::EAGER_LOADS])
            ->get();
        $infoflows = $this->infoflows->build(
            $practices,
            $practices->pluck('objective_id')->unique()->values()->all(),
            self::CORE_FOCUS_AREA_ID
        );

        return $practices
            ->groupBy('objective_id')
            ->map(function (Collection $practices, string $objectiveId) use ($practiceRaci, $infoflows): array {
                $rows = $practices
                    ->sortBy('practice_id')
                    ->map(fn (MstPractice $practice): array => [
                        'practice_id' => self::clean($practice->practice_id),
                        'practice_name' => self::clean($practice->practice_name),
                        'raci' => $practiceRaci[(string) $practice->practice_id],
                        'activities' => $practice->activities
                            ->sortBy('activity_id')
                            ->map(fn ($activity): array => [
                                'activity_id' => (int) $activity->activity_id,
                                'description' => self::clean($activity->description),
                                'capability_level' => (string) $activity->capability_lvl,
                            ])
                            ->values()
                            ->all(),
                        'flows' => $infoflows['flows'][(string) $practice->practice_id] ?? [],
                    ])
                    ->values();

                return [
                    'objective_id' => $objectiveId,
                    'objective_name' => self::clean($practices->first()->objective?->objective),
                    'raci' => self::strongestRaci($rows->pluck('raci')->all()),
                    'practices' => $rows->all(),
                    'unmapped_refs' => $infoflows['unmapped_refs'][$objectiveId] ?? [],
                ];
            })
            ->sortBy(fn (array $gamo): string => AssessmentObjectiveService::domainSortKey($gamo['objective_id']))
            ->values()
            ->all();
    }

    public static function normalizeRaci(?string $value): ?string
    {
        $letter = strtoupper(trim((string) $value, " \"\t\n\r"));

        return in_array($letter, self::VISIBLE_RACI, true) ? $letter : null;
    }

    /**
     * @param  list<string>  $letters
     */
    private static function strongestRaci(array $letters): string
    {
        foreach (self::RACI_PRIORITY as $letter) {
            if (in_array($letter, $letters, true)) {
                return $letter;
            }
        }

        return 'I';
    }

    private static function clean(?string $value): string
    {
        return trim((string) $value, '" ');
    }
}
