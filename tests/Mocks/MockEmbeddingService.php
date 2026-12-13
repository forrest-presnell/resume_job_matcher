<?php

declare(strict_types=1);

namespace Tests\Mocks;

use App\Contracts\EmbeddingServiceInterface;

/**
 * Mock LLM embedding service returning predefined vectors without calling Flask/all-MiniLM-L6-v2.
 */
final class MockEmbeddingService implements EmbeddingServiceInterface
{
    public int $callCount = 0;

    /** @var string[] */
    public array $embeddedTexts = [];

    /**
     * @param array<string, float[]> $vectorMap Maps exact text (or substring) to fake vectors
     * @param float[] $defaultVector
     */
    public function __construct(
        private readonly array $vectorMap = [],
        private readonly array $defaultVector = [1.0, 0.0, 0.0]
    ) {
    }

    public function embed(string $text): array
    {
        $this->callCount++;
        $this->embeddedTexts[] = $text;

        if (isset($this->vectorMap[$text])) {
            return $this->vectorMap[$text];
        }

        foreach ($this->vectorMap as $keyword => $vector) {
            if ($keyword !== '' && str_contains($text, $keyword)) {
                return $vector;
            }
        }

        return $this->defaultVector;
    }
}
