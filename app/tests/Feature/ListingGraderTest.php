<?php

namespace Tests\Feature;

use App\Enums\BuFlag;
use App\Enums\ListingStatus;
use App\Filament\Resources\JobListings\Pages\ManageJobListings;
use App\Filament\Resources\ProfileItems\Pages\ManageProfileItems;
use App\Models\JobListing;
use App\Models\Placement;
use App\Models\ProfileItem;
use App\Models\User;
use App\Services\Cv\CvMatch;
use App\Services\Jobs\ListingGrader;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ListingGraderTest extends TestCase
{
    use RefreshDatabase;

    /** Rules score 100; names four skills: excel, sql, payroll, vat. */
    private const ADVERT = 'A 12-month industrial placement starting June 2027. Full-time, 37.5 hours per week. Open to MSc students. You will use Excel, SQL, payroll and VAT.';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Http::preventStrayRequests();
    }

    private function cv(string ...$bullets): ProfileItem
    {
        return ProfileItem::create(['section' => 'experience', 'title' => 'Assistant', 'organisation' => 'Shop', 'bullets' => $bullets]);
    }

    private function grade(string $title, string $advert): JobListing
    {
        return app(ListingGrader::class)->grade(JobListing::create(['title' => $title, 'description' => $advert]))->fresh();
    }

    public function test_the_score_is_the_average_of_the_rules_and_the_cv_match(): void
    {
        $this->cv('Built Excel models', 'Ran payroll for 20 staff');

        $listing = $this->grade('Finance Placement', self::ADVERT);

        $this->assertSame(100, $listing->rules_score);
        $this->assertSame(50, $listing->cv_match);
        $this->assertSame(75, $listing->score);
        $this->assertEqualsCanonicalizing(['excel', 'payroll'], $listing->cv_matched);
        $this->assertEqualsCanonicalizing(['sql', 'vat'], $listing->cv_missing);
    }

    public function test_without_a_cv_or_enough_skills_the_rules_score_stands_alone(): void
    {
        $listing = $this->grade('Finance Placement', self::ADVERT);
        $this->assertNull($listing->cv_match);
        $this->assertSame(100, $listing->score);

        $this->cv('Built Excel models');
        $this->assertNull(app(CvMatch::class)->compare('Excel and SQL needed.'), 'two skills are too few');
    }

    public function test_a_perfect_cv_match_does_not_hide_a_failed_rule_or_a_non_finance_job(): void
    {
        $this->cv('Excel, SQL, payroll and VAT');

        $partTime = $this->grade('Accounts Assistant', 'Part-time, 16 hours per week. Excel, SQL, payroll and VAT.');
        $this->assertSame(100, $partTime->cv_match);
        $this->assertSame(BuFlag::Unlikely, $partTime->bu_flag);

        $warehouse = $this->grade('Warehouse Operative', self::ADVERT);
        $this->assertSame(100, $warehouse->cv_match);
        $this->assertSame(45, $warehouse->score);
    }

    public function test_changing_the_cv_grades_open_roles_again_once(): void
    {
        $this->cv('Built Excel models');
        app(DeferredCallbackCollection::class)->invoke();
        $listing = $this->grade('Finance Placement', self::ADVERT);
        $decided = $this->grade('Finance Placement', self::ADVERT);
        $decided->update(['status' => ListingStatus::Dismissed]);
        $this->assertSame(25, $listing->cv_match);

        $this->cv('Queried SQL databases');
        $this->cv('Ran payroll');
        $this->assertCount(1, app(DeferredCallbackCollection::class));
        app(DeferredCallbackCollection::class)->invoke();

        $this->assertSame(75, $listing->fresh()->cv_match);
        $this->assertSame(25, $decided->fresh()->cv_match);
    }

    public function test_a_role_past_its_closing_date_is_not_open(): void
    {
        JobListing::create(['title' => 'Gone', 'closing_on' => today()->subDay()]);
        JobListing::create(['title' => 'Last day', 'closing_on' => today()]);
        JobListing::create(['title' => 'No date']);

        $this->assertSame(['Last day', 'No date'], JobListing::query()->open()->orderBy('id')->pluck('title')->all());
    }

    public function test_adding_editing_and_shortlisting_on_the_roles_page(): void
    {
        $this->cv('Built Excel models', 'Ran payroll');
        $this->actingAs(User::factory()->create());

        $page = Livewire::test(ManageJobListings::class)
            ->callAction('create', ['title' => 'Finance Placement', 'company' => 'Acme', 'description' => self::ADVERT])
            ->assertHasNoFormErrors();

        $listing = JobListing::sole();
        $this->assertSame('manual', $listing->source);
        $this->assertSame([75, 50], [$listing->score, $listing->cv_match]);

        $page->assertCanSeeTableRecords([$listing])
            ->mountAction(TestAction::make('details')->table($listing))
            ->assertMountedActionModalSee(['Not in your CV', 'sql'])
            ->unmountAction()
            ->callAction(TestAction::make('edit')->table($listing), ['description' => str_replace('SQL, payroll and VAT', 'payroll and payroll reporting', self::ADVERT)])
            ->assertHasNoFormErrors();
        $this->assertSame(67, $listing->fresh()->cv_match);

        $page->callAction(TestAction::make('shortlist')->table($listing));
        $placement = Placement::sole();
        $this->assertSame('Acme', $placement->company);
        $this->assertStringContainsString('CV match 67%', $placement->notes);
        Storage::disk('local')->assertExists($placement->cv_path);
    }

    public function test_the_advert_is_required(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test(ManageJobListings::class)
            ->callAction('create', ['title' => 'Finance Placement'])
            ->assertHasFormErrors(['description' => 'required']);
    }

    public function test_importing_a_cv_on_the_page_grades_open_roles(): void
    {
        $listing = $this->grade('Finance Placement', self::ADVERT);
        $this->actingAs(User::factory()->create());

        Livewire::test(ManageProfileItems::class)
            ->callAction('import', ['text' => "SKILLS\nTechnical: Excel, SQL", 'replace' => true]);
        app(DeferredCallbackCollection::class)->invoke();

        $this->assertSame(50, $listing->fresh()->cv_match);
    }
}
