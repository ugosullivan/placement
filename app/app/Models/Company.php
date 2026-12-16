<?php

namespace App\Models;

use App\Support\CompanyName;
use Illuminate\Database\Eloquent\Model;

/**
 * A firm to watch. With ats + ats_slug its Greenhouse / Lever / Ashby board is
 * fetched every night; from Companies House it is a speculative-application lead.
 */
class Company extends Model
{
    public const ATS = ['greenhouse' => 'Greenhouse', 'lever' => 'Lever', 'ashby' => 'Ashby'];

    public const STATUSES = ['new' => 'New', 'contacted' => 'Contacted', 'replied' => 'Replied', 'not_interested' => 'Not interested'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'sic_codes' => 'array',
            'is_target' => 'boolean',
            'is_sponsor' => 'boolean',
            'ats_checked_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $company): void {
            $company->normalized_name = CompanyName::normalize($company->name);
        });
    }
}
