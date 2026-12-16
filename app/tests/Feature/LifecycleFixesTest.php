<?php

namespace Tests\Feature;

use App\Enums\ListingStatus;
use App\Enums\PlacementStatus;
use App\Enums\ProfileSection;
use App\Models\ComplianceTask;
use App\Models\HourLog;
use App\Models\JobListing;
use App\Models\Placement;
use App\Services\Compliance\ComplianceScheduler;
use App\Services\Cv\CvTextImporter;
use App\Services\Cv\Keywords;
use App\Services\Jobs\ListingImporter;
use App\Support\HubSummary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Regressions found by the QA agents. */
class LifecycleFixesTest extends TestCase
{
    use RefreshDatabase;

    private function offer(array $attributes = []): Placement
    {
        return Placement::create(['company' => 'Acme', 'role' => 'Intern', 'status' => PlacementStatus::Offer] + $attributes);
    }

    public function test_a_duplicate_with_the_full_advert_shortlists_the_original(): void
    {
        config(['placement.auto_shortlist_score' => 90]);
        $importer = app(ListingImporter::class);
        $base = ['title' => 'Audit Placement Student', 'company' => 'Deloitte', 'location' => 'London', 'url' => 'https://x.test/1'];

        $importer->store('adzuna', $base + ['external_id' => '1', 'description' => 'Audit placement in London...']);
        $original = JobListing::first();
        $this->assertNull($original->placement);

        $importer->store('reed', $base + [
            'external_id' => '9',
            'url' => 'https://x.test/9',
            'description' => 'A 12-month industrial placement starting June 2027. Full-time, 37.5 hours per week. MSc students welcome.',
        ]);

        $original->refresh();
        $this->assertSame(ListingStatus::Shortlisted, $original->status);
        $this->assertNotNull($original->placement);
    }

    public function test_an_offer_clears_the_follow_up(): void
    {
        $placement = Placement::create(['company' => 'Acme', 'role' => 'Intern', 'status' => PlacementStatus::Applied, 'applied_on' => today()->subDays(20)]);
        $this->assertNotNull($placement->follow_up_on);

        $placement->update(['status' => PlacementStatus::Offer]);

        $this->assertNull($placement->fresh()->follow_up_on);
        $this->assertSame(0, Placement::stats()[1]['value']);
        $this->assertFalse(collect(HubSummary::agenda())->contains(fn ($item) => ($item['badge'] ?? null) === 'Follow up'));
    }

    public function test_withdrawing_an_offer_removes_its_open_bu_tasks(): void
    {
        $placement = $this->offer();
        ComplianceTask::where('key', 'approval')->update(['done_at' => now()]);

        $placement->update(['status' => PlacementStatus::Withdrawn]);

        $this->assertSame(['approval'], ComplianceTask::pluck('key')->all(), 'done tasks are kept as a record');
    }

    public function test_changing_contracted_hours_updates_assumed_weeks_only(): void
    {
        $placement = $this->offer();
        $scheduler = app(ComplianceScheduler::class);
        $scheduler->refresh($placement, Carbon::parse('2027-06-30'));
        HourLog::orderBy('week_start')->first()->update(['hours' => 40, 'is_estimate' => false]);

        $placement->update(['weekly_hours' => 25]);
        $scheduler->refresh($placement, Carbon::parse('2027-06-30'));

        $this->assertSame([40.0, 25.0, 25.0], HourLog::orderBy('week_start')->pluck('hours')->map(fn ($h) => (float) $h)->all());
    }

    public function test_a_midweek_start_prefills_a_part_week_that_does_not_count_or_alert(): void
    {
        $placement = $this->offer(['start_on' => '2027-06-09']); // a Wednesday
        app(ComplianceScheduler::class)->refresh($placement, Carbon::parse('2027-06-22'));

        $first = HourLog::orderBy('week_start')->first();
        $this->assertSame('2027-06-07', $first->week_start->toDateString());
        $this->assertSame(22.5, (float) $first->hours, '3 of 5 days');
        $this->assertSame(1, $placement->qualifyingWeeks());

        $this->assertFalse(collect(HubSummary::alerts(Carbon::parse('2027-06-22')))->contains(fn ($a) => str_starts_with($a['key'], 'hours:')));
    }

