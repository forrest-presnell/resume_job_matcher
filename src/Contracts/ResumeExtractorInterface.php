<?php

declare(strict_types=1);

namespace App\Contracts;

interface ResumeExtractorInterface
{
    /**
     * Extracts plain text from a resume file path.
     *
     * @throws \RuntimeException If the file cannot be read or contains no extractable text.
     */
    public function extractText(string $filePath): string;
}
