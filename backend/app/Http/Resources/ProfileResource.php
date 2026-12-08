<?php

namespace App\Http\Resources;

use App\Models\UserProfile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The owner's private profile (data-model.md ProfileRepresentation; FR-082, FR-089). Account fields are read-only.
 * Nothing else is serialized: no IDs, password, tokens, Remember Me bound, session data, or profile timestamps.
 *
 * @mixin UserProfile
 */
class ProfileResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var UserProfile $profile */
        $profile = $this->resource;
        $user = $profile->user;

        return [
            'profile' => [
                'first_name' => $profile->first_name,
                'middle_name' => $profile->middle_name,
                'last_name' => $profile->last_name,
                'suffix' => $profile->suffix,
                'display_name' => $profile->display_name,
                'bio' => $profile->bio,
                'mobile_number' => $profile->mobile_number,
            ],
            'account' => [
                'email' => $user->email,
                'email_verified_at' => $user->email_verified_at?->toIso8601String(),
                'status' => $user->status,
                'created_at' => $user->created_at?->toIso8601String(),
            ],
        ];
    }
}
