<?php

namespace App\Services\Reports\MonthlyCommercial\Sync;

use App\Services\Salesforce\SalesforceClient;
use Illuminate\Support\Str;

class SalesforceUserEmploymentDateFieldResolver
{
    public const OBJECT = 'User';

    public const EXPLICIT_COMMISSION_SENIORITY_FIELD = 'CreatedDate';

    public function __construct(private readonly SalesforceClient $client) {}

    /**
     * Discover date fields whose Salesforce metadata indicates employment
     * start/re-entry semantics. Discovery is evidence, not business approval:
     * a field is economically usable only when the explicit configuration
     * matches a semantically valid, accessible date field.
     *
     * @return array<string, mixed>
     */
    public function discover(): array
    {
        $configuredField = $this->configuredField();

        try {
            $describe = $this->client->describe(self::OBJECT);
        } catch (\Throwable) {
            return [
                'status' => 'unavailable',
                'selected_field' => null,
                'approved_field' => null,
                'candidate_field' => null,
                'candidates' => [],
                'field_evaluations' => [],
                'approval' => [
                    'configured_field' => $configuredField,
                    'status' => 'discovery_unavailable',
                    'business_approved' => false,
                    'requires_business_confirmation' => true,
                ],
            ];
        }

        $fields = collect($describe['fields'] ?? [])
            ->filter(fn (mixed $field): bool => is_array($field))
            ->values();
        $candidates = $fields
            ->map(fn (array $field): ?array => $this->candidate($field))
            ->filter()
            ->sortByDesc('score')
            ->values()
            ->map(function (array $candidate): array {
                unset($candidate['score']);

                return $candidate;
            })
            ->all();

        $candidateField = count($candidates) === 1 ? $candidates[0] : null;
        $semanticApprovedField = collect($candidates)
            ->first(fn (array $candidate): bool => $configuredField !== null
                && $candidate['name'] === $configuredField);
        $explicitCommissionSeniorityField = $this->explicitCommissionSeniorityField($fields->all(), $configuredField);
        $approvedField = $explicitCommissionSeniorityField ?? $semanticApprovedField;
        $fieldEvaluations = $fields
            ->map(function (array $field) use ($candidates, $configuredField): array {
                $name = trim((string) ($field['name'] ?? ''));
                $isSemanticCandidate = collect($candidates)->contains('name', $name);
                $isExplicitCommissionSeniorityField = $configuredField === self::EXPLICIT_COMMISSION_SENIORITY_FIELD
                    && $name === self::EXPLICIT_COMMISSION_SENIORITY_FIELD
                    && $this->dateFieldMetadata($field) !== null;

                return [
                    'name' => $name,
                    'type' => Str::lower(trim((string) ($field['type'] ?? ''))),
                    'accessible' => array_key_exists('isAccessible', $field) ? (bool) $field['isAccessible'] : null,
                    'candidate' => $isSemanticCandidate,
                    'business_approved' => $isExplicitCommissionSeniorityField
                        || ($configuredField !== null && $configuredField === $name && $isSemanticCandidate),
                ];
            })
            ->filter(fn (array $evaluation): bool => $evaluation['name'] !== '')
            ->values()
            ->all();

        $status = $approvedField !== null
            ? 'approved'
            : match (true) {
                $configuredField === self::EXPLICIT_COMMISSION_SENIORITY_FIELD => 'approved_field_unavailable',
                $candidates === [] && $configuredField !== null => 'approved_field_unavailable',
                $candidates === [] => 'not_found',
                count($candidates) > 1 => 'ambiguous',
                default => 'candidate',
            };
        $approvalStatus = $approvedField !== null
            ? 'approved'
            : match (true) {
                $configuredField === null => 'not_configured',
                $status === 'ambiguous' => 'configured_field_not_unique',
                $status === 'approved_field_unavailable' => 'configured_field_not_available',
                default => 'configured_field_not_candidate',
            };

        return [
            'status' => $status,
            'selected_field' => $approvedField,
            'approved_field' => $approvedField,
            'candidate_field' => $candidateField,
            'candidates' => $candidates,
            'field_evaluations' => $fieldEvaluations,
            'approval' => [
                'configured_field' => $configuredField,
                'status' => $approvalStatus,
                'business_approved' => $approvedField !== null,
                'requires_business_confirmation' => $approvedField === null,
            ],
        ];
    }

