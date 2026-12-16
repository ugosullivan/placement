<?php

namespace Tests\Feature;

use App\Enums\PlacementStatus;
use App\Models\ComplianceTask;
use App\Models\HourLog;
use App\Models\JobListing;
use App\Models\Placement;
use App\Services\Compliance\ComplianceScheduler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ComplianceTest extends TestCase
{
    use RefreshDatabase;

    public function test_applying_sets_the_follow_up_date(): void
    {
        $placement = Placement::create(['company' => 'Acme', 'role' => 'Intern']);
        $placement->advance();

        $this->assertSame(today()->toDateString(), $placement->applied_on->toDateString());
        $this->assertSame(today()->addDays(Placement::FOLLOW_UP_DAYS)->toDateString(), $placement->follow_up_on->toDateString());
    }

    public function test_an_offer_creates_default_dates_and_bu_tasks(): void
    {
        $placement = Placement::create(['company' => 'Acme', 'role' => 'Intern', 'status' => PlacementStatus::Offer]);

        $this->assertSame('2027-06-07', $placement->start_on->toDateString());
        $this->assertSame(37.5, $placement->weekly_hours);

        $keys = ComplianceTask::where('placement_id', $placement->id)->pluck('key');
        $this->assertTrue($keys->contains('details-form'));
        $this->assertTrue($keys->contains('approval'));
        $this->assertTrue($keys->contains('ilo-7'));
        $this->assertTrue($keys->contains('visa-2027-06'));
        $this->assertTrue($keys->contains('coursework'));

        $form = ComplianceTask::where('key', 'details-form')->first();
        $this->assertSame('2027-05-17', $form->due_at->toDateString(), '21 days before the start');
        $this->assertSame('2028-01-24 12:00', ComplianceTask::where('key', 'coursework')->first()->due_at->format('Y-m-d H:i'));
    }

    public function test_finished_weeks_are_prefilled_and_edits_survive(): void
    {
        $placement = Placement::create(['company' => 'Acme', 'role' => 'Intern', 'status' => PlacementStatus::Offer]);
        $scheduler = app(ComplianceScheduler::class);

        $scheduler->refresh($placement, Carbon::parse('2027-06-23'));
        $this->assertSame(2, HourLog::count(), 'weeks of 7 and 14 June have ended');

        HourLog::orderBy('week_start')->first()->update(['hours' => 22, 'is_estimate' => false]);
        $scheduler->refresh($placement, Carbon::parse('2027-06-30'));

        $this->assertSame(3, HourLog::count());
        $this->assertSame(22.0, HourLog::orderBy('week_start')->first()->hours);
        $this->assertSame(2, $placement->qualifyingWeeks());
    }

    public function test_edited_task_titles_and_done_state_survive_a_date_change(): void
    {
        $placement = Placement::create(['company' => 'Acme', 'role' => 'Intern', 'status' => PlacementStatus::Offer]);
        ComplianceTask::where('key', 'ilo-1')->update(['title' => 'ILO 1: apply theory', 'done_at' => now()]);

        $placement->update(['start_on' => '2027-06-14']);

        $task = ComplianceTask::where('key', 'ilo-1')->first();
        $this->assertSame('ILO 1: apply theory', $task->title);
        $this->assertNotNull($task->done_at);
        $this->assertSame('2027-05-24', $task->due_at->toDateString());
    }

    public function test_rejection_dismisses_the_role_it_came_from(): void
    {
        $listing = JobListing::create(['source' => 'reed', 'external_id' => '1', 'title' => 'Finance placement']);
        $placement = $listing->shortlist();

        $placement->update(['status' => PlacementStatus::Rejected]);

        $this->assertSame('dismissed', $listing->fresh()->status->value);
    }
}
