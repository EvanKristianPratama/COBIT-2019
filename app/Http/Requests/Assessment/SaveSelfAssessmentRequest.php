<?php

namespace App\Http\Requests\Assessment;

use App\Support\Authorization\PermissionCatalog;
use Illuminate\Foundation\Http\FormRequest;

class SaveSelfAssessmentRequest extends FormRequest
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
        return [
            'assessmentData' => ['nullable', 'array'],
            'notes' => ['nullable', 'array'],
            'notes.*' => ['nullable'],
            'evidence' => ['nullable', 'array'],
            'evidence.*' => ['nullable'],
            'evidenceNames' => ['nullable', 'array'],
            'evidenceNames.*' => ['nullable', 'array'],
            'evidenceNames.*.*' => ['string'],
        ];
    }
}
