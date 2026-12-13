<?php

declare(strict_types=1);

namespace App\Service;

use App\Contracts\EmbeddingServiceInterface;
use RuntimeException;

/**
 * HTTP client for the local Python all-MiniLM-L6-v2 Flask embedding microservice.
 */
final class LlmEmbeddingClient implements EmbeddingServiceInterface
{
    public function __construct(
        private readonly string $endpointUrl,
        private readonly int $timeoutSeconds = 30
    ) {
    }

    public function embed(string $text): array
    {
        $ch = curl_init($this->endpointUrl);
        if ($ch === false) {
            throw new RuntimeException('Failed to initialize HTTP client for embedding service.');
        }

        $payload = json_encode(['texts' => [$text]], JSON_THROW_ON_ERROR);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_TIMEOUT => $this->timeoutSeconds,
        ]);

        $response = curl_exec($ch);
        $curlError = curl_error($ch);
        $statusCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($response === false || $statusCode >= 400) {
            throw new RuntimeException(
                sprintf('Embedding service request failed (HTTP %d): %s', $statusCode, $curlError ?: 'Unknown error')
            );
        }

        $data = json_decode((string) $response, true);
        if (!is_array($data) || !isset($data['embeddings'][0]) || !is_array($data['embeddings'][0])) {
            throw new RuntimeException('Embedding service returned an unexpected response format.');
        }

        return array_map('floatval', $data['embeddings'][0]);
    }
}
