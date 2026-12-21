<?php

namespace App\Models;

use App\Enums\AccountStatus;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

/**
 * A BrightPath account (data-model.md User). Personal names live in UserProfile.
 *
 * Only email and password are mass assignable (FR-044). status, email_verified_at, remember_token and
 * remember_expires_at are never user-assignable. remember_expires_at is backend-only (OD-1).
 */
#[Fillable(['email', 'password'])]
#[Hidden(['password', 'remember_token', 'remember_expires_at'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /** Remember Me lifetime in minutes (D-AUTH.4): 30 days. */
    public const REMEMBER_MINUTES = 43200;

    /**
     * New accounts are active (OD-2). Mirrors the column default so in-memory models agree with storage.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'remember_expires_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * Emails are stored trimmed and lowercase on every write (FR-048).
     */
    protected function email(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value) => $value === null ? null : Str::lower(trim($value)),
        );
    }

    /**
     * @return HasOne<UserProfile, $this>
     */
    public function profile(): HasOne
    {
        return $this->hasOne(UserProfile::class);
    }

    /**
     * The account's Coach profile, if it has activated (Feature 002, data-model §3.3).
     *
     * @return HasOne<CoachProfile, $this>
     */
    public function coachProfile(): HasOne
    {
        return $this->hasOne(CoachProfile::class);
    }

    /**
     * The account's unfinished Coach onboarding draft, if any (Feature 002, data-model §3.2).
     *
     * @return HasOne<CoachOnboardingDraft, $this>
     */
    public function coachOnboardingDraft(): HasOne
    {
        return $this->hasOne(CoachOnboardingDraft::class);
    }

    /**
     * Every Coach photo row the account owns, in any state (Feature 002, data-model §3.1).
     *
     * @return HasMany<CoachPhoto, $this>
     */
    public function coachPhotos(): HasMany
    {
        return $this->hasMany(CoachPhoto::class);
    }

    /**
     * Every verification-email request of the account (Feature 003, data-model §2).
     *
     * @return HasMany<EmailVerification, $this>
     */
    public function emailVerifications(): HasMany
    {
        return $this->hasMany(EmailVerification::class);
    }

    /**
     * Only the "active" status grants access. Unknown or missing values fail closed (FR-043).
     */
    public function isActive(): bool
    {
        $status = $this->getAttribute('status');

        return is_string($status) && AccountStatus::tryFrom($status)?->grantsAccess() === true;
    }

    /**
     * Whether the stored Remember Me credential is still within its server-side lifetime (OD-1).
     */
    public function hasCurrentRememberedLogin(): bool
    {
        return ! empty($this->getRememberToken())
            && $this->remember_expires_at !== null
            && $this->remember_expires_at->isFuture();
    }

    /**
     * Prepare a remembered sign-in: reuse a current credential, otherwise issue a brand-new token with a
     * fresh 30-day bound. An existing bound is never extended (OD-1).
     */
    public function prepareRememberedLogin(): void
    {
        if ($this->hasCurrentRememberedLogin()) {
            return;
        }

        $this->forceFill([
            'remember_token' => Str::random(60),
            'remember_expires_at' => now()->addMinutes(self::REMEMBER_MINUTES),
        ]);

        static::withoutTimestamps(fn () => $this->save());
    }

    /**
     * Revoke every remembered sign-in for this account: a new random token invalidates all existing
     * recaller cookies, and the server-side bound is cleared (Sign Out, expiry, restriction).
     */
    public function revokeRememberedLogins(): void
    {
        $this->forceFill([
            'remember_token' => Str::random(60),
            'remember_expires_at' => null,
        ]);

        static::withoutTimestamps(fn () => $this->save());
    }
}
