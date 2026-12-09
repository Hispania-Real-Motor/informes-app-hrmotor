<?php

namespace App\Services\Reports\MonthlyCommercial\Sync;

use App\Services\Salesforce\SalesforceClient;
use Illuminate\Support\Str;

class SalesforceUserEmploymentDateFieldResolver
{
    public const OBJECT = 'User';

    public function __construct(private readonly SalesforceClient $client) {}

    /**
     * Discover a date field whose Salesforce metadata explicitly indicates
     * employment start/re-entry semantics. CreatedDate and activity dates are
     * deliberately rejected and no API name is guessed.
     *
     * @return array{status: string, selected_field: ?array<string, mixed>, candidates: array<int, array<string, mixed>>}
     */
    public function discover(): array
    {
        try {
            $describe = $this->client->describe(self::OBJECT);
        } catch (\Throwable) {
            return [
                'status' => 'unavailable',
                'selected_field' => null,
                'candidates' => [],
            ];
        }

        $candidates = collect($describe['fields'] ?? [])
            ->filter(fn (mixed $field): bool => is_array($field))
            ->map(fn (array $field): ?array => $this->candidate($field))
            ->filter()
            ->sortByDesc('score')
            ->values()
            ->map(function (array $candidate): array {
                unset($candidate['score']);

                return $candidate;
            })
            ->all();

        if (count($candidates) === 1) {
            return [
                'status' => 'selected',
                'selected_field' => $candidates[0],
                'candidates' => $candidates,
            ];
        }

        return [
            'status' => $candidates === [] ? 'not_found' : 'ambiguous',
            'selected_field' => null,
            'candidates' => $candidates,
        ];
    }

    /** @param array<string, mixed> $field
     * @return array<string, mixed>|null
     */
    private function candidate(array $field): ?array
    {
        $apiName = trim((string) ($field['name'] ?? ''));
        $type = Str::lower(trim((string) ($field['type'] ?? '')));
        if ($apiName === ''
            || preg_match('/\A[A-Za-z_][A-Za-z0-9_]*\z/D', $apiName) !== 1
            || ! in_array($type, ['date', 'datetime'], true)
            || ($field['isAccessible'] ?? true) === false) {
            return null;
        }

        $label = trim((string) ($field['label'] ?? ''));
        $description = trim((string) ($field['description'] ?? ''));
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
            'name' => $apiName,
            'label' => $label,
            'type' => $type,
            'description' => $description,
            'accessible' => array_key_exists('isAccessible', $field) ? (bool) $field['isAccessible'] : null,
            'nillable' => (bool) ($field['nillable'] ?? true),
            'score' => $score,
        ];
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
