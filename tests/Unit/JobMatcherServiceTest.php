<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Model\JobPosting;
use App\Service\CosineSimilarityCalculator;
use App\Service\JobMatcherService;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Mocks\MockEmbeddingService;
use Tests\Mocks\MockJobRepository;
use Tests\Mocks\MockJobSource;
use Tests\Mocks\MockResumeExtractor;
use Tests\Mocks\MockResumeRepository;

final class JobMatcherServiceTest extends TestCase
{
    public function testMatchJobsEmbedsAndCachesOnCacheMiss(): void
    {
        $resumeText = 'Computer Science student experienced in PHP, Python, and Docker.';
        $job = new JobPosting(
            title: 'Software Developer',
            organization: 'Federal Agency',
            location: 'St. Louis, MO',
            url: 'https://usajobs.gov/job/1',
            summary: 'Build PHP and Docker applications.'
        );

        $resumeRepo = new MockResumeRepository();
        $jobRepo = new MockJobRepository();
        $embeddingService = new MockEmbeddingService([
            $resumeText => [1.0, 0.0, 0.0],
            $job->getSemanticText() => [0.9, 0.1, 0.0],
        ]);

        $matcher = new JobMatcherService(
            new MockResumeExtractor($resumeText),
            $resumeRepo,
            new MockJobSource([$job]),
            $jobRepo,
            $embeddingService,
            new CosineSimilarityCalculator(),
            maxResultsToDisplay: 5
        );

        $matches = $matcher->matchJobs(1, '/fake/resume.pdf', 'Software', 'St. Louis');

        $this->assertCount(1, $matches);
        $this->assertSame(2, $embeddingService->callCount);
        $this->assertSame(1, $resumeRepo->saveCount);
        $this->assertSame(1, $jobRepo->saveCount);
    }

    public function testMatchJobsUsesCachedEmbeddingsWithoutCallingEmbeddingService(): void
    {
        $resumeText = 'Cached resume content';
        $resumeHash = hash('sha256', $resumeText);

        $job = new JobPosting('IT Specialist', 'USDA', 'Remote', 'https://usajobs.gov/job/2', 'Manage cloud systems');
        $jobHash = $job->getContentHash();

        $resumeRepo = new MockResumeRepository([$resumeHash => [1.0, 0.0]]);
        $jobRepo = new MockJobRepository([$jobHash => [1.0, 0.0]]);
        $embeddingService = new MockEmbeddingService();

        $matcher = new JobMatcherService(
            new MockResumeExtractor($resumeText),
            $resumeRepo,
            new MockJobSource([$job]),
            $jobRepo,
            $embeddingService,
            new CosineSimilarityCalculator()
        );

        $matches = $matcher->matchJobs(1, '/fake/resume.pdf');

        $this->assertCount(1, $matches);
        $this->assertEqualsWithDelta(1.0, $matches[0]->score, 1e-9);
        $this->assertSame(0, $embeddingService->callCount);
        $this->assertSame(0, $resumeRepo->saveCount);
        $this->assertSame(0, $jobRepo->saveCount);
    }

    public function testMatchJobsOnlyEmbedsUncachedJobsInMixedCacheScenario(): void
    {
        $resumeText = 'Data analyst resume';
        $resumeHash = hash('sha256', $resumeText);

        $cachedJob = new JobPosting('Cached Analyst', 'Treasury', 'DC', 'https://usajobs.gov/1', 'SQL work');
        $uncachedJob = new JobPosting('New Data Engineer', 'NASA', 'Houston', 'https://usajobs.gov/2', 'Python pipelines');

        $resumeRepo = new MockResumeRepository([$resumeHash => [1.0, 0.0]]);
        $jobRepo = new MockJobRepository([$cachedJob->getContentHash() => [0.5, 0.5]]);
        $embeddingService = new MockEmbeddingService([
            $uncachedJob->getSemanticText() => [1.0, 0.0],
        ]);

        $matcher = new JobMatcherService(
            new MockResumeExtractor($resumeText),
            $resumeRepo,
            new MockJobSource([$cachedJob, $uncachedJob]),
            $jobRepo,
            $embeddingService,
            new CosineSimilarityCalculator()
        );

        $matches = $matcher->matchJobs(1, '/fake/resume.pdf');

        $this->assertCount(2, $matches);
        $this->assertSame(1, $embeddingService->callCount);
        $this->assertSame(1, $jobRepo->saveCount);
        $this->assertSame('New Data Engineer', $matches[0]->job->title);
    }

