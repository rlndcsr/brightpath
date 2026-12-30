<?php

namespace App\Models;

use App\Coach\Support\FailClosedEnum;
use App\Enums\LearningArea;
use App\Enums\ServiceDeliveryFormat;
use App\Enums\ServiceExperienceLevel;
use App\Enums\ServiceStatus;
use Database\Factories\CoachServiceFactory;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use LogicException;

/**
 * One learning offering of a Coach profile (Feature 004 data-model §1).
 *
 * Nothing is mass assignable and everything is hidden: the domain actions set each column under the account lock, and
 * CoachServiceResource is the only serialized form. A service is never deleted through the application (FR-036), its
 * owner and identity never change (FR-004), and an Archived status is final (FR-035).
 *
 * @property ServiceStatus|null $status null when the stored value is unknown (fails closed)
 */
#[Hidden(['id', 'public_id', 'coach_profile_id', 'creation_key', 'status', 'title', 'learning_area', 'description',
    'skills', 'experience_level', 'outcomes', 'preparation', 'delivery_format', 'area_id', 'area_name', 'city_id',
    'city_name', 'duration_minutes', 'price_centavos', 'restricted_at', 'restriction_explanation', 'revision',
    'created_at', 'updated_at'])]
class CoachService extends Model
{
    /** @use HasFactory<CoachServiceFactory> */
    use HasFactory;

    /** The FR-009 information columns, in display order. */
    public const INFORMATION = ['title', 'learning_area', 'description', 'skills', 'experience_level', 'outcomes',
        'preparation', 'delivery_format', 'area_id', 'area_name', 'city_id', 'city_name', 'duration_minutes',
        'price_centavos'];

    protected static function booted(): void
    {
        static::creating(function (CoachService $service) {
            $service->public_id ??= (string) Str::ulid();
        });

        static::updating(function (CoachService $service) {
            if ($service->isDirty(['public_id', 'coach_profile_id', 'creation_key'])) {
                throw new LogicException('The identity and owner of a service cannot be changed.');
            }

            if ($service->getRawOriginal('status') === ServiceStatus::Archived->value
                && $service->isDirty(['status', ...self::INFORMATION])) {
                throw new LogicException('An archived service cannot be changed.');
            }
        });

        static::deleting(function () {
            throw new LogicException('Services are archived, never deleted.');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => FailClosedEnum::class.':'.ServiceStatus::class,
            'learning_area' => FailClosedEnum::class.':'.LearningArea::class,
            'experience_level' => FailClosedEnum::class.':'.ServiceExperienceLevel::class,
            'delivery_format' => FailClosedEnum::class.':'.ServiceDeliveryFormat::class,
            'skills' => 'array',
            'outcomes' => 'array',
            'duration_minutes' => 'integer',
            'price_centavos' => 'integer',
            'restricted_at' => 'datetime',
            'revision' => 'integer',
        ];
    }

    public function isRestricted(): bool
    {
        return $this->restricted_at !== null;
    }

    /**
     * The saved FR-009 information as plain values, keyed by column.
     *
     * @return array<string, mixed>
     */
    public function information(): array
    {
        return [
            'title' => $this->title,
            'learning_area' => $this->learning_area?->value,
            'description' => $this->description,
            'skills' => array_values((array) $this->skills),
            'experience_level' => $this->experience_level?->value,
            'outcomes' => array_values((array) $this->outcomes),
            'preparation' => $this->preparation,
            'delivery_format' => $this->delivery_format?->value,
            'area_id' => $this->area_id,
            'area_name' => $this->area_name,
            'city_id' => $this->city_id,
            'city_name' => $this->city_name,
            'duration_minutes' => $this->duration_minutes,
            'price_centavos' => $this->price_centavos,
        ];
    }

    /**
     * Set every information column from a validated document (App\CoachServices\ServiceRules).
     *
     * @param  array<string, mixed>  $information
     */
    public function setInformation(array $information): void
    {
        foreach (self::INFORMATION as $column) {
            $this->setAttribute($column, $information[$column]);
        }
    }

    /**
     * @return BelongsTo<CoachProfile, $this>
     */
    public function profile(): BelongsTo
    {
        return $this->belongsTo(CoachProfile::class, 'coach_profile_id');
    }

    /**
     * @return HasMany<CoachServiceRestrictionEvent, $this>
     */
    public function restrictionEvents(): HasMany
    {
        return $this->hasMany(CoachServiceRestrictionEvent::class)->orderBy('id');
    }
}
