<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Model\JobPosting;

interface JobRepositoryInterface
{
    /**
     * Returns a cached job embedding vector by content hash, or null on cache miss.
     *
     * @return float[]|null
     */
    public function findEmbeddingByHash(string $hash): ?array;

    /**
     * Persists partial job metadata alongside its computed semantic embedding vector.
     *
     * @param float[] $embedding
     */
    public function save(string $hash, JobPosting $job, array $embedding): void;
}
