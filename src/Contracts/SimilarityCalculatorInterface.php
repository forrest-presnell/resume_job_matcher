<?php

declare(strict_types=1);

namespace App\Contracts;

interface SimilarityCalculatorInterface
{
    /**
     * Computes similarity score between two numeric embedding vectors.
     *
     * @param float[] $vecA
     * @param float[] $vecB
     */
    public function calculate(array $vecA, array $vecB): float;
}
