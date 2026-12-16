<?php

namespace App\Services\Jobs\Sources;

use App\Models\Company;
use App\Support\PlainText;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Public job boards of the firms in Companies that have an ATS and slug:
 * Greenhouse, Lever and Ashby all publish open roles as JSON with no key.
 * Only roles whose title looks like finance/economics or a placement are kept.
 */
class AtsSource implements JobSource
{
    private const KEEP = '/financ|account|audit|tax|econom|analyst|treasury|invest|risk|intern|placement|graduate|trainee/i';

    public function name(): string
    {
        return 'ats';
    }

    public function enabled(): bool
    {
        return true;
    }

    public function fetch(): iterable
    {
        $companies = Company::query()->whereNotNull('ats')->whereNotNull('ats_slug')->get();

        foreach ($companies as $company) {
            try {
                $jobs = $this->jobs($company->ats, $company->ats_slug);
                $company->forceFill(['ats_checked_at' => now(), 'ats_error' => null])->save();
            } catch (Throwable $e) {
                $company->forceFill(['ats_checked_at' => now(), 'ats_error' => Str::limit($e->getMessage(), 250)])->save();

                continue;
            }

            foreach ($jobs as $job) {
                if (preg_match(self::KEEP, $job['title'])) {
                    yield ['company' => $company->name] + $job;
                }
            }
        }
    }

    /** @return list<array<string, mixed>> */
    public function jobs(string $ats, string $slug): array
    {
        $slug = rawurlencode($slug);

        return match ($ats) {
            'greenhouse' => collect(Http::timeout(20)->get("https://boards-api.greenhouse.io/v1/boards/{$slug}/jobs", ['content' => 'true'])->throw()->json('jobs') ?? [])
                ->map(fn (array $job) => [
                    'external_id' => "greenhouse:{$slug}:{$job['id']}",
                    'title' => $job['title'] ?? '',
                    'url' => $job['absolute_url'] ?? null,
                    'location' => $job['location']['name'] ?? null,
                    'description' => PlainText::from(html_entity_decode((string) ($job['content'] ?? ''), ENT_QUOTES | ENT_HTML5)),
                    'posted_on' => self::date($job['updated_at'] ?? null),
                ])->all(),

            'lever' => collect(Http::timeout(20)->get("https://api.lever.co/v0/postings/{$slug}", ['mode' => 'json'])->throw()->json() ?? [])
                ->map(fn (array $job) => [
                    'external_id' => "lever:{$slug}:{$job['id']}",
                    'title' => $job['text'] ?? '',
                    'url' => $job['hostedUrl'] ?? null,
                    'location' => $job['categories']['location'] ?? null,
                    'description' => $job['descriptionPlain'] ?? null,
                    'hours_type' => $job['categories']['commitment'] ?? null,
                    'posted_on' => isset($job['createdAt']) ? Carbon::createFromTimestampMs($job['createdAt'])->toDateString() : null,
                ])->all(),

            'ashby' => collect(Http::timeout(20)->get("https://api.ashbyhq.com/posting-api/job-board/{$slug}")->throw()->json('jobs') ?? [])
                ->map(fn (array $job) => [
                    'external_id' => "ashby:{$slug}:{$job['id']}",
                    'title' => $job['title'] ?? '',
                    'url' => $job['jobUrl'] ?? null,
                    'location' => $job['location'] ?? null,
                    'description' => $job['descriptionPlain'] ?? null,
                    'hours_type' => $job['employmentType'] ?? null,
                    'posted_on' => self::date($job['publishedAt'] ?? null),
                ])->all(),

            default => [],
        };
    }

    /**
     * Try the company name as a slug on each ATS and keep the first that answers,
     * so a target firm needs no slug typed in. Returns [ats, slug] or null.
     *
     * @return array{0: string, 1: string}|null
     */
    public function detect(string $name): ?array
    {
        $candidates = array_unique([
            Str::slug($name, ''),
            Str::slug($name),
            Str::slug(preg_replace('/\b(ltd|limited|plc|llp|uk|group)\b/i', '', $name), ''),
        ]);

        foreach ($candidates as $slug) {
            foreach (array_keys(Company::ATS) as $ats) {
                if ($slug === '') {
                    continue;
                }

                try {
                    $this->jobs($ats, $slug);

                    return [$ats, $slug];
                } catch (Throwable) {
                    // Not on this ATS under this slug.
                }
            }
        }

        return null;
    }

    private static function date(?string $value): ?string
    {
        return $value ? rescue(fn () => Carbon::parse($value)->toDateString(), null, report: false) : null;
    }
}
