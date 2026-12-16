<?php

namespace App\Models;

use App\Support\CompanyName;
use Illuminate\Database\Eloquent\Model;

/** One row of the Home Office register of licensed sponsors. */
class Sponsor extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    public static function isSponsor(?string $company): bool
    {
        $name = CompanyName::normalize($company);

        return $name !== '' && static::query()->where('normalized_name', $name)->exists();
    }
}
