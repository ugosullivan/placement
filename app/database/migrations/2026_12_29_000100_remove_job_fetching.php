<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The grade is now half BU rules, half CV match; keep both parts.
        Schema::table('job_listings', function (Blueprint $table) {
            $table->smallInteger('rules_score')->nullable()->after('score');
            $table->unsignedTinyInteger('cv_match')->nullable()->after('rules_score');
            $table->json('cv_matched')->nullable()->after('cv_match');
            $table->json('cv_missing')->nullable()->after('cv_matched');
        });

        // Companies are added by hand: no job boards, no sponsor register.
        Schema::table('companies', function (Blueprint $table) {
            $table->dropIndex(['normalized_name']);
        });
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn(['normalized_name', 'ats', 'ats_slug', 'ats_checked_at', 'ats_error', 'is_sponsor']);
        });

        Schema::dropIfExists('sponsors');
    }

    public function down(): void
    {
        Schema::create('sponsors', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('normalized_name')->index();
            $table->string('town')->nullable();
            $table->string('route')->nullable();
        });

        Schema::table('companies', function (Blueprint $table) {
            $table->string('normalized_name')->default('')->index();
            $table->string('ats', 20)->nullable();
            $table->string('ats_slug')->nullable();
            $table->timestamp('ats_checked_at')->nullable();
            $table->string('ats_error')->nullable();
            $table->boolean('is_sponsor')->default(false);
        });

        Schema::table('job_listings', function (Blueprint $table) {
            $table->dropColumn(['rules_score', 'cv_match', 'cv_matched', 'cv_missing']);
        });
    }
};
