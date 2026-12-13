<?php

declare(strict_types=1);

namespace App\Model;

/**
 * Immutable value object representing a job posting fetched from an external job source.
 */
final class JobPosting
{
    public function __construct(
        public readonly string $title,
        public readonly string $organization,
        public readonly string $location,
        public readonly string $url,
        public readonly string $summary
    ) {
    }

    /**
     * Combines title and summary into the canonical text used for semantic embedding.
     */
    public function getSemanticText(): string
    {
        return trim($this->title . ' ' . $this->summary);
    }

    /**
     * Produces a deterministic SHA-256 content hash for deduplication and caching.
     */
    public function getContentHash(): string
    {
        return hash('sha256', $this->getSemanticText());
    }
}
