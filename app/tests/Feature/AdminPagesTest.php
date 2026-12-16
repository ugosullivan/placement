<?php

namespace Tests\Feature;

use App\Enums\PlacementStatus;
use App\Models\Company;
use App\Models\JobListing;
use App\Models\Placement;
use App\Models\ProfileItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_admin_page_renders_with_data(): void
    {
        JobListing::create(['source' => 'reed', 'external_id' => '1', 'title' => 'Finance Placement', 'company' => 'Acme', 'score' => 80, 'bu_flag' => 'likely',
            'reasons' => [['points' => 15, 'text' => 'Finance role']], 'first_seen_at' => now(), 'last_seen_at' => now()]);
        Company::create(['name' => 'Smith & Co', 'locality' => 'Poole', 'is_target' => true, 'ats' => 'lever', 'ats_slug' => 'smith']);
        Placement::create(['company' => 'Acme', 'role' => 'Intern', 'status' => PlacementStatus::Offer, 'start_on' => today()->subWeeks(2)]);
        ProfileItem::create(['section' => 'skill', 'title' => 'Technical', 'bullets' => ['Excel']]);

        $this->actingAs(User::factory()->create());

        foreach (['/admin', '/admin/roles', '/admin/companies', '/admin/placements', '/admin/cv-profile', '/admin/bu-tasks', '/admin/hours'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_every_admin_page_renders_empty(): void
    {
        $this->actingAs(User::factory()->create());

        foreach (['/admin', '/admin/roles', '/admin/companies', '/admin/placements', '/admin/cv-profile', '/admin/bu-tasks', '/admin/hours'] as $url) {
            $this->get($url)->assertOk();
        }
    }
}
