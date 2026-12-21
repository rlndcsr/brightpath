<?php

namespace App\Models;

use App\Coach\Support\FailClosedEnum;
use App\Enums\EmailVerificationStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One counted verification-email request; a "sent" row is also a link (Feature 003, data-model §2).
 *
 * Nothing is mass assignable: rows are written only by IssueEmailVerification and ConfirmEmailVerification with
 * explicit attribute assignment. The hashes are never serialized. The raw token is never stored.
 *
 * @property int $id
 * @property int $user_id
 * @property string $email_hash
 * @property string|null $token_hash
 * @property EmailVerificationStatus|null $status
 * @property Carbon $requested_at
 * @property Carbon $expires_at
 * @property Carbon|null $sent_at
 * @property Carbon|null $consumed_at
 */
#[Fillable([])]
#[Hidden(['email_hash', 'token_hash'])]
class EmailVerification extends Model
{
    use MassPrunable;

    /** Retention of unconsumed rows (PD-C, research R17). */
    public const RETENTION_DAYS = 7;

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => FailClosedEnum::class.':'.EmailVerificationStatus::class,
            'requested_at' => 'datetime',
            'expires_at' => 'datetime',
            'sent_at' => 'datetime',
            'consumed_at' => 'datetime',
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
     * Unconsumed rows requested more than 7 days ago: expired, superseded, failed and abandoned pending rows. Never a
     * consumed row (current evidence), a row counted by the limits (last hour) or a usable link (60 minutes).
     * Production scheduling of model:prune is release prerequisite PR-P1.
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()
            ->whereNull('consumed_at')
            ->where('requested_at', '<', now()->subDays(self::RETENTION_DAYS));
    }
}
