<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SelfAssessmentAssignment extends Model
{
    public const STATUS_ASSIGNED = 'assigned';
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_SUBMITTED = 'submitted';

    protected $table = 'trs_self_assessment_assignments';

    protected $fillable = [
        'eval_id',
        'user_id',
        'assigned_by',
        'status',
        'assessor_note',
        'submitted_at',
    ];

    protected $casts = [
        'submitted_at' => 'datetime',
    ];

    public function evaluation(): BelongsTo
    {
        return $this->belongsTo(MstEval::class, 'eval_id', 'eval_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    public function assigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by', 'id');
    }

    public function gamos(): HasMany
    {
        return $this->hasMany(SelfAssessmentGamo::class, 'assignment_id', 'id')
            ->orderBy('objective_id');
    }

    public function entries(): HasMany
    {
        return $this->hasMany(SelfAssessmentEntry::class, 'assignment_id', 'id');
    }

    /**
     * @return list<string>
     */
    public function objectiveIds(): array
    {
        $gamos = $this->relationLoaded('gamos') ? $this->gamos : $this->gamos()->get();

        return $gamos
            ->pluck('objective_id')
            ->map(fn ($id): string => strtoupper(trim((string) $id)))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_SUBMITTED => 'Submitted',
            self::STATUS_IN_PROGRESS => 'In Progress',
            default => 'Assigned',
        };
    }

    public function statusBadgeClass(): string
    {
        return match ($this->status) {
            self::STATUS_SUBMITTED => 'bg-success',
            self::STATUS_IN_PROGRESS => 'bg-warning text-dark',
            default => 'bg-primary',
        };
    }
}
