<?php

namespace App\Coach;

use App\Coach\Support\CoachRules;
use App\Models\CoachOnboardingDraft;
use App\Models\CoachProfile;

/**
 * Pure function over saved Coach profile data (R13, FR-064 to FR-067).
 *
 * Weights are integers that sum to 100 (required items: 70, optional items: 30).
 * No rounding is needed. The result is independent from activation, eligibility,
 * verification, reputation and ranking (FR-067).
 *
 * Relations are loaded from the database if not already eager-loaded, so callers
 * should pass a fresh model loaded from the database — unsaved in-memory changes
 * are not reflected (FR-066) when the caller follows this contract.
 */
final class CoachProfileCompleteness
{
    /**
     * FR-064 component definitions in spec display order.
     *
     * @var list<array{key: string, weight: int}>
     */
    private const COMPONENTS = [
        ['key' => 'headline',        'weight' => 15],
        ['key' => 'introduction',    'weight' => 20],
        ['key' => 'languages',       'weight' => 10],
        ['key' => 'learning_areas',  'weight' => 10],
        ['key' => 'skills',          'weight' => 15],
        ['key' => 'photo',           'weight' => 10],
        ['key' => 'experience',      'weight' => 10],
        ['key' => 'education',       'weight' => 3],
        ['key' => 'certifications',  'weight' => 2],
        ['key' => 'portfolio_links', 'weight' => 5],
    ];

    /**
     * Calculate completeness from saved profile data.
     *
     * @return array{
     *     percent: int,
     *     components: list<array{key: string, weight: int, complete: bool}>,
     *     suggestions: list<string>
     * }
     */
    public function calculate(CoachProfile $profile): array
    {
        $profile->loadMissing(['languages', 'learningAreas', 'skills']);

        $complete = $this->evalComponents($profile);

        $percent = 0;
        $components = [];
        $incomplete = [];

        foreach (self::COMPONENTS as ['key' => $key, 'weight' => $weight]) {
            $isComplete = $complete[$key];
            $components[] = ['key' => $key, 'weight' => $weight, 'complete' => $isComplete];

            if ($isComplete) {
                $percent += $weight;
            } else {
                $incomplete[] = ['key' => $key, 'weight' => $weight];
            }
        }

        // Suggestions in descending weight order (FR-068).
        // Component order in COMPONENTS is the stable tiebreaker for equal weights.
        usort($incomplete, fn ($a, $b) => $b['weight'] <=> $a['weight']);
        $suggestions = array_column($incomplete, 'key');

        return compact('percent', 'components', 'suggestions');
    }

    /**
     * Draft progress (FR-070; research R13; contracts §2.1): the same weights over the SAVED draft. A component counts
     * only when its saved value is present and passes the strict rule for its key (FR-065: no partial credit); the
     * photo counts when the draft has an attached photo. Labelled as draft progress, never profile completeness.
     */
    public function draftProgress(CoachOnboardingDraft $draft): int
    {
        $data = array_merge(
            CoachOnboardingDraft::emptyData(),
            array_intersect_key((array) $draft->data, array_flip(CoachRules::KEYS)),
        );

        $percent = 0;
        foreach (self::COMPONENTS as ['key' => $key, 'weight' => $weight]) {
            $complete = $key === 'photo'
                ? $draft->photo_id !== null
                : self::present($data[$key]) && CoachRules::passesStrict($data, [$key]);

            if ($complete) {
                $percent += $weight;
            }
        }

        return $percent;
    }

    private static function present(mixed $value): bool
    {
        return match (true) {
            is_string($value) => trim($value) !== '',
            is_array($value) => $value !== [],
            default => $value !== null,
        };
    }

    /**
     * @return array<string, bool>
     */
    private function evalComponents(CoachProfile $profile): array
    {
        $skillCount = $profile->skills->count();

        return [
            'headline' => mb_strlen($profile->headline ?? '') >= 5,
            'introduction' => mb_strlen($profile->introduction ?? '') >= 40,
            'languages' => $profile->languages->isNotEmpty(),
            'learning_areas' => $profile->learningAreas->isNotEmpty(),
            'skills' => $skillCount >= 1 && $skillCount <= 12,
            'photo' => $profile->photo_id !== null,
            'experience' => ($profile->experience ?? '') !== '',
            'education' => ($profile->education ?? '') !== '',
            'certifications' => ($profile->certifications ?? '') !== '',
            'portfolio_links' => is_array($profile->portfolio_links) && count($profile->portfolio_links) >= 1,
        ];
    }
}
