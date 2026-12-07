<?php

namespace App\Http\Requests\Assessment;

use App\Support\Authorization\PermissionCatalog;
use Illuminate\Foundation\Http\FormRequest;

class SyncGamoAssigneesRequest extends FormRequest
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
            'objective_id' => ['required', 'string', 'max:20'],
            'user_ids' => ['nullable', 'array', 'max:200'],
            'user_ids.*' => ['integer', 'distinct'],
            'assessor_note' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
