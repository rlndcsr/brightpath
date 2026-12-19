<?php

namespace App\Enums;

/**
 * The supported learning areas (FR-017; contracts §8.2; research R11).
 */
enum LearningArea: string
{
    case Academics = 'academics';
    case Technology = 'technology';
    case Languages = 'languages';
    case CreativeSkills = 'creative_skills';
    case CareerBusiness = 'career_business';
    case GamingHobbies = 'gaming_hobbies';

    public function label(): string
    {
        return match ($this) {
            self::Academics => 'Academics',
            self::Technology => 'Technology',
            self::Languages => 'Languages',
            self::CreativeSkills => 'Creative Skills',
            self::CareerBusiness => 'Career & Business',
            self::GamingHobbies => 'Gaming & Hobbies',
        };
    }

    /** @return list<string> */
    public static function codes(): array
    {
        return array_column(self::cases(), 'value');
    }
}
