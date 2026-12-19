<?php

namespace App\Models;

use App\Coach\Support\FailClosedEnum;
use App\Enums\ActivationBasis;
use App\Enums\CoachLifecycleStatus;
use App\Enums\ParticipationStatus;
use Database\Factories\CoachProfileFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * The single persistent professional profile of an account (data-model §3.3).
 *
 * Only the professional text fields are mass assignable. Ownership, participation status, the restriction
 * overlay, the activation basis, the photo reference and both revision counters are set only by the domain
 * actions and CoachRestrictionService, attribute by attribute, under the account lock (data-model §1).
 *
 * The activation basis is written once at insert. The updating hook refuses any later change through an
 * Eloquent save; Coach code never writes Coach tables through the query builder (research R8). Direct SQL is
 * outside the application's control and is not claimed to be prevented.
 *
 * @property ParticipationStatus|null $participation_status null when the stored value is unknown (fails closed)
 * @property ActivationBasis|null $activation_basis
 */
#[Fillable(['headline', 'introduction', 'experience', 'education', 'certifications', 'portfolio_links'])]
#[Hidden(['id', 'user_id', 'photo_id', 'participation_status', 'restricted_at', 'activation_basis', 'activated_at',
    'revision', 'status_revision', 'created_at', 'updated_at'])]
class CoachProfile extends Model
{
    /** @use HasFactory<CoachProfileFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::updating(function (CoachProfile $profile) {
            if ($profile->isDirty('activation_basis')) {
                throw new LogicException('The activation basis of a Coach profile cannot be changed.');
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'portfolio_links' => 'array',
            'participation_status' => FailClosedEnum::class.':'.ParticipationStatus::class,
            'activation_basis' => FailClosedEnum::class.':'.ActivationBasis::class,
            'restricted_at' => 'datetime',
            'activated_at' => 'datetime',
            'revision' => 'integer',
            'status_revision' => 'integer',
        ];
    }

    public function isRestricted(): bool
    {
        return $this->restricted_at !== null;
    }

    /**
     * The status shown to the Coach: Suspended while restricted, otherwise the participation status (FR-079).
     * Null when the stored participation status is unknown (fails closed).
     */
    public function lifecycleStatus(): ?CoachLifecycleStatus
    {
        if ($this->isRestricted()) {
            return CoachLifecycleStatus::Suspended;
        }

        return $this->participation_status?->lifecycleStatus();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<CoachPhoto, $this>
     */
    public function photo(): BelongsTo
    {
        return $this->belongsTo(CoachPhoto::class, 'photo_id');
    }

    /**
     * @return HasMany<CoachProfileLanguage, $this>
     */
    public function languages(): HasMany
    {
        return $this->hasMany(CoachProfileLanguage::class)->orderBy('position');
    }

    /**
     * @return HasMany<CoachProfileLearningArea, $this>
     */
    public function learningAreas(): HasMany
    {
        return $this->hasMany(CoachProfileLearningArea::class)->orderBy('position');
    }

    /**
     * @return HasMany<CoachProfileSkill, $this>
     */
    public function skills(): HasMany
    {
        return $this->hasMany(CoachProfileSkill::class)->orderBy('position');
    }

    /**
     * @return HasMany<CoachStatusEvent, $this>
     */
    public function statusEvents(): HasMany
    {
        return $this->hasMany(CoachStatusEvent::class)->orderBy('id');
    }
}
