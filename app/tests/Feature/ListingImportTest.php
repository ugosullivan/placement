<?php

namespace Tests\Feature;

use App\Enums\ListingStatus;
use App\Models\Company;
use App\Models\JobListing;
use App\Models\Placement;
use App\Models\ProfileItem;
use App\Models\Sponsor;
use App\Services\Jobs\ListingImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ListingImportTest extends TestCase
{
    use RefreshDatabase;

    private const GOOD_ADVERT = 'A 12-month industrial placement starting June 2027. Full-time, 37.5 hours per week. Open to MSc and postgraduate students. Excel and financial reporting.';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        config([
            'placement.reed.key' => 'reed-key',
            'placement.adzuna.app_id' => 'id',
            'placement.adzuna.app_key' => 'key',
            'placement.searches' => ['finance placement'],
            'placement.adzuna.pages' => 1,
        ]);
    }

    private function fakeFeeds(): void
    {
        Http::fake([
            'www.reed.co.uk/api/1.0/search*' => Http::response(['results' => [
                ['jobId' => 111, 'jobTitle' => 'Finance Placement Student', 'employerName' => 'Acme Ltd', 'locationName' => 'Bournemouth',
                    'jobDescription' => 'Snippet only', 'jobUrl' => 'https://reed.test/111', 'expirationDate' => '31/01/2027', 'date' => '10/12/2026'],
                ['jobId' => 222, 'jobTitle' => 'Warehouse Operative', 'employerName' => 'Boxes PLC', 'locationName' => 'Leeds',
                    'jobDescription' => 'Picking and packing, part-time', 'jobUrl' => 'https://reed.test/222'],
            ]]),
            'www.reed.co.uk/api/1.0/jobs/111' => Http::response(['jobDescription' => self::GOOD_ADVERT, 'fullTime' => true, 'contractType' => 'Permanent']),
            'www.reed.co.uk/api/1.0/jobs/222' => Http::response(['jobDescription' => 'Picking and packing, part-time 16 hours per week', 'partTime' => true]),
            'api.adzuna.com/*' => Http::response(['results' => [
                ['id' => '9001', 'title' => 'Finance Placement Student - 2027', 'company' => ['display_name' => 'ACME Limited'],
                    'location' => ['display_name' => 'Bournemouth, Dorset'], 'description' => 'Short text', 'redirect_url' => 'https://adzuna.test/9001',
                    'contract_time' => 'full_time', 'created' => '2026-12-12T10:00:00Z'],
            ]]),
        ]);
    }

    public function test_fetch_scores_dedupes_and_shortlists(): void
    {
        $this->fakeFeeds();
        Sponsor::create(['name' => 'ACME LTD', 'normalized_name' => 'acme']);
        ProfileItem::create(['section' => 'experience', 'title' => 'Finance Assistant', 'organisation' => 'Shop', 'bullets' => ['Built Excel reports']]);

        $this->artisan('listings:fetch')->assertSuccessful();

        $good = JobListing::where('external_id', '111')->first();
        $this->assertSame(self::GOOD_ADVERT, $good->description, 'full advert from the details call');
        $this->assertTrue($good->is_sponsor);
        $this->assertSame(ListingStatus::Shortlisted, $good->status);
        $this->assertSame('2027-01-31', $good->closing_on->toDateString());

        $placement = Placement::where('job_listing_id', $good->id)->first();
        $this->assertNotNull($placement);
        $this->assertSame('2027-01-31', $placement->deadline_on->toDateString());
        $this->assertNotNull($placement->cv_path);
        Storage::disk('local')->assertExists($placement->cv_path);
        $this->assertStringContainsString('Acme Ltd', $placement->cover_letter);

        $bad = JobListing::where('external_id', '222')->first();
        $this->assertSame('unlikely', $bad->bu_flag->value);
        $this->assertSame(ListingStatus::New, $bad->status);

        $dupe = JobListing::where('source', 'adzuna')->first();
        $this->assertSame($good->id, $dupe->duplicate_of_id);
        $this->assertSame(1, Placement::count());
    }

    public function test_second_fetch_updates_without_duplicating_or_wiping_the_advert(): void
    {
        $this->fakeFeeds();
        $this->artisan('listings:fetch')->assertSuccessful();
        $this->artisan('listings:fetch')->assertSuccessful();

        $this->assertSame(1, JobListing::where('external_id', '111')->count());
        $this->assertSame(self::GOOD_ADVERT, JobListing::where('external_id', '111')->value('description'));
        $this->assertSame(1, Placement::count());
    }

    public function test_sources_without_keys_are_skipped(): void
    {
        config(['placement.reed.key' => null, 'placement.adzuna.app_id' => null]);
        Http::fake();

        $this->artisan('listings:fetch')->expectsOutputToContain('reed: no API key, skipped')->assertSuccessful();
        Http::assertNothingSent();
    }

    public function test_stale_and_expired_roles_close(): void
    {
        $importer = app(ListingImporter::class);
        $old = JobListing::create(['source' => 'reed', 'external_id' => '1', 'title' => 'Old', 'last_seen_at' => now()->subDays(10)]);
        $expired = JobListing::create(['source' => 'reed', 'external_id' => '2', 'title' => 'Expired', 'last_seen_at' => now(), 'closing_on' => today()->subDay()]);
        $fresh = JobListing::create(['source' => 'reed', 'external_id' => '3', 'title' => 'Fresh', 'last_seen_at' => now()]);
        $kept = JobListing::create(['source' => 'reed', 'external_id' => '4', 'title' => 'Kept', 'last_seen_at' => now()->subDays(30), 'status' => 'shortlisted']);

        $this->assertSame(2, $importer->closeStale());
        $this->assertSame(ListingStatus::Closed, $old->fresh()->status);
        $this->assertSame(ListingStatus::Closed, $expired->fresh()->status);
        $this->assertSame(ListingStatus::New, $fresh->fresh()->status);
        $this->assertSame(ListingStatus::Shortlisted, $kept->fresh()->status);
    }

    public function test_ats_boards_of_companies_are_fetched(): void
    {
        config(['placement.reed.key' => null, 'placement.adzuna.app_id' => null]);
        Company::create(['name' => 'Fintech Co', 'ats' => 'greenhouse', 'ats_slug' => 'fintechco']);
        Http::fake([
            'boards-api.greenhouse.io/v1/boards/fintechco/jobs*' => Http::response(['jobs' => [
                ['id' => 5, 'title' => 'Finance Intern (12 months)', 'absolute_url' => 'https://gh.test/5', 'location' => ['name' => 'London'], 'content' => '&lt;p&gt;Full-time&lt;/p&gt;'],
                ['id' => 6, 'title' => 'Senior Backend Engineer', 'absolute_url' => 'https://gh.test/6'],
            ]]),
        ]);

        $this->artisan('listings:fetch')->assertSuccessful();

        $this->assertSame(['Finance Intern (12 months)'], JobListing::pluck('title')->all());
        $this->assertSame('Fintech Co', JobListing::first()->company);
    }

    public function test_target_firms_get_their_board_detected(): void
    {
        config(['placement.reed.key' => null, 'placement.adzuna.app_id' => null]);
        $company = Company::create(['name' => 'Monzo', 'is_target' => true]);
        Http::fake([
            'api.lever.co/v0/postings/monzo*' => Http::response([]),
            '*' => Http::response([], 404),
        ]);

        $this->artisan('listings:fetch')->assertSuccessful();

        $this->assertSame(['lever', 'monzo'], [$company->fresh()->ats, $company->fresh()->ats_slug]);
    }
}
