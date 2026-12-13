<?php

declare(strict_types=1);

namespace App\Service;

use App\Contracts\SimilarityCalculatorInterface;
use InvalidArgumentException;

/**
 * Computes cosine similarity between two dense embedding vectors.
 */
final class CosineSimilarityCalculator implements SimilarityCalculatorInterface
{
    public function calculate(array $vecA, array $vecB): float
    {
        $countA = count($vecA);
        $countB = count($vecB);

        if ($countA === 0 || $countB === 0) {
            throw new InvalidArgumentException('Embedding vectors cannot be empty.');
        }

        if ($countA !== $countB) {
            throw new InvalidArgumentException('Embedding vectors must have identical dimensions.');
        }

        $dotProduct = 0.0;
        $normA = 0.0;
        $normB = 0.0;

        for ($i = 0; $i < $countA; $i++) {
            $a = (float) $vecA[$i];
            $b = (float) $vecB[$i];
            $dotProduct += $a * $b;
            $normA += $a * $a;
            $normB += $b * $b;
        }

        $denominator = sqrt($normA) * sqrt($normB);
        if ($denominator == 0.0) {
            return 0.0;
        }

        return $dotProduct / $denominator;
    }
}
