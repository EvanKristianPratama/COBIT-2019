<?php

namespace App\Http\Requests\Assessment;

use App\Http\Requests\AssessmentEval\UpsertEvidenceRequest;
use App\Support\Authorization\PermissionCatalog;
use Illuminate\Foundation\Http\FormRequest;

class StoreSelfAssessmentEvidenceRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null
            && ! $user->requiresAdminApproval()
            && ($user->isAdmin() || $user->can(PermissionCatalog::AssessmentsSelfAssess) || $user->can(PermissionCatalog::AssessmentsInput));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return UpsertEvidenceRequest::evidenceRules();
    }
}
