<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SelfAssessmentGamo extends Model
{
    protected $table = 'trs_self_assessment_gamos';

    protected $fillable = [
        'assignment_id',
        'objective_id',
    ];

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(SelfAssessmentAssignment::class, 'assignment_id', 'id');
    }

    public function objective(): BelongsTo
    {
        return $this->belongsTo(MstObjective::class, 'objective_id', 'objective_id');
    }
}
