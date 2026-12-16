<?php

namespace App\Services\Jobs\Sources;

/**
 * A feed of roles. fetch() yields one array per role:
 * external_id, title, company, url, location, description, salary_min, salary_max,
 * contract_type, hours_type, posted_on (Y-m-d), closing_on (Y-m-d). Missing keys mean unknown.
 */
interface JobSource
{
    public function name(): string;

    /** False when the source has no API key, so it is skipped quietly. */
    public function enabled(): bool;

    /** @return iterable<array<string, mixed>> */
    public function fetch(): iterable;
}
