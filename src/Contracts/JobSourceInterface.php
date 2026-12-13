<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Model\JobPosting;

interface JobSourceInterface
{
    /**
     * Fetches job postings matching optional keyword and location filters.
     *
     * @return JobPosting[]
     */
    public function searchJobs(string $keyword, string $location): array;
}
