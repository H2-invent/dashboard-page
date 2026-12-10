<?php

namespace App\Tests\Security;

use App\Security\KeycloakUser;
use App\Security\KeycloakUserProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\User\InMemoryUser;

final class KeycloakUserProviderTest extends TestCase
{
    public function testRefreshKeepsProfileAndRoles(): void
    {
        $user = new KeycloakUser('max', 'Max Muster', 'max@a.example', ['ROLE_ADMIN']);

        $refreshed = (new KeycloakUserProvider())->refreshUser($user);

        self::assertSame('Max Muster', $refreshed->getDisplayName());
        self::assertSame('max@a.example', $refreshed->getEmail());
        self::assertEqualsCanonicalizing(['ROLE_ADMIN', 'ROLE_USER'], $refreshed->getRoles());
    }

    public function testLoadByIdentifierUsesPlaceholderEmail(): void
    {
        $user = (new KeycloakUserProvider())->loadUserByIdentifier('max');

        self::assertSame('max@local.invalid', $user->getEmail());
        self::assertSame(['ROLE_USER'], $user->getRoles());
    }

    public function testSupportsOnlyKeycloakUser(): void
    {
        $provider = new KeycloakUserProvider();

        self::assertTrue($provider->supportsClass(KeycloakUser::class));
        self::assertFalse($provider->supportsClass(InMemoryUser::class));

        $this->expectException(UnsupportedUserException::class);
        $provider->refreshUser(new InMemoryUser('x', null));
    }
}
