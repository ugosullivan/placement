<?php

namespace App\Filament\Resources;

use App\Models\JobListing;
use App\Services\Cv\CvFileReader;
use Filament\Forms\Components\FileUpload;

/** The "CV for this job" upload, the same on Roles and Placements. */
final class OwnCvUpload
{
    public static function make(): FileUpload
    {
        return FileUpload::make('cv_file')
            ->label('CV for this job')
            ->helperText('PDF or Word (.docx), up to 5 MB. This file is compared with the advert. Leave it empty to use your CV profile.')
            ->disk('local')
            ->directory(JobListing::OWN_CV_FOLDER)
            ->visibility('private')
            ->acceptedFileTypes(CvFileReader::TYPES)
            ->maxSize(5120)
            ->storeFileNamesIn('cv_file_name')
            ->downloadable()
            ->columnSpanFull();
    }
}
