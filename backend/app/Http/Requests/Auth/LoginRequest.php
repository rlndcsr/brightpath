<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

/**
 * Sign In input (data-model.md LoginInput; FR-054; research R16).
 *
 * The password is never trimmed and no registration policy applies to it, so accounts with older
 * passwords can still sign in. The 1,024-character cap only bounds hashing work.
 */
class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $email = $this->input('email');

        if (is_string($email)) {
            $this->merge(['email' => Str::lower(trim($email))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'email' => ['bail', 'required', 'string', 'max:255', 'email:rfc'],
            'password' => ['bail', 'required', 'string', 'max:1024'],
            'remember' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.required' => 'Enter your email address.',
            'email.string' => 'Enter an email address like name@example.com.',
            'email.max' => 'Enter an email address like name@example.com.',
            'email.email' => 'Enter an email address like name@example.com.',
            'password.required' => 'Enter your password.',
            'password.string' => 'Enter your password.',
            'password.max' => 'Enter a password of 1,024 characters or fewer.',
            'remember.boolean' => 'Remember me must be true or false.',
        ];
    }
}
