<?php

namespace Tests\Feature;

use App\Models\Placement;
use App\Models\ProfileItem;
use App\Services\Cv\CvBuilder;
use App\Services\Cv\CvTextImporter;
use App\Services\Cv\Keywords;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CvBuilderTest extends TestCase
{
    use RefreshDatabase;

    private const CV = <<<'TXT'
Jane Doe
jane@example.com

EDUCATION
MSc Finance and Economics | Bournemouth University | Bournemouth | Sep 2026 – Sep 2027
• Dissertation on UK inflation forecasting using regression in Stata

EXPERIENCE
Accounts Assistant | Smith & Co Accountants | Poole | Jan 2024 – Aug 2026
• Reconciled 40+ supplier accounts each month in Xero
• Prepared month-end management accounts for 12 SME clients
• Served customers at the front desk
• Built Excel models with pivot tables to track cash flow
• Organised the office Christmas party
• Trained 3 new starters on the purchase ledger

PROJECTS
Football stats website
- Built a website in HTML
Portfolio optimisation
- Modelled a 10-stock portfolio in Python and Excel

SKILLS
Technical: Excel, Xero, Python, Stata, Power BI
Languages: English, French
TXT;

    public function test_pasted_cv_is_split_into_profile_items(): void
    {
        $items = app(CvTextImporter::class)->parse(self::CV);

        $this->assertCount(6, $items);
        $this->assertSame('MSc Finance and Economics', $items[0]['title']);
        $this->assertSame('Bournemouth University', $items[0]['organisation']);
        $this->assertSame('Sep 2026 – Sep 2027', $items[0]['period']);
        $this->assertSame('Smith & Co Accountants', $items[1]['organisation']);
        $this->assertCount(6, $items[1]['bullets']);
        $this->assertSame('Technical', $items[4]['title']);
        $this->assertContains('Power BI', $items[4]['bullets']);
    }

    public function test_cv_picks_matching_bullets_and_reports_missing_keywords(): void
    {
        Storage::fake('local');
        app(CvTextImporter::class)->import(self::CV);

        $placement = Placement::create([
            'company' => 'Big Audit LLP',
            'role' => 'Audit and Accounts Placement',
            'description' => 'Help with reconciliations, month end, management accounts and audit testing. Excel essential, SAP desirable. Excel skills a must.',
        ]);

        $builder = app(CvBuilder::class);
        $tailored = $builder->tailor($placement);
        $bullets = $tailored['sections']['experience'][0]['bullets'];

        $this->assertCount(4, $bullets);
        $this->assertNotContains('Organised the office Christmas party', $bullets);
        $this->assertNotContains('Served customers at the front desk', $bullets);
        $this->assertSame('Reconciled 40+ supplier accounts each month in Xero', $bullets[0], 'original order kept');

        $this->assertSame('Portfolio optimisation', $tailored['sections']['project'][0]['item']->title);
        $this->assertContains('sap', $tailored['missing']);
        $this->assertContains('excel', $tailored['matched']);

        $builder->generate($placement);
        $placement->refresh();

        Storage::disk('local')->assertExists($placement->cv_path);
        $this->assertStringStartsWith('%PDF', Storage::disk('local')->get($placement->cv_path));
        $this->assertNotNull($placement->keyword_report['coverage']);
        $this->assertStringContainsString('Audit and Accounts Placement position at Big Audit LLP', $placement->cover_letter);
    }

    public function test_cover_letter_is_kept_on_rebuild_unless_asked(): void
    {
        Storage::fake('local');
        ProfileItem::create(['section' => 'experience', 'title' => 'Assistant', 'bullets' => ['Did Excel']]);
        $placement = Placement::create(['company' => 'A', 'role' => 'B', 'cover_letter' => 'My own words']);

        app(CvBuilder::class)->generate($placement);
        $this->assertSame('My own words', $placement->fresh()->cover_letter);

        app(CvBuilder::class)->generate($placement, rewriteCoverLetter: true);
        $this->assertNotSame('My own words', $placement->fresh()->cover_letter);
    }

    public function test_cover_letter_pdf_renders(): void
    {
        $placement = Placement::create(['company' => 'A', 'role' => 'B', 'cover_letter' => "Dear A,\n\nHello & welcome.\n\nJane"]);

        $this->assertStringStartsWith('%PDF', app(CvBuilder::class)->coverLetterPdf($placement)->output());
    }

    public function test_keywords_are_extracted_from_an_advert(): void
    {
        $keywords = Keywords::extract('We need Excel, VBA and financial modelling. Strong Excel. Treasury operations, treasury reporting.');

        $this->assertContains('excel', $keywords);
        $this->assertContains('financial modelling', $keywords);
        $this->assertContains('treasury', $keywords);
    }
}
