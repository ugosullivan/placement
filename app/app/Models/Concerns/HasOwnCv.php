<?php

namespace App\Models\Concerns;

use App\Services\Cv\CvFileReader;
use Illuminate\Support\Facades\Storage;

/**
 * A CV file uploaded for this one job: cv_file (path on the private disk),
 * cv_file_name (the name it was uploaded with) and cv_text (read from it).
 */
trait HasOwnCv
{
    public const OWN_CV_FOLDER = 'own-cvs';

    protected static function bootHasOwnCv(): void
    {
        static::saving(function (self $model): void {
            if ($model->isDirty('cv_file')) {
                $model->cv_text = $model->cv_file ? app(CvFileReader::class)->text($model->cv_file) : null;
                $model->cv_file_name = $model->cv_file ? $model->cv_file_name : null;
            }
        });

        // Replaced, removed or deleted: the old file is no longer needed.
        static::updated(function (self $model): void {
            if ($model->wasChanged('cv_file') && ($old = $model->getPrevious()['cv_file'] ?? null)) {
                Storage::disk('local')->delete($old);
            }
        });

        static::deleted(function (self $model): void {
            if ($model->cv_file) {
                Storage::disk('local')->delete($model->cv_file);
            }
        });
    }

    public function hasOwnCv(): bool
    {
        return filled($this->cv_file);
    }
}
