<?php

namespace App\Models;

use Database\Factories\UserProfileFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The shared, private personal profile of an account (data-model.md UserProfile). Exactly one per user.
 * user_id is never mass assignable: the owner is always set through the relationship.
 */
#[Fillable(['first_name', 'middle_name', 'last_name', 'suffix', 'display_name', 'bio', 'mobile_number'])]
class UserProfile extends Model
{
    /** @use HasFactory<UserProfileFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
