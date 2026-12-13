<?php

declare(strict_types=1);

namespace App\Auth;

use App\Contracts\UserRepositoryInterface;

/**
 * Handles user registration and credential verification.
 * Depends on UserRepositoryInterface rather than PDO directly (DIP).
 */
final class AuthService
{
    private const MIN_PASSWORD_LENGTH = 6;

    public function __construct(
        private readonly UserRepositoryInterface $userRepository
    ) {
    }

    /**
     * Registers a new user account after validating input and checking uniqueness.
     *
     * @return array{success: bool, message: string, userId?: int}
     */
    public function register(string $username, string $password): array
    {
        $cleanUsername = trim($username);

        if ($cleanUsername === '') {
            return ['success' => false, 'message' => 'Username cannot be empty.'];
        }

        if (strlen($password) < self::MIN_PASSWORD_LENGTH) {
            return [
                'success' => false,
                'message' => sprintf('Password must be at least %d characters long.', self::MIN_PASSWORD_LENGTH),
            ];
        }

        if ($this->userRepository->findByUsername($cleanUsername) !== null) {
            return ['success' => false, 'message' => 'Username already exists.'];
        }

        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        $userId = $this->userRepository->create($cleanUsername, $passwordHash);

        return [
            'success' => true,
            'message' => 'Registration successful. You can now log in.',
            'userId' => $userId,
        ];
    }

    /**
     * Verifies credentials and returns the authenticated user's ID, or null on failure.
     */
    public function authenticate(string $username, string $password): ?int
    {
        $cleanUsername = trim($username);
        if ($cleanUsername === '' || $password === '') {
            return null;
        }

        $user = $this->userRepository->findByUsername($cleanUsername);
        if ($user === null) {
            return null;
        }

        if (!password_verify($password, $user['password_hash'])) {
            return null;
        }

        return (int) $user['id'];
    }
}
