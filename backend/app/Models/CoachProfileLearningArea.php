<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One catalog learning area of a Coach profile (data-model §3.5). The set is replaced as a whole on each save.
 */
#[Fillable(['learning_area', 'position'])]
#[Hidden(['id', 'coach_profile_id'])]
class CoachProfileLearningArea extends Model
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
