<?php

namespace Tests\Feature;

use App\Models\Placement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HubApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['site.hub_token' => 'secret-token']);
    }

    public function test_it_rejects_requests_without_the_token(): void
    {
        $this->getJson('/api/hub/summary')->assertUnauthorized();
        $this->getJson('/api/hub/summary', ['Authorization' => 'Bearer wrong'])->assertUnauthorized();
    }

    public function test_it_is_switched_off_when_no_token_is_configured(): void
    {
        config(['site.hub_token' => null]);

        $this->getJson('/api/hub/summary', ['Authorization' => 'Bearer '])->assertUnauthorized();
    }

    public function test_summary_counts_active_placements(): void
    {
        Placement::create(['company' => 'Acme', 'role' => 'Intern', 'status' => 'applied', 'deadline_on' => today()->addDays(2)]);
        Placement::create(['company' => 'Globex', 'role' => 'Intern', 'status' => 'interview', 'follow_up_on' => today()]);
        Placement::create(['company' => 'Initech', 'role' => 'Intern', 'status' => 'rejected']);

        $this->withToken('secret-token')->getJson('/api/hub/summary')
            ->assertOk()
            ->assertJsonPath('data.title', 'Placements')
            ->assertJsonPath('data.stats.0.value', 2)
            ->assertJsonPath('data.stats.0.description', '1 applied · 1 interview')
            ->assertJsonPath('data.stats.1.value', 1)
            ->assertJsonPath('data.stats.2.value', 1)
            // Acme's deadline, Globex's follow-up, and Acme's follow-up set automatically on applying.
            ->assertJsonCount(3, 'data.agenda')
            ->assertJsonPath('data.agenda.0.badge', 'Follow up')
            ->assertJsonPath('meta.site', 'placement');
    }

    public function test_placements_are_paginated_and_filterable(): void
    {
        Placement::create(['company' => 'Acme', 'role' => 'Intern', 'status' => 'applied']);
        Placement::create(['company' => 'Initech', 'role' => 'Intern', 'status' => 'rejected']);

        $this->withToken('secret-token')->getJson('/api/hub/placements?active=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.company', 'Acme')
            ->assertJsonPath('meta.total', 1);

        $this->withToken('secret-token')->getJson('/api/hub/placements?search=init')
            ->assertOk()
            ->assertJsonPath('data.0.company', 'Initech')
            ->assertJsonPath('meta.total', 1);

        $this->withToken('secret-token')->getJson('/api/hub/placements?status[]=nope')
            ->assertUnprocessable();
    }
}