    public function test_moving_the_start_moves_the_end_when_it_would_be_too_short(): void
    {
        $placement = $this->offer();
        $placement->update(['start_on' => '2027-09-06']);

        $this->assertGreaterThanOrEqual(30, (int) $placement->start_on->diffInWeeks($placement->fresh()->end_on));

        $placement->update(['start_on' => '2027-09-13', 'end_on' => '2028-06-30']);
        $this->assertSame('2028-06-30', $placement->fresh()->end_on->toDateString(), 'an end set with it is kept');
    }

    public function test_shortlisting_a_rejected_role_again_reopens_its_placement(): void
    {
        $listing = JobListing::create(['source' => 'reed', 'external_id' => '1', 'title' => 'Finance Placement', 'company' => 'Acme', 'url' => 'https://x.test', 'score' => 80]);
        $placement = $listing->shortlist();
        $placement->update(['status' => PlacementStatus::Rejected]);

        $again = $listing->fresh()->shortlist();

        $this->assertSame($placement->id, $again->id);
        $this->assertSame(PlacementStatus::Saved, $again->fresh()->status);
        $this->assertSame(ListingStatus::Shortlisted, $listing->fresh()->status);
    }

    public function test_keywords_read_html_adverts(): void
    {
        $keywords = Keywords::extract('<ul><li>Audit testing of controls</li><li>Excel and data analysis</li><li>Financial reporting under IFRS</li></ul>');

        foreach (['excel', 'data analysis', 'financial reporting', 'ifrs'] as $term) {
            $this->assertContains($term, $keywords);
        }

        $this->assertTrue(Keywords::has(Keywords::clean('Reconciled accounts and reported to managers'), 'reconciliation'));
        $this->assertTrue(Keywords::has(Keywords::clean('Reconciled accounts and reported to managers'), 'reporting'));
        $this->assertFalse(Keywords::has(Keywords::clean('Taxi driver'), 'tax'));
    }

    public function test_cv_import_handles_word_bullets_wrapped_lines_and_extra_sections(): void
    {
        $items = (new CvTextImporter)->parse(str_replace('[word-bullet]', "\u{F0B7}", <<<'CV'
            Jane Doe
            PROFILE
            Motivated MSc student.
            EMPLOYMENT HISTORY
            Analyst, Credit Risk | HSBC | London | 06/2022 - 06/2023
            [word-bullet] Built a credit model in Excel and Python that cut review time
            by 40% across the team
            o Presented results to the risk committee
            Audit Associate
            KPMG LLP, London
            Sept 2022 – Aug 2023
            1. Tested controls over revenue
            EDUCATION
            BSc (Hons) Economics, 2:1 | University of Kent | 2019 - 2022
            SKILLS
            Technical: Excel (pivot tables, VLOOKUP), SQL
            INTERESTS
            Chess, football
            REFERENCES
            Available on request
            CV));

        $this->assertSame(['Analyst, Credit Risk', 'Audit Associate', 'BSc (Hons) Economics, 2:1', 'Technical'], array_column($items, 'title'));

        [$hsbc, $kpmg, $degree, $skills] = $items;
        $this->assertSame('HSBC', $hsbc['organisation']);
        $this->assertSame('06/2022 - 06/2023', $hsbc['period']);
        $this->assertSame([
            'Built a credit model in Excel and Python that cut review time by 40% across the team',
            'Presented results to the risk committee',
        ], $hsbc['bullets']);

        $this->assertSame('KPMG LLP', $kpmg['organisation']);
        $this->assertSame('London', $kpmg['location']);
        $this->assertSame('Sept 2022 – Aug 2023', $kpmg['period']);
        $this->assertSame(['Tested controls over revenue'], $kpmg['bullets']);

        $this->assertSame(ProfileSection::Education, $degree['section']);
        $this->assertSame('University of Kent', $degree['organisation']);
        $this->assertSame(['Excel (pivot tables, VLOOKUP)', 'SQL'], $skills['bullets']);
    }
}
