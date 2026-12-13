<?php

declare(strict_types=1);

namespace App\Repository;

use App\Contracts\JobRepositoryInterface;
use App\Model\JobPosting;
use PDO;

final class MySqlJobRepository implements JobRepositoryInterface
{
    public function __construct(
        private readonly PDO $pdo
    ) {
    }

    public function findEmbeddingByHash(string $hash): ?array
    {
        $stmt = $this->pdo->prepare('SELECT semantic_value FROM job_postings WHERE hash = ?');
        $stmt->execute([$hash]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row === false || !isset($row['semantic_value'])) {
            return null;
        }

        $decoded = json_decode((string) $row['semantic_value'], true);

        return is_array($decoded) ? $decoded : null;
    }

    public function save(string $hash, JobPosting $job, array $embedding): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT IGNORE INTO job_postings (hash, title, organization, location, url, semantic_value)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $hash,
            $job->title,
            $job->organization,
            $job->location,
            $job->url,
            json_encode($embedding, JSON_THROW_ON_ERROR),
        ]);
    }
}
