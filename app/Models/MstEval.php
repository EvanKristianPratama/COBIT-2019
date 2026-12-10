<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\Crypt;

class MstEval extends Model
{
    use HasFactory, SoftDeletes;

    public const CONFIRMATION_NONE = 'none';
    public const CONFIRMATION_AWAITING = 'awaiting_confirmation';
    public const CONFIRMATION_NEEDS_REVISION = 'needs_revision';
    public const CONFIRMATION_FINAL = 'final_confirmed';

    protected $appends = ['encrypted_id'];

    protected $table = 'mst_eval';

    protected $primaryKey = 'eval_id';

    public $incrementing = true;

    protected $keyType = 'int';

    protected $casts = [
        'show_on_user_page' => 'boolean',
        'final_confirmed_at' => 'datetime',
    ];

    protected $fillable = [
        'focus_area_id',
        'user_id',
        'organization_id',
        'status',
        'tahun',
    ];

    /**
     * Get the user that owns the evaluation
     */
    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(MstOrganization::class, 'organization_id', 'organization_id');
    }

    public function accessAssignments(): MorphMany
    {
        return $this->morphMany(AccessAssignment::class, 'assignable');
    }

    public function selfAssessmentAssignments(): HasMany
    {
        return $this->hasMany(SelfAssessmentAssignment::class, 'eval_id', 'eval_id');
    }

    public function confirmations(): HasMany
    {
        return $this->hasMany(AssessmentConfirmation::class, 'eval_id', 'eval_id');
    }

    /**
     * Get all activity evaluations for this evaluation
     */
    public function activityEvaluations()
    {
        return $this->hasMany(TrsActivityeval::class, 'eval_id', 'eval_id');
    }

    /**
     * Get all evidences for this evaluation
     */
    public function evidences()
    {
        return $this->hasMany(MstEvidence::class, 'eval_id', 'eval_id');
    }

    /**
     * Scope for filtering by user
     */
    public function scopeByUser($query, $userId)
    {
        return $query->where('user_id', $userId);
    }

    /**
     * Get the maturity score associated with the evaluation.
     */
    public function maturityScore()
    {
        return $this->hasOne(TrsMaturityScore::class, 'eval_id', 'eval_id');
    }

    /**
     * Get the objective scores associated with the evaluation.
     */
    public function objectiveScores()
    {
        return $this->hasMany(TrsObjectiveScore::class, 'eval_id', 'eval_id');
    }

    /**
     * Get the encrypted ID.
     */
    public function getEncryptedIdAttribute()
    {
        return bin2hex(Crypt::encryptString($this->eval_id));
    }

    public function isConfirmationOpen(): bool
    {
        return $this->status === 'finished'
            && in_array((string) ($this->confirmation_status ?? self::CONFIRMATION_NONE), [
                self::CONFIRMATION_AWAITING,
                self::CONFIRMATION_NEEDS_REVISION,
                self::CONFIRMATION_FINAL,
            ], true);
    }

    public function isFinalConfirmed(): bool
    {
        return (string) ($this->confirmation_status ?? self::CONFIRMATION_NONE) === self::CONFIRMATION_FINAL;
    }

    public function confirmationStatusLabel(): string
    {
        return match ((string) ($this->confirmation_status ?? self::CONFIRMATION_NONE)) {
            self::CONFIRMATION_FINAL => 'Final - Confirmed',
            self::CONFIRMATION_NEEDS_REVISION => 'Ada Keberatan',
            self::CONFIRMATION_AWAITING => 'Menunggu Konfirmasi',
            default => $this->status === 'finished' ? 'Finish' : 'Draft',
        };
    }

    public function confirmationStatusBadgeClass(): string
    {
        return match ((string) ($this->confirmation_status ?? self::CONFIRMATION_NONE)) {
            self::CONFIRMATION_FINAL => 'bg-success',
            self::CONFIRMATION_NEEDS_REVISION => 'bg-danger',
            self::CONFIRMATION_AWAITING => 'bg-info text-dark',
            default => $this->status === 'finished' ? 'bg-success' : 'bg-secondary',
        };
    }
}
