<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Separate class: MySQL commits on schema changes, which RefreshDatabase cannot undo. */
class MigrationTest extends TestCase
{
    use DatabaseMigrations;

    public function test_the_latest_migrations_roll_back_and_run_again(): void
    {
        $this->artisan('migrate:rollback', ['--step' => 2])->assertSuccessful();
        $this->assertTrue(Schema::hasTable('sponsors'));
        $this->assertTrue(Schema::hasColumn('companies', 'normalized_name'));

        $this->artisan('migrate')->assertSuccessful();
        $this->assertFalse(Schema::hasTable('sponsors'));
        $this->assertTrue(Schema::hasColumns('job_listings', ['cv_match', 'cv_file', 'cv_text']));
    }
}
