<?php

namespace App\Coach\Support;

use BackedEnum;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Enum cast that fails closed (data-model §1, §9; the Feature 001 convention of User::isActive()).
 *
 * Reading an unknown stored value yields null instead of throwing, so callers treat it as "no capability"
 * rather than as any real state. Writing accepts only a case of the enum (or its exact backing value), so the
 * application can never store an unknown value.
 *
 * Usage: 'participation_status' => FailClosedEnum::class.':'.ParticipationStatus::class
 *
 * @implements CastsAttributes<BackedEnum|null, BackedEnum|string|null>
 */
class FailClosedEnum implements CastsAttributes
{
    /**
     * @param  class-string<BackedEnum>  $enum
     */
    public function __construct(private readonly string $enum) {}

    public function get(Model $model, string $key, mixed $value, array $attributes): ?BackedEnum
    {
        if ($value === null) {
            return null;
        }

        return is_string($value) || is_int($value) ? ($this->enum)::tryFrom($value) : null;
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        if ($value instanceof $this->enum) {
            return (string) $value->value;
        }

        if ((is_string($value) || is_int($value)) && ($this->enum)::tryFrom($value) !== null) {
            return (string) $value;
        }

        throw new InvalidArgumentException("Unsupported value for {$key}.");
    }
}
