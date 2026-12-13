<?php

declare(strict_types=1);

namespace App\Service;

use App\Contracts\ResumeExtractorInterface;
use RuntimeException;

/**
 * Extracts text from uploaded PDF resumes using poppler-utils (pdftotext).
 */
final class PdfResumeExtractor implements ResumeExtractorInterface
{
    public function extractText(string $filePath): string
    {
        if (!is_file($filePath) || !is_readable($filePath)) {
            throw new RuntimeException('Uploaded resume file is missing or unreadable.');
        }

        $command = 'pdftotext -layout ' . escapeshellarg($filePath) . ' -';
        $extractedText = shell_exec($command);

        if (!is_string($extractedText) || trim($extractedText) === '') {
            throw new RuntimeException('Failed to extract text from the provided PDF file.');
        }

        return $extractedText;
    }
}
