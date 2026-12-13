<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Model\JobMatch;
use App\Model\JobPosting;
use PHPUnit\Framework\TestCase;

final class JobPostingModelTest extends TestCase
{
    public function testJobPostingCombinesTitleAndSummaryForSemanticText(): void
    {
        $job = new JobPosting('Systems Analyst', 'DoD', 'Scott AFB, IL', 'https://usajobs.gov/10', 'Analyze networks.');

        $this->assertSame('Systems Analyst Analyze networks.', $job->getSemanticText());
    }

    public function testJobPostingGeneratesConsistentSha256Hash(): void
    {
        $jobA = new JobPosting('Developer', 'GSA', 'Remote', 'https://usajobs.gov/a', 'Write PHP code');
        $jobB = new JobPosting('Developer', 'GSA', 'St. Louis', 'https://usajobs.gov/b', 'Write PHP code');

        $this->assertSame($jobA->getContentHash(), $jobB->getContentHash());
        $this->assertSame(64, strlen($jobA->getContentHash()));
    }

    public function testJobMatchExposesScorePercentageAndArrayFormat(): void
    {
        $job = new JobPosting('Cloud Architect', 'NASA', 'Remote', 'https://usajobs.gov/99', 'Design microservices');
        $match = new JobMatch($job, 0.8764);

        $this->assertSame(87.6, $match->getPercentage());

        $array = $match->toArray();
        $this->assertSame('Cloud Architect', $array['title']);
        $this->assertSame('NASA', $array['org']);
        $this->assertSame('Remote', $array['location']);
        $this->assertSame(0.8764, $array['score']);
    }
}
