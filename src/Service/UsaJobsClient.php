<?php

declare(strict_types=1);

namespace App\Service;

use App\Contracts\JobSourceInterface;
use App\Model\JobPosting;
use RuntimeException;

/**
 * Fetches paginated job postings from the USAJOBS public search API.
 */
final class UsaJobsClient implements JobSourceInterface
{
    private const BASE_URL = 'https://data.usajobs.gov/api/search';

    public function __construct(
        private readonly string $apiEmail,
        private readonly string $apiKey,
        private readonly int $resultsPerPage = 500,
        private readonly int $timeoutSeconds = 30
    ) {
    }

    public function searchJobs(string $keyword, string $location): array
    {
        if ($this->apiEmail === '' || $this->apiKey === '') {
            throw new RuntimeException(
                'USAJOBS API credentials are missing. Configure USAJOBS_EMAIL and USAJOBS_API_KEY in .env.'
            );
        }

        $encodedKeyword = urlencode(trim($keyword));
        $encodedLocation = urlencode(trim($location));
        $postings = [];
        $page = 1;

        do {
            $url = sprintf(
                '%s?Keyword=%s&LocationName=%s&ResultsPerPage=%d&Page=%d',
                self::BASE_URL,
                $encodedKeyword,
                $encodedLocation,
                $this->resultsPerPage,
                $page
            );

            $currentItems = $this->fetchPage($url);
            foreach ($currentItems as $item) {
                $desc = $item['MatchedObjectDescriptor'] ?? [];
                $postings[] = new JobPosting(
                    title: (string) ($desc['PositionTitle'] ?? 'Untitled Position'),
                    organization: (string) ($desc['OrganizationName'] ?? 'Unknown Organization'),
                    location: (string) ($desc['PositionLocationDisplay'] ?? 'Location Not Specified'),
                    url: (string) ($desc['PositionURI'] ?? '#'),
                    summary: (string) ($desc['UserArea']['Details']['JobSummary'] ?? '')
                );
            }

            $page++;
        } while (count($currentItems) === $this->resultsPerPage);

        return $postings;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function fetchPage(string $url): array
    {
        $ch = curl_init($url);
        if ($ch === false) {
            throw new RuntimeException('Failed to initialize HTTP client for USAJOBS API.');
        }

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $this->timeoutSeconds,
            CURLOPT_HTTPHEADER => [
                'Host: data.usajobs.gov',
                'User-Agent: ' . $this->apiEmail,
                'Authorization-Key: ' . $this->apiKey,
            ],
        ]);

        $response = curl_exec($ch);
        $curlError = curl_error($ch);
        $statusCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($response === false || $statusCode >= 400) {
            throw new RuntimeException(
                sprintf('USAJOBS API request failed (HTTP %d): %s', $statusCode, $curlError ?: 'Unknown error')
            );
        }

        $decoded = json_decode((string) $response, true);
        if (!is_array($decoded)) {
            return [];
        }

        $items = $decoded['SearchResult']['SearchResultItems'] ?? [];

        return is_array($items) ? $items : [];
    }
}
