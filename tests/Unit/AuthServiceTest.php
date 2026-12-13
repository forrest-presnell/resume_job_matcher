<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Auth\AuthService;
use PHPUnit\Framework\TestCase;
use Tests\Mocks\MockUserRepository;

final class AuthServiceTest extends TestCase
{
    private MockUserRepository $userRepository;
    private AuthService $authService;

    protected function setUp(): void
    {
        $this->userRepository = new MockUserRepository();
        $this->authService = new AuthService($this->userRepository);
    }

    public function testRegisterSucceedsForNewUserAndHashesPassword(): void
    {
        $result = $this->authService->register('forrest', 'StrongPass123');

        $this->assertTrue($result['success']);
        $this->assertSame(1, $result['userId']);

        $stored = $this->userRepository->findByUsername('forrest');
        $this->assertNotNull($stored);
        $this->assertNotSame('StrongPass123', $stored['password_hash']);
        $this->assertTrue(password_verify('StrongPass123', $stored['password_hash']));
    }

    public function testRegisterFailsWhenUsernameAlreadyExists(): void
    {
        $this->authService->register('student1', 'SecretPass1');
        $duplicate = $this->authService->register('student1', 'AnotherPass2');

        $this->assertFalse($duplicate['success']);
        $this->assertSame('Username already exists.', $duplicate['message']);
    }

    public function testRegisterFailsForEmptyUsername(): void
    {
        $result = $this->authService->register('   ', 'ValidPass123');

        $this->assertFalse($result['success']);
        $this->assertSame('Username cannot be empty.', $result['message']);
    }

    public function testRegisterFailsForShortPassword(): void
    {
        $result = $this->authService->register('student2', '12345');

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('at least 6 characters', $result['message']);
    }

    public function testLoginSucceedsWithValidCredentials(): void
    {
        $this->authService->register('grad_user', 'MySecurePass');
        $userId = $this->authService->authenticate('grad_user', 'MySecurePass');

        $this->assertSame(1, $userId);
    }

    public function testLoginFailsWithWrongPassword(): void
    {
        $this->authService->register('grad_user', 'MySecurePass');
        $userId = $this->authService->authenticate('grad_user', 'WrongPassword');

        $this->assertNull($userId);
    }

    public function testLoginFailsForUnknownUsername(): void
    {
        $userId = $this->authService->authenticate('nonexistent_user', 'AnyPassword');

        $this->assertNull($userId);
    }
}
