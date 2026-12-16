<?php

// Role finder, CV builder and BU compliance settings.
// Secrets come from the root .env; everything else has a sensible default.

return [

    // ── Sources ────────────────────────────────────────────────────────────
    'reed' => [
        'key' => env('REED_API_KEY'),
        // Full advert text is fetched for new Reed jobs (the search only gives a snippet).
        'details_per_run' => (int) env('REED_DETAILS_PER_RUN', 150),
    ],

    'adzuna' => [
        'app_id' => env('ADZUNA_APP_ID'),
        'app_key' => env('ADZUNA_APP_KEY'),
        'pages' => 2,
    ],

    'companies_house' => [
        'key' => env('COMPANIES_HOUSE_API_KEY'),
        // Accounting, bookkeeping, auditing and tax consultancy; financial management.
        'sic_codes' => ['69201', '69202', '69203', '70221'],
        'locations' => ['Bournemouth', 'Poole', 'Christchurch', 'Southampton', 'Winchester', 'Portsmouth', 'London'],
        'per_location' => 100,
    ],

    // Search phrases sent to Reed and Adzuna every night.
    'searches' => [
        'finance placement',
        'accounting placement',
        'finance industrial placement',
        'economics placement',
        'finance internship 12 month',
        'accounts assistant placement',
        'audit placement',
        'year in industry finance',
        'placement year finance',
        'finance analyst internship',
        'economic analyst internship',
        'tax placement',
    ],

    // Days without being seen in a feed before a role counts as closed.
    'stale_after_days' => 7,

    // Roles at or above this score (and not flagged "unlikely") are moved to
    // Placements on their own, with a tailored CV. 0 switches it off.
    'auto_shortlist_score' => (int) env('PLACEMENT_AUTO_SHORTLIST_SCORE', 75),

    // A role at or above this score counts as a good fit in stats and alerts.
    'good_fit_score' => 60,

    // ── BU rules ───────────────────────────────────────────────────────────
    'rules' => [
        'start_from' => '2027-06-07',
        'start_to' => '2027-06-14',
        'min_weeks' => 30,
        'min_weekly_hours' => 30,
        'approval_days' => 14,
        'coursework_due' => '2028-01-24 12:00',
        // Day of the month the previous month's visa monitoring form is due.
        'visa_form_day' => 1,
    ],

    // Places worth a small bonus (a role elsewhere is still scored, just lower).
    'preferred_locations' => ['bournemouth', 'poole', 'dorset', 'southampton', 'hampshire', 'winchester', 'portsmouth', 'london', 'remote', 'hybrid'],

    // ── CV ─────────────────────────────────────────────────────────────────
    'cv' => [
        'name' => env('CV_NAME', 'Your Name'),
        'email' => env('CV_EMAIL'),
        'phone' => env('CV_PHONE'),
        'location' => env('CV_LOCATION', 'Bournemouth, UK'),
        'links' => array_filter(explode(',', (string) env('CV_LINKS', ''))),
        'bullets_per_role' => 4,
        'projects' => 2,
    ],

    // {company}, {role}, {name}, {highlights} and {date} are filled in.
    'cover_letter' => <<<'TXT'
{date}

Dear Hiring Manager,

I am writing to apply for the {role} position at {company}. I am an MSc student at Bournemouth University, and this role would form the 30-week work placement in my course, starting in June 2027. Because the placement is an assessed part of my degree, it is permitted under my Student visa and needs no sponsorship.

{highlights}

[Why {company} in particular: one or two sentences about the firm, its clients or its work.]

I would welcome the chance to discuss how I could contribute to your team. Thank you for considering my application.

Yours faithfully,
{name}
TXT,

];