    public function testMatchJobsRanksResultsByDescendingSimilarity(): void
    {
        $resumeText = 'Software Engineering Resume';
        $lowJob = new JobPosting('Park Ranger', 'NPS', 'Montana', 'https://usajobs.gov/low', 'Forest trails');
        $midJob = new JobPosting('IT Support', 'VA', 'St. Louis', 'https://usajobs.gov/mid', 'Helpdesk tickets');
        $highJob = new JobPosting('Backend Engineer', 'GSA', 'Remote', 'https://usajobs.gov/high', 'PHP and APIs');

        $embeddingService = new MockEmbeddingService([
            $resumeText => [1.0, 0.0, 0.0],
            $lowJob->getSemanticText() => [0.0, 1.0, 0.0],
            $midJob->getSemanticText() => [0.6, 0.8, 0.0],
            $highJob->getSemanticText() => [0.99, 0.14, 0.0],
        ]);

        $matcher = new JobMatcherService(
            new MockResumeExtractor($resumeText),
            new MockResumeRepository(),
            new MockJobSource([$lowJob, $midJob, $highJob]),
            new MockJobRepository(),
            $embeddingService,
            new CosineSimilarityCalculator()
        );

        $matches = $matcher->matchJobs(1, '/fake/resume.pdf');

        $this->assertSame('Backend Engineer', $matches[0]->job->title);
        $this->assertSame('IT Support', $matches[1]->job->title);
        $this->assertSame('Park Ranger', $matches[2]->job->title);
        $this->assertGreaterThan($matches[1]->score, $matches[0]->score);
        $this->assertGreaterThan($matches[2]->score, $matches[1]->score);
    }

    public function testMatchJobsRespectsMaxResultsLimit(): void
    {
        $jobs = [];
        for ($i = 1; $i <= 7; $i++) {
            $jobs[] = new JobPosting("Role {$i}", 'Agency', 'USA', "https://usajobs.gov/{$i}", "Summary {$i}");
        }

        $matcher = new JobMatcherService(
            new MockResumeExtractor('Resume text'),
            new MockResumeRepository(),
            new MockJobSource($jobs),
            new MockJobRepository(),
            new MockEmbeddingService([], [1.0, 0.0]),
            new CosineSimilarityCalculator(),
            maxResultsToDisplay: 5
        );

        $matches = $matcher->matchJobs(1, '/fake/resume.pdf');

        $this->assertCount(5, $matches);
    }

    public function testMatchJobsReturnsAllResultsWhenMaxResultsIsZero(): void
    {
        $jobs = [];
        for ($i = 1; $i <= 7; $i++) {
            $jobs[] = new JobPosting("Role {$i}", 'Agency', 'USA', "https://usajobs.gov/{$i}", "Summary {$i}");
        }

        $matcher = new JobMatcherService(
            new MockResumeExtractor('Resume text'),
            new MockResumeRepository(),
            new MockJobSource($jobs),
            new MockJobRepository(),
            new MockEmbeddingService([], [1.0, 0.0]),
            new CosineSimilarityCalculator(),
            maxResultsToDisplay: 0
        );

        $matches = $matcher->matchJobs(1, '/fake/resume.pdf');

        $this->assertCount(7, $matches);
    }

    public function testMatchJobsReturnsEmptyArrayWhenNoJobsFound(): void
    {
        $jobSource = new MockJobSource([]);
        $matcher = new JobMatcherService(
            new MockResumeExtractor('Resume text'),
            new MockResumeRepository(),
            $jobSource,
            new MockJobRepository(),
            new MockEmbeddingService([], [1.0, 0.0]),
            new CosineSimilarityCalculator()
        );

        $matches = $matcher->matchJobs(1, '/fake/resume.pdf', 'Underwater Basket Weaving', 'Antarctica');

        $this->assertSame([], $matches);
        $this->assertSame('Underwater Basket Weaving', $jobSource->lastKeyword);
        $this->assertSame('Antarctica', $jobSource->lastLocation);
    }

    public function testMatchJobsThrowsExceptionWhenPdfTextIsEmpty(): void
    {
        $matcher = new JobMatcherService(
            new MockResumeExtractor("   \n\t  "),
            new MockResumeRepository(),
            new MockJobSource([]),
            new MockJobRepository(),
            new MockEmbeddingService(),
            new CosineSimilarityCalculator()
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Resume contains no readable text.');
        $matcher->matchJobs(1, '/fake/blank.pdf');
    }
}
