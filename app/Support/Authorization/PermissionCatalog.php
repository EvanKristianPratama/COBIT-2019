<?php

namespace App\Support\Authorization;

final class PermissionCatalog
{
    public const UsersManage = 'users.manage';
    public const RolesManage = 'roles.manage';
    public const CobitView = 'cobit.view';
    public const DesignFactorsView = 'design-factors.view';
    public const DesignFactorsInput = 'design-factors.input';
    public const AssessmentsResultView = 'assessments.result.view';
    public const AssessmentsView = 'assessments.view';
    public const AssessmentsSelfAssess = 'assessments.self-assess';
    public const AssessmentsInput = 'assessments.input';
    public const SpreadsheetUse = 'spreadsheet.use';

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [
            self::UsersManage,
            self::RolesManage,
            self::CobitView,
            self::DesignFactorsView,
            self::DesignFactorsInput,
            self::AssessmentsResultView,
            self::AssessmentsView,
            self::AssessmentsSelfAssess,
            self::AssessmentsInput,
            self::SpreadsheetUse,
        ];
    }

    public static function label(string $permission): string
    {
        return self::labels()[$permission] ?? $permission;
    }

    /**
     * @return list<string>
     */
    public static function profileAssignable(): array
    {
        return [
            self::CobitView,
            self::DesignFactorsView,
            self::DesignFactorsInput,
            self::AssessmentsResultView,
            self::AssessmentsView,
            self::AssessmentsSelfAssess,
            self::AssessmentsInput,
            self::SpreadsheetUse,
        ];
    }

    /**
     * Abilities a read-only Auditee profile can never hold (admin and write/input actions).
     *
     * @return list<string>
     */
    public static function readOnlyBlocked(): array
    {
        return [
            self::UsersManage,
            self::RolesManage,
            self::DesignFactorsInput,
            self::AssessmentsInput,
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            self::UsersManage => 'Kelola User',
            self::RolesManage => 'Kelola Role & Akses',
            self::CobitView => 'Lihat COBIT Component',
            self::DesignFactorsView => 'Lihat Design Factor',
            self::DesignFactorsInput => 'Input Design Factor',
            self::AssessmentsResultView => 'Lihat Hasil Assessment',
            self::AssessmentsView => 'Lihat Detail & Evidence Assessment',
            self::AssessmentsSelfAssess => 'Isi Self Assessment',
            self::AssessmentsInput => 'Input Assessment',
            self::SpreadsheetUse => 'Gunakan Spreadsheet Tools',
        ];
    }
}
