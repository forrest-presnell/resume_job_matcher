<?php

declare(strict_types=1);

namespace App\Contracts;

interface ResumeRepositoryInterface
{
    /**
     * Returns a cached semantic embedding vector by SHA-256 text hash, or null on cache miss.
     *
     * @return float[]|null
     */
    public function findEmbeddingByHash(string $textHash): ?array;

    /**
     * Stores a resume text hash and its computed semantic embedding vector.
     *
     * @param float[] $embedding
     */
    public function save(int $userId, string $textHash, array $embedding): void;
}
