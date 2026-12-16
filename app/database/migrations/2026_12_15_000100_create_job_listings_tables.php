<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Roles found by the nightly fetch (Reed, Adzuna, company ATS feeds).
        // Not called "jobs": Laravel's queue already owns that table.
        Schema::create('job_listings', function (Blueprint $table) {
            $table->id();
            $table->string('source', 20);
            $table->string('external_id');
            $table->string('title');
            $table->string('company')->nullable();
            $table->string('url', 2048)->nullable();
            $table->string('location')->nullable();
            $table->longText('description')->nullable();
            $table->unsignedInteger('salary_min')->nullable();
            $table->unsignedInteger('salary_max')->nullable();
            $table->string('contract_type', 30)->nullable();
            $table->string('hours_type', 30)->nullable();
            $table->string('start_text')->nullable();
            $table->string('duration_text')->nullable();
            $table->string('visa_text')->nullable();
            $table->date('posted_on')->nullable();
            $table->date('closing_on')->nullable()->index();
            $table->smallInteger('score')->default(0)->index();
            $table->string('bu_flag', 10)->default('check')->index();
            $table->json('reasons')->nullable();
            $table->boolean('is_sponsor')->default(false);
            $table->string('status', 20)->default('new')->index();
            $table->foreignId('duplicate_of_id')->nullable()->constrained('job_listings')->nullOnDelete();
            $table->timestamp('first_seen_at')->nullable()->index();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('shortlisted_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->unique(['source', 'external_id']);
        });

        // Firms: from Companies House (speculative applications) or added by hand
        // with an ATS slug so their Greenhouse / Lever / Ashby board is fetched.
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('normalized_name')->index();
            $table->string('company_number', 20)->nullable()->unique();
            $table->string('locality')->nullable();
            $table->string('postcode', 12)->nullable();
            $table->json('sic_codes')->nullable();
            $table->string('website')->nullable();
            $table->string('source', 20)->default('manual');
            $table->string('ats', 20)->nullable();
            $table->string('ats_slug')->nullable();
            $table->timestamp('ats_checked_at')->nullable();
            $table->string('ats_error')->nullable();
            $table->boolean('is_target')->default(false)->index();
            $table->boolean('is_sponsor')->default(false);
            $table->string('status', 20)->default('new')->index();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        // Home Office register of licensed sponsors (workers), refreshed weekly.
        Schema::create('sponsors', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('normalized_name')->index();
            $table->string('town')->nullable();
            $table->string('route')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sponsors');
        Schema::dropIfExists('companies');
        Schema::dropIfExists('job_listings');
    }
};
