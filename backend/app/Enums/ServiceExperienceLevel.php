<?php

namespace App\Enums;

/** Feature 004 FR-009. */
enum ServiceExperienceLevel: string
{
    case Beginner = 'beginner';
    case Intermediate = 'intermediate';
    case Advanced = 'advanced';
    case AllLevels = 'all_levels';
}
