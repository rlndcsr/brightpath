<?php

namespace App\Models;

use Database\Factories\CoachOnboardingDraftFactory;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * The single private, resumable onboarding draft of an account without a Coach profile (data-model §3.2, §4).
 *
 * Nothing is mass assignable: the draft actions set the content, step, photo and revision under the account
 * lock. public_id is the draft generation identifier (draft_id in the API), a new uppercase ULID per draft.
 */
#[Hidden(['id', 'user_id', 'photo_id', 'created_at', 'updated_at'])]
class CoachOnboardingDraft extends Model
{
    /** @use HasFactory<CoachOnboardingDraftFactory> */
    use HasFactory;

    /** Version of the data document shape (data-model §4). */
    public const SCHEMA_VERSION = 1;

    /** @var array<string, mixed> */
    protected $attributes = [
        'current_step' => 1,
        'schema_version' => self::SCHEMA_VERSION,
        'revision' => 1,
    ];

    /**
     * The data document of a new draft: every key of data-model §4, empty.
     *
     * @return array<string, mixed>
     */
    public static function emptyData(): array
    {
        return [
            'headline' => null,
            'introduction' => null,
            'languages' => [],
            'learning_areas' => [],
            'skills' => [],
            'experience' => null,
            'education' => null,
            'certifications' => null,
            'portfolio_links' => [],
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (CoachOnboardingDraft $draft) {
            $draft->public_id ??= (string) Str::ulid();
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'data' => 'array',
            'current_step' => 'integer',
            'schema_version' => 'integer',
            'revision' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The draft's attached photo, if any.
     *
     * @return BelongsTo<CoachPhoto, $this>
     */
    public function photo(): BelongsTo
    {
        return $this->belongsTo(CoachPhoto::class, 'photo_id');
    }
}
