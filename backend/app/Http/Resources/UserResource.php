<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The public account representation (data-model.md AccountRepresentation, FR-063).
 * Nothing else is ever serialized: no password, tokens, Remember Me bound, or timestamps.
 *
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $profile = $this->resource->profile;

        return [
            'id' => $this->resource->id,
            'email' => $this->resource->email,
            'email_verified_at' => $this->resource->email_verified_at?->toIso8601String(),
            'status' => $this->resource->status,
            'profile' => $profile === null ? null : [
                'first_name' => $profile->first_name,
                'last_name' => $profile->last_name,
            ],
        ];
    }
}
