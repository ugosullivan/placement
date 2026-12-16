<?php

namespace Tests\Feature;

use App\Enums\BuFlag;
use App\Services\Jobs\ListingScorer;
use Tests\TestCase;

class ListingScorerTest extends TestCase
{
    private function score(string $title, string $description = '', array $extra = [])
    {
        return (new ListingScorer)->score(['title' => $title, 'description' => $description] + $extra);
    }

    public function test_a_june_2027_twelve_month_full_time_finance_placement_is_likely(): void
    {
        $result = $this->score(
            'Finance Placement Student 2027',
            'A 12-month industrial placement starting June 2027. Full-time, 37.5 hours per week. Open to postgraduate students.',
            ['location' => 'Bournemouth'],
        );

        $this->assertSame(BuFlag::Likely, $result->flag);
        $this->assertGreaterThanOrEqual(90, $result->score);
        $this->assertSame('june 2027', $result->startText);
    }

    public function test_undergraduate_only_roles_are_unlikely(): void
    {
        $result = $this->score('Audit Placement', 'Open to penultimate year students. 12 month placement, full-time.');

        $this->assertSame(BuFlag::Unlikely, $result->flag);
        $this->assertStringContainsString('Undergraduates only', collect($result->reasons)->pluck('text')->implode('|'));
    }

    public function test_unrestricted_right_to_work_is_unlikely(): void
    {
        $this->assertSame(BuFlag::Unlikely, $this->score('Accounts Assistant', 'Full-time. You must have the unrestricted right to work in the UK.')->flag);
    }

    public function test_no_sponsorship_wording_is_not_a_fail(): void
    {
        $result = $this->score('Finance Intern', '12 month internship, full-time. We are unable to offer visa sponsorship.');

        $this->assertNotSame(BuFlag::Unlikely, $result->flag);
        $this->assertSame('unable to offer visa sponsorship', $result->visaText);
    }

    public function test_short_and_part_time_roles_are_unlikely(): void
    {
        $this->assertSame(BuFlag::Unlikely, $this->score('Finance summer internship', 'A 10 week internship in our finance team.')->flag);
        $this->assertSame(BuFlag::Unlikely, $this->score('Accounts Assistant', 'Part-time role, 20 hours per week.')->flag);
        $this->assertSame(BuFlag::Unlikely, $this->score('Bookkeeper', 'Zero hours contract.')->flag);
    }

    public function test_notice_and_probation_periods_do_not_count_as_short(): void
    {
        $result = $this->score('Finance Analyst', 'Full-time, 12 month contract. 6 months probation and 2 weeks notice.');

        $this->assertNotSame(BuFlag::Unlikely, $result->flag);
        $this->assertSame('12 month', $result->durationText);
    }

    public function test_a_different_start_month_is_unlikely(): void
    {
        $this->assertSame(BuFlag::Unlikely, $this->score('Finance Placement', 'Start date: September 2027. 12 month placement.')->flag);
    }

    public function test_non_finance_roles_score_low(): void
    {
        $this->assertLessThan(40, $this->score('Warehouse Operative', 'Picking and packing.')->score);
    }

    public function test_ordinary_wording_does_not_fail_a_good_placement(): void
    {
        $good = 'A 12-month industrial placement starting June 2027. Full-time, 37.5 hours per week.';

        foreach ([
            'Smart casual dress code. You will do ad hoc analysis for the team.',
            'Please apply ASAP as we review applications on a rolling basis.',
            'Applications open from October 2026 and close 31 January 2027, interviews from February 2027.',
            'Student visa holders may only work 20 hours per week during term time.',
            'Penultimate year undergraduates or Masters students may apply.',
            'You will need 12 months\' experience of Excel or one year of experience in an office.',
        ] as $extra) {
            $this->assertSame(BuFlag::Likely, $this->score('Audit Placement Student', "$good $extra")->flag, $extra);
        }
    }

    public function test_start_date_is_read_from_its_own_sentence(): void
    {
        $padding = str_repeat('We are a growing accountancy practice with a friendly team. ', 3);

        $this->assertSame('june 2027', $this->score('Finance Placement', "{$padding}This is a 12 month placement with a June 2027 start. Full-time.")->startText);
        $this->assertSame(BuFlag::Unlikely, $this->score('Finance Placement', "{$padding}12 month placement, September 2027 start.")->flag);
        $this->assertSame(BuFlag::Unlikely, $this->score('Finance Placement', '12 month placement. Start: immediately.')->flag);
        $this->assertSame('07/06/2027', $this->score('Finance Placement', 'Start date 07/06/2027.')->startText);
        $this->assertSame("june '27", $this->score('Finance Placement', "Starting June '27.")->startText);
    }

    public function test_finance_words_outside_the_title_never_make_a_role_likely(): void
    {
        $good = 'A 12-month placement starting June 2027. Full-time.';

        foreach ([
            ['Warehouse Operative', 'Join ABC Finance Ltd.'],
            ['Software Engineer', 'We value diversity, equity and inclusion.'],
            ['Key Accounts Sales Executive', ''],
            ['Stock Controller', ''],
            ['Fundraising Assistant', ''],
            ['Taxi Driver', ''],
            ['Care Assistant', 'Manage risk for residents.'],
        ] as [$title, $body]) {
            $result = $this->score($title, "$body $good");
            $this->assertNotSame(BuFlag::Likely, $result->flag, $title);
            $this->assertLessThan(60, $result->score, $title);
        }

        $this->assertSame(BuFlag::Likely, $this->score('Sales Ledger Placement', $good)->flag);
    }

    public function test_more_unrestricted_right_to_work_wording_is_unlikely(): void
    {
        $good = 'Finance placement, 12 months from June 2027, full-time.';

        $this->assertSame(BuFlag::Unlikely, $this->score('Finance Placement', "$good You must have full right to work with no visa restrictions.")->flag);
        $this->assertSame(BuFlag::Unlikely, $this->score('Finance Placement', "$good Applicants must hold settled or pre-settled status.")->flag);
        $this->assertSame(BuFlag::Unlikely, $this->score('Finance Placement', "$good You must be returning to university for a final year.")->flag);
        $this->assertSame(BuFlag::Likely, $this->score('Finance Placement', "$good Requires the right to work in the UK.")->flag);
    }

    public function test_html_adverts_and_other_hours_formats_are_read(): void
    {
        $html = '<ul><li>Duration</li><li>12&nbsp;months</li><li>Start</li><li>Starting June 2027</li><li>Hours: 37.5 per week</li></ul>';
        $this->assertSame(BuFlag::Likely, $this->score('Finance Placement', $html)->flag);

        $this->assertSame(BuFlag::Likely, $this->score('Finance Placement', '40 week placement starting June 2027, Mon-Fri 9-5.')->flag);
        $this->assertSame(BuFlag::Likely, $this->score('Finance Placement', '52 weeks, starting June 2027, 37.5 hrs pw.')->flag);
    }

    public function test_score_is_clamped(): void
    {
        $result = $this->score('Care Assistant', 'Part-time zero hours, penultimate year, unrestricted right to work, 4 week internship.');

        $this->assertSame(0, $result->score);
    }
}
