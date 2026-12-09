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

    public static function normalizeOptionalText(mixed $value): ?string
    {
        $trimmed = trim((string) ($value ?? ''));

        return $trimmed !== '' ? $trimmed : null;
    }

    public function normalizedNotes(): ?string
    {
        return static::normalizeOptionalText($this->notes);
    }

    public static function ratingCssClassFor(?string $level): string
    {
        return match (strtoupper(trim((string) $level))) {
            'F' => 'rating-full',
            'L' => 'rating-high',
            'P' => 'rating-medium',
            'N' => 'rating-low',
            default => '',
        };
    }

    /**
     * @return list<string>
     */
    public function normalizedEvidenceNames(): array
    {
        $names = is_array($this->evidence_names) && $this->evidence_names !== []
            ? $this->evidence_names
            : preg_split('/\r\n|\r|\n/', (string) $this->evidence);

        return collect($names ?: [])
            ->map(fn ($name): string => trim((string) $name))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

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
