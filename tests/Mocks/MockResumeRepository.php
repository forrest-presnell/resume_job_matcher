<?php

declare(strict_types=1);

namespace Tests\Mocks;

use App\Contracts\ResumeRepositoryInterface;

/**
 * In-memory mock implementation of ResumeRepositoryInterface.
 */
final class MockResumeRepository implements ResumeRepositoryInterface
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

    public function findEmbeddingByHash(string $textHash): ?array
    {
        return $this->cache[$textHash] ?? null;
    }

    public function save(int $userId, string $textHash, array $embedding): void
    {
        $this->saveCount++;
        $this->cache[$textHash] = $embedding;
    }
}
