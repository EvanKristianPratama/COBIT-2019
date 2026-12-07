<?php

namespace App\Http\Requests\Assessment;

use App\Support\Authorization\PermissionCatalog;
use Illuminate\Foundation\Http\FormRequest;

class StoreSelfAssessmentAssignmentRequest extends FormRequest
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
            'organization_id' => ['required', 'integer', 'exists:mst_organization,organization_id'],
            'eval_id' => ['required', 'integer', 'exists:mst_eval,eval_id'],
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'objective_ids' => ['required', 'array', 'min:1'],
            'objective_ids.*' => ['required', 'string', 'max:255'],
            'assessor_note' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
