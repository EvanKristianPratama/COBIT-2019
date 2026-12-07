<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SelfAssessmentEntry extends Model
{
    protected $table = 'trs_self_assessment_entries';

    protected $fillable = [
        'assignment_id',
        'eval_id',
        'user_id',
        'activity_id',
        'level_achieved',
        'evidence',
        'evidence_names',
        'notes',
        'adopted_at',
        'adopted_by',
    ];

    protected $casts = [
        'evidence_names' => 'array',
        'adopted_at' => 'datetime',
    ];

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(SelfAssessmentAssignment::class, 'assignment_id', 'id');
    }

    public function evaluation(): BelongsTo
    {
        return $this->belongsTo(MstEval::class, 'eval_id', 'eval_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    public function activity(): BelongsTo
    {
        return $this->belongsTo(MstActivities::class, 'activity_id', 'activity_id');
    }

    public function adopter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'adopted_by', 'id');
    }
}
