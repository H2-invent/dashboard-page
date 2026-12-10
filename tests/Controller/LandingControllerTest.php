<?php

namespace App\Tests\Controller;

use App\Security\KeycloakUser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * Funktionstests gegen die ausgelieferte config/packages/app_links.yaml.
 */
final class LandingControllerTest extends WebTestCase
{
    protected function tearDown(): void
    {
        parent::tearDown();
        // Trusted-Proxy-Einstellungen sind statisch und dürfen nicht in andere Tests durchsickern.
        Request::setTrustedProxies([], -1);
    }

    public function testAnonymousIsRedirectedToKeycloak(): void
    {
        $client = self::createClient();
        $client->request('GET', '/');

        self::assertResponseRedirects();
        self::assertStringContainsString('/protocol/openid-connect/auth?', (string) $client->getResponse()->headers->get('Location'));
    }

    public static function linkCases(): iterable
    {
        yield 'Kunde A im Büronetz' => ['max@company-a.com', '192.0.2.10', 'Kunde A – Intranet (intern)', 'Kunde A – Helpdesk'];
        yield 'Kunde A Einzel-IP' => ['max@company-a.com', '198.51.100.17', 'Kunde A – Druckerportal', 'Kunde A – Helpdesk'];
        yield 'Kunde A IPv6' => ['max@company-a.com', '2001:db8:a:1::5', 'Kunde A – Intranet (intern)', 'Kunde A – Helpdesk'];
        yield 'Kunde A außerhalb -> Default' => ['max@company-a.com', '203.0.113.9', 'Kunde A – Helpdesk', 'Kunde A – Druckerportal'];
        yield 'Kunde B (nur E-Mail, wie bisher)' => ['eva@company-b.de', '192.0.2.10', 'Kunde B – Portal', 'Kunde A – Intranet'];
        yield 'Catch-All' => ['x@other.example', '192.0.2.10', 'Symfony Dokumentation', 'Kunde A'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('linkCases')]
    public function testLinksByEmailAndIp(string $email, string $ip, string $expected, string $notExpected): void
    {
        $client = self::createClient([], ['REMOTE_ADDR' => $ip]);
        $client->loginUser(new KeycloakUser('max', 'Max Muster', $email));
        $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', $expected);
        self::assertStringNotContainsString($notExpected, (string) $client->getResponse()->getContent());
        self::assertSelectorTextContains('body', 'Max Muster');
    }

    public function testForwardedForIsIgnoredWithoutTrustedProxy(): void
    {
        $client = self::createClient([], ['REMOTE_ADDR' => '203.0.113.9', 'HTTP_X_FORWARDED_FOR' => '192.0.2.10']);
        $client->loginUser(new KeycloakUser('max', 'Max', 'max@company-a.com'));
        $client->request('GET', '/');

        self::assertStringNotContainsString('Kunde A – Intranet (intern)', (string) $client->getResponse()->getContent());
    }

    public function testForwardedForIsUsedFromTrustedProxy(): void
    {
        $client = self::createClient([], ['REMOTE_ADDR' => '10.0.0.2', 'HTTP_X_FORWARDED_FOR' => '192.0.2.10']);
        Request::setTrustedProxies(['10.0.0.0/8'], Request::HEADER_X_FORWARDED_FOR);
        $client->loginUser(new KeycloakUser('max', 'Max', 'max@company-a.com'));
        $client->request('GET', '/');

        self::assertSelectorTextContains('body', 'Kunde A – Intranet (intern)');
    }

    public function testLayoutUsesLocalCssWithoutCdn(): void
    {
        $client = self::createClient();
        $client->loginUser(new KeycloakUser('max', 'Max', 'max@company-a.com'));
        $crawler = $client->request('GET', '/');

        self::assertCount(1, $crawler->filter('link[rel="stylesheet"][href="/build/app.css"]'));
        self::assertStringNotContainsString('cdn.tailwindcss.com', (string) $client->getResponse()->getContent());
        self::assertCount(0, $crawler->filter('script[src^="http"]'));
    }

    public function testLogoutRedirectsToKeycloakLogout(): void
    {
        $client = self::createClient();
        $client->loginUser(new KeycloakUser('max', 'Max', 'max@company-a.com'));
        $client->request('GET', '/logout');

        $location = (string) $client->getResponse()->headers->get('Location');
        self::assertResponseRedirects();
        self::assertStringContainsString('/realms/landing/protocol/openid-connect/logout?', $location);
        self::assertStringContainsString('post_logout_redirect_uri='.rawurlencode('http://localhost:8080/login'), $location);
    }
}
