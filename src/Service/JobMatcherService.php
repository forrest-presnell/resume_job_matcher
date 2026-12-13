<?php

declare(strict_types=1);

namespace App\Service;

use App\Contracts\EmbeddingServiceInterface;
use App\Contracts\JobRepositoryInterface;
use App\Contracts\JobSourceInterface;
use App\Contracts\ResumeExtractorInterface;
use App\Contracts\ResumeRepositoryInterface;
use App\Contracts\SimilarityCalculatorInterface;
use App\Model\JobMatch;
use RuntimeException;

/**
 * High-level orchestrator for the Resume-to-Job matching workflow.
 * Depends solely on abstractions (Dependency Inversion Principle), making every
 * external dependency (PDF extractor, MySQL, USAJOBS API, LLM service) swappable and mockable.
 */
final class JobMatcherService
{
    public function __construct(
        private readonly ResumeExtractorInterface $resumeExtractor,
        private readonly ResumeRepositoryInterface $resumeRepository,
        private readonly JobSourceInterface $jobSource,
        private readonly JobRepositoryInterface $jobRepository,
        private readonly EmbeddingServiceInterface $embeddingService,
        private readonly SimilarityCalculatorInterface $similarityCalculator,
        private readonly int $maxResultsToDisplay = 5
    ) {
    }

    /**
     * Extracts the resume, retrieves or computes embeddings with partial data retention,
     * scores all fetched job postings, and returns the top-ranked matches.
     *
     * @return JobMatch[]
     */
    public function matchJobs(
        int $userId,
        string $resumeFilePath,
        string $keyword = '',
        string $location = ''
    ): array {
        $resumeText = trim($this->resumeExtractor->extractText($resumeFilePath));
        if ($resumeText === '') {
            throw new RuntimeException('Resume contains no readable text.');
        }

        $resumeHash = hash('sha256', $resumeText);
        $resumeEmbedding = $this->resumeRepository->findEmbeddingByHash($resumeHash);
        if ($resumeEmbedding === null) {
            $resumeEmbedding = $this->embeddingService->embed($resumeText);
            $this->resumeRepository->save($userId, $resumeHash, $resumeEmbedding);
        }

        $jobs = $this->jobSource->searchJobs($keyword, $location);
        if ($jobs === []) {
            return [];
        }

        $scoredMatches = [];
        foreach ($jobs as $job) {
            $jobHash = $job->getContentHash();
            $jobEmbedding = $this->jobRepository->findEmbeddingByHash($jobHash);

            if ($jobEmbedding === null) {
                $jobEmbedding = $this->embeddingService->embed($job->getSemanticText());
                $this->jobRepository->save($jobHash, $job, $jobEmbedding);
            }

            $score = $this->similarityCalculator->calculate($resumeEmbedding, $jobEmbedding);
            $scoredMatches[] = new JobMatch($job, $score);
        }

        usort(
            $scoredMatches,
            static fn(JobMatch $a, JobMatch $b): int => $b->score <=> $a->score
        );

        if ($this->maxResultsToDisplay > 0) {
            return array_slice($scoredMatches, 0, $this->maxResultsToDisplay);
        }

        return $scoredMatches;
    }
}
