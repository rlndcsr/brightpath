<?php

namespace App\Enums;

/** Feature 004 FR-009, FR-012. */
enum ServiceDeliveryFormat: string
{
    case Online = 'online';
    case FaceToFace = 'face_to_face';
    case Both = 'both';

    public function needsLocation(): bool
    {
        return $this !== self::Online;
    }
}
