<?php

namespace App\Http\Requests\Auth;

use App\Rules\NotCommonPassword;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Registration input (data-model.md RegisterInput; FR-046 to FR-053; research R16, R17).
 *
 * Only the validated fields are ever used. Passwords are never trimmed or altered.
 */
class RegisterRequest extends FormRequest
{
    /** OD-3: the approved local-development wording for an email that is already registered. */
    public const DUPLICATE_EMAIL_MESSAGE = 'This email address cannot be used to create an account. If you already have an account, please sign in.';

    /**
     * Control characters and bidirectional override/isolate characters are rejected in names (FR-047).
     * Public so the profile names (Increment 3, FR-085) use exactly the same rule.
     */
    public const NAME_PATTERN = '/^[^\p{Cc}\x{202A}-\x{202E}\x{2066}-\x{2069}]+$/u';

    /**
     * Registration is available only in the local environment with the explicit flag enabled (FR-052).
     */
    public function authorize(): bool
    {
        return app()->environment('local') && config('brightpath.dev_registration') === true;
    }

    protected function failedAuthorization(): void
    {
        throw new AuthorizationException('Registration is not available.');
    }

    protected function prepareForValidation(): void
    {
        $email = $this->input('email');

        if (is_string($email)) {
            $this->merge(['email' => Str::lower(trim($email))]);
        }

        foreach (['first_name', 'last_name'] as $field) {
            $value = $this->input($field);

            if (is_string($value)) {
                $this->merge([$field => Str::trim($value)]);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'first_name' => ['bail', 'required', 'string', 'max:100', 'regex:'.self::NAME_PATTERN],
            'last_name' => ['bail', 'required', 'string', 'max:100', 'regex:'.self::NAME_PATTERN],
            'email' => ['bail', 'required', 'string', 'max:255', 'email:rfc', Rule::unique('users', 'email')],
            'password' => ['bail', 'required', 'string', 'min:12', 'max:128', new NotCommonPassword, 'confirmed'],
            'password_confirmation' => ['required', 'string'],
        ];
    }

    /**
     * Field copy from contracts/auth-api.md; the frontend shows these verbatim.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'first_name.required' => 'Enter your first name.',
            'first_name.string' => 'Enter your first name.',
            'first_name.max' => 'Keep your first name to 100 characters or fewer.',
            'first_name.regex' => 'Remove unsupported characters from your first name.',
            'last_name.required' => 'Enter your last name.',
            'last_name.string' => 'Enter your last name.',
            'last_name.max' => 'Keep your last name to 100 characters or fewer.',
            'last_name.regex' => 'Remove unsupported characters from your last name.',
            'email.required' => 'Enter your email address.',
            'email.string' => 'Enter an email address like name@example.com.',
            'email.max' => 'Enter an email address like name@example.com.',
            'email.email' => 'Enter an email address like name@example.com.',
            'email.unique' => self::DUPLICATE_EMAIL_MESSAGE,
            'password.required' => 'Create a password.',
            'password.string' => 'Create a password.',
            'password.min' => 'Use at least 12 characters.',
            'password.max' => 'Use 128 characters or fewer.',
            'password.confirmed' => "Passwords don't match. Enter the same password in both fields.",
            'password_confirmation.required' => 'Re-enter your password.',
            'password_confirmation.string' => 'Re-enter your password.',
        ];
    }
}
