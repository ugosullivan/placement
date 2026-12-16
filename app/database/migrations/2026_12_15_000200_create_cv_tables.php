<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The master CV: every education, experience, project and skill entry,
        // with all its bullets. Each generated CV picks from these.
        Schema::create('profile_items', function (Blueprint $table) {
            $table->id();
            $table->string('section', 20)->index();
            $table->string('title');
            $table->string('organisation')->nullable();
            $table->string('location')->nullable();
            $table->string('period')->nullable();
            $table->json('bullets')->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::table('placements', function (Blueprint $table) {
            $table->foreignId('job_listing_id')->nullable()->after('id')->constrained('job_listings')->nullOnDelete();
            $table->longText('description')->nullable()->after('notes');
            $table->string('cv_path')->nullable();
            $table->timestamp('cv_generated_at')->nullable();
            $table->text('cover_letter')->nullable();
            $table->json('keyword_report')->nullable();
            // Filled once there is an offer (Phase 4).
            $table->date('start_on')->nullable();
            $table->date('end_on')->nullable();
            $table->decimal('weekly_hours', 4, 1)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('placements', function (Blueprint $table) {
            $table->dropConstrainedForeignId('job_listing_id');
            $table->dropColumn(['description', 'cv_path', 'cv_generated_at', 'cover_letter', 'keyword_report', 'start_on', 'end_on', 'weekly_hours']);
        });

        Schema::dropIfExists('profile_items');
    }
};
