<?php

// Role grading, CV builder and BU compliance settings.
// Secrets come from the root .env; everything else has a sensible default.

return [

    // A role at or above this score counts as a good fit in the stats.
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
