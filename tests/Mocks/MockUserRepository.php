<?php

declare(strict_types=1);

namespace Tests\Mocks;

use App\Contracts\UserRepositoryInterface;

/**
 * In-memory mock implementation of UserRepositoryInterface (no MySQL required).
 */
final class MockUserRepository implements UserRepositoryInterface
{
    /** @var array<string, array{id: int, username: string, password_hash: string}> */
    private array $users = [];
    private int $nextId = 1;

    public function findByUsername(string $username): ?array
    {
        return $this->users[$username] ?? null;
    }

    public function create(string $username, string $passwordHash): int
    {
        $id = $this->nextId++;
        $this->users[$username] = [
            'id' => $id,
            'username' => $username,
            'password_hash' => $passwordHash,
        ];

        return $id;
    }
}
