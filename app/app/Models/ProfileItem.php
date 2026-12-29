<?php

namespace App\Models;

use App\Enums\ProfileSection;
use App\Services\Jobs\ListingGrader;
use Illuminate\Database\Eloquent\Model;

/**
 * One entry of the master CV (a degree, a job, a project, a skills line).
 * bullets is a list of plain strings; themes are worked out from the text.
 */
class ProfileItem extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'section' => ProfileSection::class,
            'bullets' => 'array',
        ];
    }

    protected static function booted(): void
    {
        // Open roles are graded against the CV, so a CV change grades them again:
        // once, after the response, however many entries changed (same name).
        $regrade = fn () => defer(fn () => app(ListingGrader::class)->regradeOpen(), 'regrade-roles');

        static::saved($regrade);
        static::deleted($regrade);
    }

    /** @return list<string> */
    public function bulletList(): array
    {
        return array_values(array_filter(array_map(
            fn ($bullet) => trim(is_array($bullet) ? ($bullet['text'] ?? '') : (string) $bullet),
            $this->bullets ?? [],
        )));
    }
}
