<?php

declare(strict_types=1);

namespace App\Contracts;

interface UserRepositoryInterface
{
    /**
     * Finds a user record by username.
     *
     * @return array{id: int, username: string, password_hash: string}|null
     */
    public function findByUsername(string $username): ?array;

    /**
     * Persists a new user with a hashed password.
     */
    public function create(string $username, string $passwordHash): int;
}
