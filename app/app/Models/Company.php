<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A firm worth writing to even when it has not advertised a role. Added by hand. */
class Company extends Model
{
    public const STATUSES = ['new' => 'New', 'contacted' => 'Contacted', 'replied' => 'Replied', 'not_interested' => 'Not interested'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'sic_codes' => 'array',
            'is_target' => 'boolean',
        ];
    }
}
