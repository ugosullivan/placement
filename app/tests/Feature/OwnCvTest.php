<?php

namespace Tests\Feature;

use App\Enums\PlacementStatus;
use App\Filament\Resources\JobListings\Pages\ManageJobListings;
use App\Filament\Resources\Placements\Pages\ManagePlacements;
use App\Models\JobListing;
use App\Models\Placement;
use App\Models\ProfileItem;
use App\Models\User;
use App\Services\Jobs\ListingGrader;
use Barryvdh\DomPDF\Facade\Pdf;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;
use ZipArchive;

/** A CV uploaded for one job. */
class OwnCvTest extends TestCase
{
    use RefreshDatabase;

    private const ADVERT = 'A 12-month industrial placement starting June 2027. Full-time. Open to MSc students. You will use Excel, SQL, payroll and VAT.';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->actingAs(User::factory()->create());
        // The profile matches 1 of 4 skills, so it cannot be mistaken for the uploads.
        ProfileItem::create(['section' => 'experience', 'title' => 'Assistant', 'bullets' => ['Filed VAT returns']]);
    }

    private function pdf(string $text): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('Audit CV.pdf', Pdf::loadHTML("<p>{$text}</p>")->output());
    }

    private function docx(string ...$paragraphs): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'cv');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('word/document.xml', '<?xml version="1.0"?><w:document xmlns:w="x"><w:body>'
            .implode('', array_map(fn ($p) => "<w:p><w:r><w:t>{$p}</w:t></w:r></w:p>", $paragraphs)).'</w:body></w:document>');
        $zip->close();

        return UploadedFile::fake()->createWithContent('CV.docx', file_get_contents($path));
    }

    private function addRole(UploadedFile $cv): JobListing
    {
        Livewire::test(ManageJobListings::class)
            ->callAction('create', ['title' => 'Finance Placement', 'company' => 'Acme', 'description' => self::ADVERT, 'cv_file' => $cv])
            ->assertHasNoFormErrors();

        return JobListing::query()->latest('id')->first();
    }

    public function test_each_role_is_graded_against_its_own_cv_and_saves_the_advert(): void
    {
        $pdf = $this->addRole($this->pdf('Built Excel models, queried SQL and ran payroll'));
        $docx = $this->addRole($this->docx('Excel &amp; SQL', 'Reading'));

        $this->assertSame('Audit CV.pdf', $pdf->cv_file_name);
        $this->assertSame(self::ADVERT, $pdf->description);
        Storage::disk('local')->assertExists($pdf->cv_file);
        $this->assertSame([75, ['vat']], [$pdf->cv_match, $pdf->cv_missing]);
        $this->assertSame(50, $docx->cv_match);
        $this->assertStringContainsString('Excel & SQL', $docx->cv_text);
    }

    public function test_an_unreadable_cv_is_reported_and_does_not_fall_back_to_the_profile(): void
    {
        $role = $this->addRole(UploadedFile::fake()->createWithContent('scan.pdf', "%PDF-1.4\nnot really"));

        $this->assertNull($role->cv_match);
        $this->assertSame($role->rules_score, $role->score);
        Livewire::test(ManageJobListings::class)
            ->mountAction(TestAction::make('details')->table($role))
            ->assertMountedActionModalSee('No text could be read from scan.pdf');
    }

    public function test_other_file_types_are_refused(): void
    {
        Livewire::test(ManageJobListings::class)
            ->callAction('create', ['title' => 'X', 'description' => 'Y', 'cv_file' => UploadedFile::fake()->create('cv.exe', 10, 'application/x-msdownload')])
            ->assertHasFormErrors(['cv_file']);
        $this->assertSame(0, JobListing::count());
    }

    public function test_shortlisting_copies_the_cv_and_download_gives_that_file(): void
    {
        $role = $this->addRole($this->pdf('Built Excel models, queried SQL and ran payroll'));
        $original = Storage::disk('local')->get($role->cv_file);

        $page = Livewire::test(ManageJobListings::class)->callAction(TestAction::make('shortlist')->table($role));
        $page->set('activeTab', 'shortlisted')->assertActionHidden(TestAction::make('edit')->table($role->fresh()));

        $placement = Placement::sole();
        $this->assertNull($placement->cv_path, 'no generated PDF next to an uploaded CV');
        $this->assertSame(self::ADVERT, $placement->description);
        $this->assertContains('sql', $placement->keyword_report['matched']);
        $this->assertContains('vat', $placement->keyword_report['missing']);
        $this->assertNotEmpty($placement->cover_letter);

        $role->delete();
        Storage::disk('local')->assertMissing($role->cv_file);
        $this->assertSame($original, Storage::disk('local')->get($placement->fresh()->cv_file));

        Livewire::test(ManagePlacements::class)
            ->callAction(TestAction::make('downloadCv')->table($placement))
            ->assertFileDownloaded('Audit CV.pdf', $original);
    }

    public function test_a_cv_can_be_added_replaced_and_removed_on_a_placement(): void
    {
        Livewire::test(ManagePlacements::class)
            ->callAction('create', ['company' => 'Acme', 'role' => 'Finance Placement', 'status' => PlacementStatus::Saved, 'description' => self::ADVERT, 'cv_file' => $this->pdf('Excel and SQL')])
            ->assertHasNoFormErrors();
        $placement = Placement::sole();
        $first = $placement->cv_file;
        $this->assertContains('sql', $placement->keyword_report['matched']);

        // Editing something else keeps the file.
        Livewire::test(ManagePlacements::class)
            ->callAction(TestAction::make('edit')->table($placement), ['location' => 'Poole'])->assertHasNoFormErrors();
        $this->assertSame([$first, 'Audit CV.pdf'], [$placement->refresh()->cv_file, $placement->cv_file_name]);

        Livewire::test(ManagePlacements::class)
            ->callAction(TestAction::make('edit')->table($placement), ['cv_file' => [$this->docx('Payroll')]])->assertHasNoFormErrors();
        $placement->refresh();
        $this->assertSame('CV.docx', $placement->cv_file_name);
        $this->assertContains('payroll', $placement->keyword_report['matched']);
        $this->assertNotContains('sql', $placement->keyword_report['matched']);
        Storage::disk('local')->assertMissing($first);

        Livewire::test(ManagePlacements::class)
            ->callAction(TestAction::make('edit')->table($placement), ['cv_file' => []])->assertHasNoFormErrors();
        $placement->refresh();
        $this->assertNull($placement->cv_file);
        $this->assertNull($placement->cv_text);
        $this->assertNotNull($placement->cv_path, 'back to a CV built from the profile');
    }

    public function test_without_an_upload_the_profile_is_used(): void
    {
        $role = app(ListingGrader::class)->grade(JobListing::create(['title' => 'Finance Placement', 'description' => self::ADVERT]));

        $this->assertSame(25, $role->cv_match);
    }
}
