<?php

namespace Tests\Feature;

use App\Enums\PlacementStatus;
use App\Models\HourLog;
use App\Models\JobListing;
use App\Models\Placement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HubAlertsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['site.hub_token' => 'secret-token']);
    }

    public function test_summary_includes_role_stats_and_alerts(): void
    {
        JobListing::create(['source' => 'reed', 'external_id' => '1', 'title' => 'Finance Placement', 'company' => 'Acme', 'score' => 80, 'bu_flag' => 'likely', 'first_seen_at' => now()]);
        JobListing::create(['source' => 'reed', 'external_id' => '2', 'title' => 'Bad', 'company' => 'X', 'score' => 90, 'bu_flag' => 'unlikely', 'first_seen_at' => now()]);
        Placement::create(['company' => 'Globex', 'role' => 'Intern', 'deadline_on' => today()->addDay()]);
        Placement::create(['company' => 'Initech', 'role' => 'Intern', 'status' => 'applied', 'applied_on' => today()->subDays(12), 'follow_up_on' => today()->subDay()]);

        $response = $this->withToken('secret-token')->getJson('/api/hub/summary')->assertOk();

        $response->assertJsonPath('data.stats.3.label', 'Roles to review')->assertJsonPath('data.stats.3.value', 2)->assertJsonPath('data.stats.3.description', '1 with score 60+');

        $alerts = collect($response->json('data.alerts'))->keyBy('key');
        $this->assertFalse($alerts->keys()->contains(fn ($key) => preg_match('/^(digest|shortlisted):/', $key)), 'no pushes for roles added by hand');
        $this->assertTrue($alerts->keys()->contains(fn ($key) => str_starts_with($key, 'deadline:')));
        $this->assertTrue($alerts->keys()->contains(fn ($key) => str_starts_with($key, 'follow-up:')));

        foreach ($alerts as $alert) {
            $this->assertNotEmpty($alert['title']);
            $this->assertNotEmpty($alert['url']);
            $this->assertContains($alert['priority'], [1, 2, 3, 4, 5]);
        }
    }

    public function test_alert_keys_are_stable_between_requests(): void
    {
        Placement::create(['company' => 'Globex', 'role' => 'Intern', 'deadline_on' => today()->addDays(2)]);

        $first = $this->withToken('secret-token')->getJson('/api/hub/summary')->json('data.alerts.*.key');
        $second = $this->withToken('secret-token')->getJson('/api/hub/summary')->json('data.alerts.*.key');

        $this->assertNotEmpty($first);
        $this->assertSame($first, $second);
    }

    public function test_placement_stats_and_short_week_alert_appear_with_an_offer(): void
    {
        $placement = Placement::create(['company' => 'Acme', 'role' => 'Intern', 'status' => PlacementStatus::Offer, 'start_on' => today()->subWeeks(3)]);
        // The offer pre-filled finished weeks with 37.5 hours; last week was actually short.
        HourLog::where('placement_id', $placement->id)->whereDate('week_start', today()->subWeek()->startOfWeek())->update(['hours' => 25]);

        $response = $this->withToken('secret-token')->getJson('/api/hub/summary')->assertOk();

        $this->assertContains('Placement weeks', $response->json('data.stats.*.label'));
        $this->assertContains('Week under 30 hours', $response->json('data.alerts.*.title'));
    }

    public function test_bu_tasks_appear_on_the_agenda(): void
    {
        Placement::create(['company' => 'Acme', 'role' => 'Intern', 'status' => PlacementStatus::Offer, 'start_on' => today()->addDays(30)]);

        $agenda = $this->withToken('secret-token')->getJson('/api/hub/summary')->json('data.agenda');

        $this->assertNotEmpty(collect($agenda)->where('badge', 'BU approval'));
    }

    public function test_listings_endpoint_filters(): void
    {
        JobListing::create(['source' => 'reed', 'external_id' => '1', 'title' => 'Finance Placement', 'company' => 'Acme', 'score' => 80, 'bu_flag' => 'likely']);
        JobListing::create(['source' => 'reed', 'external_id' => '2', 'title' => 'Audit Intern', 'company' => 'Big4', 'score' => 30, 'bu_flag' => 'unlikely']);

        $this->withToken('secret-token')->getJson('/api/hub/listings?min_score=60')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.company', 'Acme')
            ->assertJsonPath('data.0.bu_flag_label', 'Likely OK');

        $this->withToken('secret-token')->getJson('/api/hub/listings?flag[]=unlikely')
            ->assertJsonPath('data.0.company', 'Big4');

        $this->withToken('secret-token')->getJson('/api/hub/listings?flag[]=nope')->assertUnprocessable();
        $this->flushHeaders()->getJson('/api/hub/listings')->assertUnauthorized();
    }
}
