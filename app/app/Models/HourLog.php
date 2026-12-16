<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Hours worked in one placement week (Monday start). */
class HourLog extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'week_start' => 'date',
            'hours' => 'float',
            'is_estimate' => 'boolean',
        ];
    }

    public function placement(): BelongsTo
    {
        return $this->belongsTo(Placement::class);
    }

    public function isShort(): bool
    {
        return $this->hours < config('placement.rules.min_weekly_hours');
    }
}
