<?php

namespace App\Enums;

/**
 * COBIT 2019 internal stakeholder groups (Introduction & Methodology).
 * Each of the 33 COBIT roles (mst_roles) belongs to one group; the group decides which Design Factors it may open.
 * Labels match the legacy `users.jabatan` values used by JabatanDFMiddleware.
 */
enum CobitStakeholderGroup: string
{
    case Board = 'Board';
    case ExecutiveManagement = 'Executive Management';
    case BusinessManagers = 'Business Managers';
    case ItManagers = 'IT Managers';
    case RiskManagement = 'Risk Management';
    case AssuranceProviders = 'Assurance Providers';

    /** Matched on the role name first, since role ids in a deployed DB may not follow the COBIT RACI chart order. */
    private const ROLE_NAMES = [
        'Board' => ['board'],
        'Executive Management' => [
            'executive committee', 'chief executive officer', 'chief financial officer', 'chief operating officer',
            'chief digital officer', 'i&t governance board', 'head human resources',
        ],
        'Business Managers' => [
            'business process owners', 'portfolio manager', 'portofolio manager', 'steering (programs/projects) committee',
            'program manager', 'project manager', 'project management office', 'relationship manager',
        ],
        'IT Managers' => [
            'chief information officer', 'chief technology officer', 'architecture board', 'data management function',
            'head architect', 'head development', 'head it operations', 'head it administration', 'service manager',
        ],
        'Risk Management' => [
            'chief risk officer', 'enterprise risk committee', 'chief information security officer',
            'information security manager', 'business continuity manager', 'privacy officer',
        ],
        'Assurance Providers' => ['legal counsel', 'compliance', 'audit'],
    ];

    /** Fallback by id, following the COBIT 2019 RACI chart order (csv/mst_roles.csv). */
    private const ROLE_IDS = [
        'Board' => [1],
        'Executive Management' => [2, 3, 4, 5, 9, 10, 21],
        'Business Managers' => [14, 15, 16, 17, 18, 19, 22],
        'IT Managers' => [7, 8, 11, 20, 23, 24, 25, 26, 27],
        'Risk Management' => [6, 12, 13, 28, 29, 30],
        'Assurance Providers' => [31, 32, 33],
    ];

    /** DF1–DF6 need business input; DF7–DF10 (role of IT, sourcing, IT methods, tech adoption) are IT-only. */
    private const BUSINESS_DESIGN_FACTORS = [1, 2, 3, 4, 5, 6];

    public const ALL_DESIGN_FACTORS = [1, 2, 3, 4, 5, 6, 7, 8, 9, 10];

    public static function forRole(?string $roleName, int $roleId): ?self
    {
        $name = strtolower(trim((string) $roleName, " \"\t\n\r"));

        foreach (self::ROLE_NAMES as $group => $names) {
            if (in_array($name, $names, true)) {
                return self::from($group);
            }
        }

        foreach (self::ROLE_IDS as $group => $roleIds) {
            if (in_array($roleId, $roleIds, true)) {
                return self::from($group);
            }
        }

        return null;
    }

    /**
     * @return list<int>
     */
    public function roleIds(): array
    {
        return self::ROLE_IDS[$this->value];
    }

    /**
     * @return list<int>
     */
    public function designFactors(): array
    {
        return $this === self::ItManagers ? self::ALL_DESIGN_FACTORS : self::BUSINESS_DESIGN_FACTORS;
    }

    /**
     * "DF 1–6", "DF 1–10", "DF 4"; consecutive numbers are collapsed into ranges.
     *
     * @param  list<int>  $designFactors
     */
    public static function formatDesignFactors(array $designFactors): string
    {
        if ($designFactors === []) {
            return '-';
        }

        sort($designFactors);
        $ranges = [];
        $start = $previous = array_shift($designFactors);

        foreach ([...$designFactors, null] as $current) {
            if ($current === $previous + 1) {
                $previous = $current;
                continue;
            }
            $ranges[] = $start === $previous ? (string) $start : $start.'–'.$previous;
            $start = $previous = $current;
        }

        return 'DF '.implode(', ', $ranges);
    }
}
