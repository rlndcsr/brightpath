<?php

namespace App\Coach\Support;

use App\Models\CoachProfile;

/**
 * Writes validated, normalized professional fields (CoachRules output) to a profile and its attribute tables
 * (data-model §3.3 to §3.6). Used by activation and the profile save, inside their account-locked transaction.
 *
 * Text columns are set on the model (the caller saves it). Languages, learning areas and skills are replaced as
 * whole sets in the user's order; each skill's name_key is its NFC, case-folded comparison key. Every write is an
 * Eloquent model operation (data-model §1).
 */
final class CoachProfileFields
{
    private const TEXT = ['headline', 'introduction', 'experience', 'education', 'certifications'];

    /**
     * Set the provided text columns and portfolio links on the (unsaved) model.
     *
     * @param  array<string, mixed>  $fields
     */
    public static function fillColumns(CoachProfile $profile, array $fields): void
    {
        foreach (self::TEXT as $key) {
            if (array_key_exists($key, $fields)) {
                $profile->{$key} = $fields[$key];
            }
        }

        if (array_key_exists('portfolio_links', $fields)) {
            $links = array_values((array) $fields['portfolio_links']);
            $profile->portfolio_links = $links === [] ? null : $links;
        }
    }

    /**
     * Replace the provided attribute sets of a saved profile.
     *
     * @param  array<string, mixed>  $fields
     */
    public static function replaceAttributes(CoachProfile $profile, array $fields): void
    {
        if (array_key_exists('languages', $fields)) {
            $profile->languages()->get()->each->delete();
            foreach (array_values($fields['languages']) as $position => $language) {
                $profile->languages()->create(['language' => $language, 'position' => $position]);
            }
        }

        if (array_key_exists('learning_areas', $fields)) {
            $profile->learningAreas()->get()->each->delete();
            foreach (array_values($fields['learning_areas']) as $position => $area) {
                $profile->learningAreas()->create(['learning_area' => $area, 'position' => $position]);
            }
        }

        if (array_key_exists('skills', $fields)) {
            $profile->skills()->get()->each->delete();
            foreach (array_values($fields['skills']) as $position => $skill) {
                $profile->skills()->create(['name' => $skill, 'name_key' => CoachText::key($skill), 'position' => $position]);
            }
        }

        $profile->unsetRelation('languages')->unsetRelation('learningAreas')->unsetRelation('skills');
    }
}
