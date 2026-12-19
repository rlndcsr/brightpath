<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One skill of a Coach profile (data-model §3.6). name is the normalized display name; name_key is its NFC,
 * fully case-folded comparison key (App\Coach\Support\CoachText::key()). The set is replaced as a whole.
 */
#[Fillable(['name', 'name_key', 'position'])]
#[Hidden(['id', 'coach_profile_id', 'name_key'])]
class CoachProfileSkill extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['position' => 'integer'];
    }

    /**
     * @return BelongsTo<CoachProfile, $this>
     */
    public function profile(): BelongsTo
    {
        return $this->belongsTo(CoachProfile::class, 'coach_profile_id');
    }
}
