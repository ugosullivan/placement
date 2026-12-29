<?php

namespace App\Services\Jobs;

use App\Enums\BuFlag;

final readonly class ScoreResult
{
    /** @param  list<array{points: int, text: string}>  $reasons */
    public function __construct(
        public int $score,
        public BuFlag $flag,
        public array $reasons,
        public ?string $startText,
        public ?string $durationText,
        public ?string $visaText,
        public bool $notFinance = false,
    ) {}

    /** The fields this sets on a JobListing. */
    public function attributes(): array
    {
        return [
            'score' => $this->score,
            'bu_flag' => $this->flag,
            'reasons' => $this->reasons,
            'start_text' => $this->startText,
            'duration_text' => $this->durationText,
            'visa_text' => $this->visaText,
        ];
    }
}
