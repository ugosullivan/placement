<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('placements', function (Blueprint $table) {
            $table->id();
            $table->string('company');
            $table->string('role');
            $table->string('url', 2048)->nullable();
            $table->string('status', 20)->default('saved')->index();
            $table->date('applied_on')->nullable();
            $table->date('deadline_on')->nullable();
            $table->date('follow_up_on')->nullable();
            $table->string('location')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('placements');
    }
};
