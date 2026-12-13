<?php

declare(strict_types=1);

namespace App\Contracts;

interface EmbeddingServiceInterface
{
    /**
     * Generates a dense semantic embedding vector for the given text.
     *
     * @return float[]
     * @throws \RuntimeException If the embedding service fails or returns an invalid payload.
     */
    public function embed(string $text): array;
}
