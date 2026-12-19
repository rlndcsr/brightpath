<?php

namespace App\Models;

use App\Coach\Support\FailClosedEnum;
use App\Enums\CoachPhotoState;
use Database\Factories\CoachPhotoFactory;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A Coach photo reservation or sanitized image (data-model §3.1; research R10).
 *
 * Nothing is mass assignable: only App\Coach\Photos\CoachPhotoStore and the domain actions change photos,
 * attribute by attribute, under the account lock. The internal ID, owner and storage path are never
 * serialized; public_id (an uppercase ULID) is the only identifier a client ever sees.
 *
 * @property CoachPhotoState|null $state null when the stored value is unknown (fails closed)
 */
#[Hidden(['id', 'user_id', 'path', 'created_at', 'updated_at'])]
class CoachPhoto extends Model
{
    /** @use HasFactory<CoachPhotoFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::creating(function (CoachPhoto $photo) {
            $photo->public_id ??= (string) Str::ulid();
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'state' => FailClosedEnum::class.':'.CoachPhotoState::class,
            'width' => 'integer',
            'height' => 'integer',
            'size_bytes' => 'integer',
            'state_changed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
