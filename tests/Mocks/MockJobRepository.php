<?php

declare(strict_types=1);

namespace Tests\Mocks;

use App\Contracts\JobRepositoryInterface;
use App\Model\JobPosting;

/**
 * In-memory mock implementation of JobRepositoryInterface.
 */
final class MockJobRepository implements JobRepositoryInterface
{
    /** @var array<string, float[]> */
    public array $cache = [];

    public int $saveCount = 0;

    /**
     * @param array<string, float[]> $initialCache
     */
    public function __construct(array $initialCache = [])
    {
        $this->cache = $initialCache;
    }

    public function findEmbeddingByHash(string $hash): ?array
    {
        return $this->cache[$hash] ?? null;
    }

    public function save(string $hash, JobPosting $job, array $embedding): void
    {
        $this->saveCount++;
        $this->cache[$hash] = $embedding;
    }
}
