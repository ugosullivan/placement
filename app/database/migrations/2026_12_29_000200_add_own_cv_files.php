<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['job_listings', 'placements'];

    public function up(): void
    {
        // A CV uploaded for one job, and the text read from it for grading.
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->string('cv_file')->nullable();
                $table->string('cv_file_name')->nullable();
                $table->longText('cv_text')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn(['cv_file', 'cv_file_name', 'cv_text']));
        }
    }
};
