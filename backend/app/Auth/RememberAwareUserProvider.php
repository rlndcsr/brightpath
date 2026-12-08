<?php

namespace App\Auth;

use App\Models\User;
use Illuminate\Auth\EloquentUserProvider;

/**
 * Eloquent user provider that enforces the server-side Remember Me bound (OD-1, research R19).
 *
 * Laravel restores a remembered sign-in through retrieveByToken(). A recaller cookie is accepted only when
 * the token matches AND users.remember_expires_at is set and still in the future. When a matching token is
 * presented after its bound (or without one), the credential is revoked: a new random token is stored and
 * the bound cleared, so that cookie can never authenticate again, on any route (including guest routes).
 */
class RememberAwareUserProvider extends EloquentUserProvider
{
    public function retrieveByToken($identifier, #[\SensitiveParameter] $token)
    {
        $user = parent::retrieveByToken($identifier, $token);

        if (! $user instanceof User) {
            return null;
        }

        if (! $user->hasCurrentRememberedLogin()) {
            $user->revokeRememberedLogins();

            return null;
        }

        return $user;
    }
}
