<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssessmentConfirmation extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_CONFIRMED = 'confirmed';
    public const STATUS_OBJECTED = 'objected';

    protected $table = 'trs_assessment_confirmations';

    protected $fillable = [
        'eval_id',
        'assignment_id',
        'user_id',
        'activity_id',
        'status',
        'confirmed_level',
        'assessor_snapshot_hash',
        'objection_note',
        'confirmed_at',
    ];

    protected $casts = [
        'confirmed_at' => 'datetime',
    ];

    public function evaluation(): BelongsTo
    {
        return $this->belongsTo(MstEval::class, 'eval_id', 'eval_id');
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(SelfAssessmentAssignment::class, 'assignment_id', 'id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    public function activity(): BelongsTo
    {
        return $this->belongsTo(MstActivities::class, 'activity_id', 'activity_id');
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_CONFIRMED => 'Confirmed',
            self::STATUS_OBJECTED => 'Keberatan',
            default => 'Pending',
        };
    }

    public function statusBadgeClass(): string
    {
        return match ($this->status) {
            self::STATUS_CONFIRMED => 'bg-success',
            self::STATUS_OBJECTED => 'bg-danger',
            default => 'bg-secondary',
        };
    }
}
