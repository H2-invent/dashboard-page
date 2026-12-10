<?php

namespace App\Tests\Security;

use App\Security\KeycloakAuthenticator;
use App\Security\KeycloakUser;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;

final class KeycloakAuthenticatorTest extends TestCase
{
    private function authenticator(MockHttpClient $client): KeycloakAuthenticator
    {
        $urls = $this->createStub(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturn('/');

        return new KeycloakAuthenticator(
            $client,
            $urls,
            'http://keycloak.test:8080',
            'https://sso.example.org/',
            'landing',
            'landing-page',
            'client-secret-test',
            'https://app.example.org/auth/callback',
        );
    }

    private static function jwt(array $claims): string
    {
        $part = static fn (array $data): string => rtrim(strtr(base64_encode(json_encode($data)), '+/', '-_'), '=');

        return $part(['alg' => 'none']).'.'.$part($claims).'.sig';
    }

    /**
     * Startet den Login und liefert einen Callback-Request mit passendem State.
     */
    private function callbackRequest(KeycloakAuthenticator $authenticator, ?string $state = null, string $code = 'code-1'): Request
    {
        $session = new Session(new MockArraySessionStorage());
        $start = new Request();
        $start->setSession($session);
        $location = $authenticator->start($start)->headers->get('Location');
        parse_str((string) parse_url((string) $location, \PHP_URL_QUERY), $query);

        $request = new Request(['code' => $code, 'state' => $state ?? $query['state']]);
        $request->attributes->set('_route', 'app_auth_callback');
        $request->setSession($session);

        return $request;
    }

    public function testSupportsOnlyCallbackRoute(): void
    {
        $authenticator = $this->authenticator(new MockHttpClient());
        $callback = new Request();
        $callback->attributes->set('_route', 'app_auth_callback');
        $other = new Request();
        $other->attributes->set('_route', 'app_landing');

        self::assertTrue($authenticator->supports($callback));
        self::assertFalse($authenticator->supports($other));
    }

    public function testStartRedirectsToKeycloakWithState(): void
    {
        $session = new Session(new MockArraySessionStorage());
        $request = new Request();
        $request->setSession($session);

        $location = (string) $this->authenticator(new MockHttpClient())->start($request)->headers->get('Location');
        parse_str((string) parse_url($location, \PHP_URL_QUERY), $query);

        self::assertStringStartsWith('https://sso.example.org/realms/landing/protocol/openid-connect/auth?', $location);
        self::assertSame('landing-page', $query['client_id']);
        self::assertSame('code', $query['response_type']);
        self::assertSame('openid profile email', $query['scope']);
        self::assertSame(32, \strlen($query['state']));
    }

    public function testSuccessfulLoginBuildsUserWithRoles(): void
    {
        $requests = [];
        $client = new MockHttpClient(function (string $method, string $url) use (&$requests) {
            $requests[] = $method.' '.$url;

            return str_ends_with($url, '/token')
                ? new MockResponse(json_encode(['access_token' => 'at', 'id_token' => self::jwt(['sub' => '1'])]))
                : new MockResponse(json_encode([
                    'preferred_username' => 'max',
                    'name' => 'Max Muster',
                    'email' => 'max@company-a.example',
                    'realm_access' => ['roles' => ['dashboard-admin', 'team lead']],
                ]));
        });
        $authenticator = $this->authenticator($client);
        $request = $this->callbackRequest($authenticator);

        $user = $authenticator->authenticate($request)->getUser();

        self::assertInstanceOf(KeycloakUser::class, $user);
        self::assertSame('max', $user->getUserIdentifier());
        self::assertSame('Max Muster', $user->getDisplayName());
        self::assertSame('max@company-a.example', $user->getEmail());
        self::assertEqualsCanonicalizing(['ROLE_USER', 'ROLE_DASHBOARD_ADMIN', 'ROLE_TEAM_LEAD'], $user->getRoles());
        self::assertNotSame('', $request->getSession()->get(KeycloakAuthenticator::SESSION_ID_TOKEN_KEY));
        self::assertSame([
            'POST http://keycloak.test:8080/realms/landing/protocol/openid-connect/token',
            'GET http://keycloak.test:8080/realms/landing/protocol/openid-connect/userinfo',
        ], $requests);
    }

    public function testFallsBackToTokenClaimsWhenUserinfoFails(): void
    {
        $client = new MockHttpClient([
            new MockResponse(json_encode([
                'access_token' => 'at',
                'id_token' => self::jwt(['preferred_username' => 'eva', 'email' => 'eva@company-b.example']),
            ])),
            new MockResponse('', ['http_code' => 500]),
        ]);
        $authenticator = $this->authenticator($client);

        $user = $authenticator->authenticate($this->callbackRequest($authenticator))->getUser();

        self::assertSame('eva', $user->getUserIdentifier());
        self::assertSame('eva@company-b.example', $user->getEmail());
    }

    public function testInvalidStateIsRejected(): void
    {
        $authenticator = $this->authenticator(new MockHttpClient());

        $this->expectException(CustomUserMessageAuthenticationException::class);
        $authenticator->authenticate($this->callbackRequest($authenticator, 'falscher-state'));
    }

    public function testMissingCodeIsRejected(): void
    {
        $authenticator = $this->authenticator(new MockHttpClient());

        $this->expectException(CustomUserMessageAuthenticationException::class);
        $authenticator->authenticate($this->callbackRequest($authenticator, null, ''));
    }

    public function testTokenErrorIsRejected(): void
    {
        $client = new MockHttpClient(new MockResponse(json_encode(['error' => 'invalid_grant']), ['http_code' => 400]));
        $authenticator = $this->authenticator($client);

        $this->expectExceptionMessage('invalid_grant');
        $authenticator->authenticate($this->callbackRequest($authenticator));
    }

    public function testFailureResponseIs401(): void
    {
        $response = $this->authenticator(new MockHttpClient())
            ->onAuthenticationFailure(new Request(), new AuthenticationException('x'));

        self::assertSame(401, $response->getStatusCode());
    }
}
