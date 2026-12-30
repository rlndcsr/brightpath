<?php

namespace App\Enums;

/**
 * The stored lifecycle status of a Coach service (Feature 004 FR-028, FR-029). Never says whether a service is
 * available, discoverable or bookable (FR-039; see App\CoachServices\ServiceAvailability).
 */
enum ServiceStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
    case Unpublished = 'unpublished';
    case Archived = 'archived';

    /** The FR-029 table. Everything it does not list is refused, including a repeat; Archived is final. */
    public function canBecome(self $target): bool
    {
        return match ($this) {
            self::Draft => $target === self::Published || $target === self::Archived,
            self::Published => $target === self::Unpublished,
            self::Unpublished => $target === self::Published || $target === self::Archived,
            self::Archived => false,
        };
    }
}
