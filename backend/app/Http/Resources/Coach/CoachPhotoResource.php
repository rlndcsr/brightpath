<?php

namespace App\Http\Resources\Coach;

use App\Models\CoachPhoto;

/**
 * PhotoRef (contracts §0.6): an opaque reference only, the public ULID and the dimensions of the stored image. Never
 * a path, URL, size, file name, owner or internal ID (FR-056, FR-057).
 */
final class CoachPhotoResource
{
    /**
     * @return array{id: string, width: int, height: int}|null
     */
    public static function ref(?CoachPhoto $photo): ?array
    {
        if ($photo === null) {
            return null;
        }

        return ['id' => $photo->public_id, 'width' => $photo->width, 'height' => $photo->height];
    }
}
