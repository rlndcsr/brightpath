<?php

namespace App\Http\Requests\Profile;

use App\Http\Requests\Auth\RegisterRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

/**
 * Personal profile update (Increment 3; data-model.md ProfileUpdateInput and UserProfile; FR-083, FR-085 to FR-088;
 * contracts/profile-api.md). Partial update: only the keys sent are validated and changed.
 *
 * The owner is never taken from the request: the controller always uses the session user. Every non-permitted
 * key in the body (email, password, status, user_id, ...) is rejected, so nothing is saved for that request.
 */
class UpdateProfileRequest extends FormRequest
{
    /** Field => [label, maximum length in code points]. Name-like fields share the Increment 2 name rule. */
    private const NAME_FIELDS = [
        'first_name' => ['first name', 100],
        'middle_name' => ['middle name', 100],
        'last_name' => ['last name', 100],
        'suffix' => ['suffix', 20],
        'display_name' => ['display name', 100],
    ];

    private const REQUIRED_FIELDS = ['first_name', 'last_name'];

    public const PERMITTED = ['first_name', 'middle_name', 'last_name', 'suffix', 'display_name', 'bio', 'mobile_number'];

    public const BIO_MAX = 500;

    /**
     * Line breaks and tabs are allowed in the bio; other control and bidi override/isolate characters are not.
     * Public so the Coach multi-line fields (Feature 002, research R11) use exactly the same rule.
     */
    public const BIO_PATTERN = '/^[^\x{0}-\x{8}\x{B}-\x{1F}\x{7F}-\x{9F}\x{202A}-\x{202E}\x{2066}-\x{2069}]*$/u';

    /** Normalized Philippine mobile number (R40). */
    private const MOBILE_PATTERN = '/^\+639\d{9}$/';

    private const MOBILE_MESSAGE = 'Enter a Philippine mobile number, like 0917 123 4567.';

    /** Access is decided by the route middleware (auth:sanctum, account.active); ownership by the controller. */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];
        // all(), not get(): get() throws (400) on array values, which must reach validation as a 422 instead.
        $body = $this->request->all();

        foreach (self::PERMITTED as $field) {
            if (! is_string($value = $body[$field] ?? null)) {
                continue;
            }

            if ($field === 'bio') {
                $value = str_replace(["\r\n", "\r"], "\n", $value);
            }

            $value = Str::trim($value);

            if ($field === 'mobile_number' && $value !== '') {
                $value = self::normalizeMobile($value);
            }

            // Empty optional values are cleared (BR-8); empty required values stay empty so "required" reports them.
            $normalized[$field] = $value === '' && ! in_array($field, self::REQUIRED_FIELDS, true) ? null : $value;
        }

        $this->merge($normalized);
    }

    /**
     * 0917 123 4567, 0917-123-4567, 639171234567 and +63 917 123 4567 all become +639171234567. Anything else is
     * returned without separators, so the format rule rejects it.
     */
    public static function normalizeMobile(string $value): string
    {
        $digits = preg_replace('/[\s\-.()]/u', '', $value) ?? $value;

        return preg_match('/^(?:\+?63|0)(9\d{9})$/', $digits, $match) === 1 ? '+63'.$match[1] : $digits;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [];

        foreach (self::NAME_FIELDS as $field => [, $max]) {
            $presence = in_array($field, self::REQUIRED_FIELDS, true) ? 'required' : 'nullable';
            $rules[$field] = ['sometimes', 'bail', $presence, 'string', 'max:'.$max, 'regex:'.RegisterRequest::NAME_PATTERN];
        }

        $rules['bio'] = ['sometimes', 'bail', 'nullable', 'string', 'max:'.self::BIO_MAX, 'regex:'.self::BIO_PATTERN];
        $rules['mobile_number'] = ['sometimes', 'bail', 'nullable', 'string', 'max:20', 'regex:'.self::MOBILE_PATTERN];

        return $rules;
    }

    /**
     * Rejects every body key that is not a permitted profile field (FR-088). Query parameters are not profile
     * input and never select a profile, so they are not inspected here.
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                foreach ($this->request->keys() as $key) {
                    if (! in_array($key, self::PERMITTED, true)) {
                        $validator->errors()->add((string) $key, "This field can't be changed here.");
                    }
                }
            },
        ];
    }

    /**
     * Copy from contracts/profile-api.md; the frontend shows these verbatim.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        $messages = [];

        foreach (self::NAME_FIELDS as $field => [$label, $max]) {
            $messages[$field.'.required'] = "Enter your {$label}.";
            $messages[$field.'.string'] = "Remove unsupported characters from your {$label}.";
            $messages[$field.'.max'] = "Keep your {$label} to {$max} characters or fewer.";
            $messages[$field.'.regex'] = "Remove unsupported characters from your {$label}.";
        }

        $messages['bio.string'] = 'Remove unsupported characters from your bio.';
        $messages['bio.max'] = 'Keep your bio to '.self::BIO_MAX.' characters or fewer.';
        $messages['bio.regex'] = 'Remove unsupported characters from your bio.';
        $messages['mobile_number.string'] = self::MOBILE_MESSAGE;
        $messages['mobile_number.max'] = self::MOBILE_MESSAGE;
        $messages['mobile_number.regex'] = self::MOBILE_MESSAGE;

        return $messages;
    }
}