    /** @param array<string, mixed> $field
     * @return array<string, mixed>|null
     */
    private function candidate(array $field): ?array
    {
        $metadata = $this->dateFieldMetadata($field);
        if ($metadata === null) {
            return null;
        }

        $apiName = $metadata['name'];
        $type = $metadata['type'];
        $label = $metadata['label'];
        $description = $metadata['description'];
        $text = $this->normalize($apiName.' '.$label.' '.$description);

        if ($this->containsAny($text, [
            'created',
            'creation',
            'last modified',
            'lastmodified',
            'login',
            'activity',
            'opportunity',
            'delegation',
            'store',
        ])) {
            return null;
        }

        $employmentSignal = $this->containsAny($text, [
            'employment',
            'employee',
            'laboral',
            'empleo',
            'alta laboral',
            'alta empleado',
            'empresa',
            'hire',
            'hired',
            'contrat',
            'incorpor',
            'reincorpor',
            'reingreso',
            'rehire',
            'joining',
            'onboarding',
            'antiguedad',
            'first day',
        ]);
        $startSignal = $this->containsAny($text, [
            'alta',
            'inicio',
            'start',
            'hire',
            'join',
            'incorpor',
            'reincorpor',
            'reingreso',
            'rehire',
            'first day',
            'antiguedad',
        ]);

        if (! $employmentSignal || ! $startSignal) {
            return null;
        }

        $score = 0;
        foreach (['laboral', 'employment', 'hire', 'contrat', 'incorpor', 'reincorpor', 'rehire', 'first day'] as $term) {
            $score += str_contains($text, $term) ? 2 : 0;
        }
        $score += $type === 'date' ? 1 : 0;
        $score += filled($description) ? 1 : 0;

        return [
            ...$metadata,
            'score' => $score,
        ];
    }

    /**
     * CreatedDate is a controlled commission-seniority exception. It is not
     * a semantic employment candidate and therefore never broadens discovery.
     * It is approved only when the exact field is explicitly configured and
     * Salesforce metadata confirms an accessible date/datetime field.
     *
     * @param  array<int, array<string, mixed>>  $fields
     * @return array<string, mixed>|null
     */
    private function explicitCommissionSeniorityField(array $fields, ?string $configuredField): ?array
    {
        if ($configuredField !== self::EXPLICIT_COMMISSION_SENIORITY_FIELD) {
            return null;
        }

        foreach ($fields as $field) {
            if (($field['name'] ?? null) !== self::EXPLICIT_COMMISSION_SENIORITY_FIELD) {
                continue;
            }

            return $this->dateFieldMetadata($field);
        }

        return null;
    }

    /** @param array<string, mixed> $field
     * @return array<string, mixed>|null
     */
    private function dateFieldMetadata(array $field): ?array
    {
        $apiName = trim((string) ($field['name'] ?? ''));
        $type = Str::lower(trim((string) ($field['type'] ?? '')));
        if ($apiName === ''
            || preg_match('/\A[A-Za-z_][A-Za-z0-9_]*\z/D', $apiName) !== 1
            || ! in_array($type, ['date', 'datetime'], true)
            || ($field['isAccessible'] ?? true) === false) {
            return null;
        }

        return [
            'name' => $apiName,
            'label' => trim((string) ($field['label'] ?? '')),
            'type' => $type,
            'description' => trim((string) ($field['description'] ?? '')),
            'accessible' => array_key_exists('isAccessible', $field) ? (bool) $field['isAccessible'] : null,
            'nillable' => (bool) ($field['nillable'] ?? true),
        ];
    }

    private function configuredField(): ?string
    {
        $field = config('commercial_commissions.salesforce_employment_date_field');

        return is_string($field)
            && preg_match('/\A[A-Za-z_][A-Za-z0-9_]*\z/D', trim($field)) === 1
            ? trim($field)
            : null;
    }

    private function normalize(string $value): string
    {
        return Str::of($value)
            ->ascii()
            ->lower()
            ->replaceMatches('/[^a-z0-9]+/', ' ')
            ->replaceMatches('/\s+/', ' ')
            ->trim()
            ->value();
    }

    /** @param array<int, string> $terms */
    private function containsAny(string $value, array $terms): bool
    {
        foreach ($terms as $term) {
            if (str_contains($value, $this->normalize($term))) {
                return true;
            }
        }

        return false;
    }
}
