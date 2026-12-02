<?php

namespace App\Models;

use App\Enums\CobitStakeholderGroup;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class MstRoles extends Model
{
    use HasFactory;

    protected $table = 'mst_roles';

    protected $primaryKey = 'role_id';

    // public $incrementing = false;

    protected $keyType = 'int';

    public $timestamps = false;

    protected $fillable = [
        'role_id',
        'role',
        'description',
    ];

    public function practices(): BelongsToMany
    {
        return $this->belongsToMany(MstPractice::class, 'trs_practroles', 'role_id', 'practice_id')
            ->withPivot('r_a');
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'trs_usercobitrole', 'role_id', 'user_id');
    }

    /** Seeded CSV values keep their literal quotes (e.g. "Board"); strip them for display. */
    public function displayName(): string
    {
        return trim((string) $this->role, '" ');
    }

    public function displayDescription(): string
    {
        return trim((string) $this->description, '" ');
    }

    public function stakeholderGroup(): ?CobitStakeholderGroup
    {
        return CobitStakeholderGroup::forRole($this->role, (int) $this->role_id);
    }
}
