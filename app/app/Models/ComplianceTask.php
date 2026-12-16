<?php

namespace App\Models;

use App\Enums\TaskKind;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A BU paperwork step with a due date: approval, ILOs, visa forms, manager form, coursework. */
class ComplianceTask extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'kind' => TaskKind::class,
            'due_at' => 'datetime',
            'done_at' => 'datetime',
        ];
    }

    public function placement(): BelongsTo
    {
        return $this->belongsTo(Placement::class);
    }

    public function scopePending(Builder $query): void
    {
        $query->whereNull('done_at');
    }

    public function isOverdue(): bool
    {
        return $this->done_at === null && $this->due_at->isPast();
    }
}
