<?php

declare(strict_types=1);

namespace Tests\Mocks;

use App\Contracts\JobSourceInterface;
use App\Model\JobPosting;

/**
 * Mock job source returning fake JobPosting objects without calling USAJOBS API.
 */
final class MockJobSource implements JobSourceInterface
{
    public ?string $lastKeyword = null;
    public ?string $lastLocation = null;

    /**
     * @param JobPosting[] $fakeJobs
     */
    public function __construct(
        private readonly array $fakeJobs
    ) {
    }

    public function searchJobs(string $keyword, string $location): array
    {
        $this->lastKeyword = $keyword;
        $this->lastLocation = $location;

        return $this->fakeJobs;
    }
}
