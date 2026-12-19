<?php

namespace App\Coach\Support;

use Closure;
use Illuminate\Support\Facades\Validator as ValidatorFactory;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;

/**
 * Validation of a Coach request envelope: the tokens, step and option keys around the professional fields.
 *
 * Only the listed keys are accepted; any other top-level key is rejected with "This field can't be changed here."
 * (FR-049, SPR-002). A missing or malformed token, step or option gives "Reload the page and try again."
 * (contracts §9). The professional fields themselves are validated by CoachRules.
 */
final class CoachInput
{
    /**
     * @param  array<array-key, mixed>  $input
     * @param  array<string, list<mixed>>  $rules  the rules of every accepted key
     * @param  (Closure(Validator): void)|null  $after
     * @return array<string, mixed> the validated keys that are present
     *
     * @throws ValidationException
     */
    public static function envelope(array $input, array $rules, ?Closure $after = null): array
    {
        $messages = [];
        foreach (array_keys($rules) as $key) {
            $messages["{$key}.*"] = CoachRules::RELOAD_MESSAGE;
        }

        $validator = ValidatorFactory::make($input, $rules, $messages);
        $validator->after(function (Validator $validator) use ($input, $rules, $after) {
            foreach (array_keys($input) as $key) {
                if (! array_key_exists($key, $rules)) {
                    $validator->errors()->add((string) $key, CoachRules::UNKNOWN_KEY_MESSAGE);
                }
            }

            if ($after !== null && $validator->errors()->isEmpty()) {
                $after($validator);
            }
        });

        return $validator->validate();
    }
}
