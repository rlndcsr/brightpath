<?php

namespace App\Http\Requests\Auth;

use App\EmailVerification\VerificationToken;
use Illuminate\Foundation\Http\FormRequest;

/**
 * POST /api/v1/auth/email-verification/confirm (contracts §2).
 *
 * No validation rule can fail: a malformed token must be answered exactly like an unknown one (422 "invalid" without
 * an errors object, so the value is never echoed), and only after the already-verified check, which never inspects
 * the token. The format check is therefore a value, not a rule.
 */
class ConfirmEmailVerificationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    /**
     * The submitted token when it is well formed (43 base64url characters); otherwise null.
     */
    public function verificationToken(): ?string
    {
        $token = $this->input('token');

        return VerificationToken::isWellFormed($token) ? $token : null;
    }
}
