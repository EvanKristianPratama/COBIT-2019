<?php

namespace App\Http\Requests\Assessment;

use App\Support\Authorization\PermissionCatalog;
use Illuminate\Foundation\Http\FormRequest;

class AdoptSelfAssessmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && ($user->isAdmin() || $user->can(PermissionCatalog::AssessmentsInput));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'assignment_id' => ['required', 'integer', 'exists:trs_self_assessment_assignments,id'],
            'activity_ids' => ['required', 'array', 'min:1'],
            'activity_ids.*' => ['required', 'integer', 'exists:mst_activities,activity_id'],
        ];
    }
}
