<?php

declare(strict_types=1);

namespace Tests\Mocks;

use App\Contracts\ResumeExtractorInterface;

/**
 * Mock PDF extractor returning deterministic fake resume text (no pdftotext shell call).
 */
final class MockResumeExtractor implements ResumeExtractorInterface
{
    public function __construct(
        private readonly string $fakeText
    ) {
    }

    public function extractText(string $filePath): string
    {
        return $this->fakeText;
    }
}
