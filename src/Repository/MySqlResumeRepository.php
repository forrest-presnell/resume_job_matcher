<?php

declare(strict_types=1);

namespace App\Repository;

use App\Contracts\ResumeRepositoryInterface;
use PDO;

final class MySqlResumeRepository implements ResumeRepositoryInterface
{
    public function __construct(
        private readonly PDO $pdo
    ) {
    }

    public function findEmbeddingByHash(string $textHash): ?array
    {
        $stmt = $this->pdo->prepare('SELECT semantic_value FROM resumes WHERE text_hash = ?');
        $stmt->execute([$textHash]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row === false || !isset($row['semantic_value'])) {
            return null;
        }

        $decoded = json_decode((string) $row['semantic_value'], true);

        return is_array($decoded) ? $decoded : null;
    }

    public function save(int $userId, string $textHash, array $embedding): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT IGNORE INTO resumes (user_id, text_hash, semantic_value) VALUES (?, ?, ?)'
        );
        $stmt->execute([$userId, $textHash, json_encode($embedding, JSON_THROW_ON_ERROR)]);
    }
}
