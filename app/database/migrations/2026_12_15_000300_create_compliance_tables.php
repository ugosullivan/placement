<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per placement week, pre-filled with the contracted hours once
        // the week has ended. Only weeks that differ need editing.
        Schema::create('hour_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('placement_id')->constrained()->cascadeOnDelete();
            $table->date('week_start');
            $table->decimal('hours', 4, 1);
            $table->boolean('is_estimate')->default(true);
            $table->string('note')->nullable();
            $table->timestamps();

            $table->unique(['placement_id', 'week_start']);
        });

        // BU paperwork: generated from the placement's dates, ticked off when done.
        Schema::create('compliance_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('placement_id')->constrained()->cascadeOnDelete();
            $table->string('key');
            $table->string('kind', 20);
            $table->string('title');
            $table->text('detail')->nullable();
            $table->dateTime('due_at')->index();
            $table->dateTime('done_at')->nullable();
            $table->timestamps();

            $table->unique(['placement_id', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('compliance_tasks');
        Schema::dropIfExists('hour_logs');
    }
};
