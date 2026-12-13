<?php

declare(strict_types=1);

namespace App\Model;

/**
 * Immutable value object pairing a JobPosting with its computed similarity score.
 */
final class JobMatch
{
    public function __construct(
        public readonly JobPosting $job,
        public readonly float $score
    ) {
    }

    public function getPercentage(int $precision = 1): float
    {
        return round($this->score * 100, $precision);
    }

    /**
     * Converts match to a session-serializable associative array for view rendering.
     *
     * @return array{title: string, org: string, location: string, url: string, score: float}
     */
    public function toArray(): array
    {
        return [
            'title' => $this->job->title,
            'org' => $this->job->organization,
            'location' => $this->job->location,
            'url' => $this->job->url,
            'score' => $this->score,
        ];
    }
}
