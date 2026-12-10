<?php

namespace App\Tests\Service;

use App\Security\KeycloakUser;
use App\Service\LinkResolverService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LinkResolverServiceTest extends TestCase
{
    private function config(): array
    {
        return [
            [
                'email_pattern' => '/@company-a\.example$/i',
                'networks' => [
                    ['name' => 'Büro', 'cidr' => ['192.0.2.0/24', '198.51.100.7'], 'links' => [['text' => 'A-Büro', 'url' => 'https://a.example/buero']]],
                    ['name' => 'VPN v6', 'cidr' => '2001:db8:10::/48', 'links' => [['text' => 'A-VPN', 'url' => 'https://a.example/vpn']]],
                    ['name' => 'Alles', 'cidr' => ['192.0.0.0/8'], 'links' => [['text' => 'A-Breit', 'url' => 'https://a.example/breit']]],
                ],
                'links' => [['text' => 'A-Default', 'url' => 'https://a.example/']],
            ],
            [
                'email_pattern' => '/@company-b\.example$/i',
                'networks' => [
                    ['cidr' => ['203.0.113.0/24'], 'links' => [['text' => 'B-Netz', 'url' => 'https://b.example/netz']]],
                ],
                // kein Default
            ],
            [
                'email_pattern' => '/.+/',
                'links' => [['text' => 'Catch-All', 'url' => 'https://example.org/']],
            ],
        ];
    }

    private function texts(string $email, ?string $ip): array
    {
        $result = (new LinkResolverService($this->config()))->resolve($email, $ip);

        return array_column($result['links'], 'text');
    }

    public static function cases(): iterable
    {
        yield 'Subnetz /24 passt' => ['max@company-a.example', '192.0.2.55', ['A-Büro']];
        yield 'Einzel-IP ohne Maske passt' => ['max@company-a.example', '198.51.100.7', ['A-Büro']];
        yield 'Einzel-IP Nachbar passt nicht, breite Regel greift' => ['max@company-a.example', '198.51.100.8', ['A-Default']];
        yield 'Reihenfolge: erste passende Regel gewinnt' => ['max@company-a.example', '192.0.2.1', ['A-Büro']];
        yield 'zweite Regel, wenn erste nicht passt' => ['max@company-a.example', '192.168.1.1', ['A-Breit']];
        yield 'IPv6-Subnetz' => ['max@company-a.example', '2001:db8:10:ffff::1', ['A-VPN']];
        yield 'IPv6 außerhalb -> Default' => ['max@company-a.example', '2001:db8:11::1', ['A-Default']];
        yield 'IPv4-mapped IPv6' => ['max@company-a.example', '::ffff:192.0.2.9', ['A-Büro']];
        yield 'keine IP -> Default' => ['max@company-a.example', null, ['A-Default']];
        yield 'ungültige IP -> Default' => ['max@company-a.example', '999.1.1.1', ['A-Default']];
        yield 'fremde IP -> Default' => ['max@company-a.example', '8.8.8.8', ['A-Default']];
        yield 'Gruppe ohne Default, Netz passt' => ['eva@company-b.example', '203.0.113.4', ['B-Netz']];
        yield 'Gruppe ohne Default, Netz passt nicht -> leer, kein Weiterspringen' => ['eva@company-b.example', '192.0.2.1', []];
        yield 'Catch-All' => ['x@other.example', '192.0.2.1', ['Catch-All']];
    }

    #[DataProvider('cases')]
    public function testResolve(string $email, ?string $ip, array $expected): void
    {
        self::assertSame($expected, $this->texts($email, $ip));
    }

    public function testBackwardCompatibleWithoutNetworks(): void
    {
        $service = new LinkResolverService([
            ['email_pattern' => '/@a\.example$/', 'links' => [['text' => 'Alt', 'url' => 'https://a.example']]],
        ]);
        $user = new KeycloakUser('max', 'Max', 'max@a.example');

        self::assertSame('Alt', $service->resolveForUser($user)[0]['text']);
        self::assertSame('Alt', $service->resolveForUser($user, '192.0.2.1')[0]['text']);
        self::assertSame([], $service->resolveForUser(null, '192.0.2.1'));
    }

    public static function invalidCidrs(): iterable
    {
        yield ['192.0.2.0/33'];
        yield ['2001:db8::/129'];
        yield ['192.0.2.0/'];
        yield ['192.0.2.0/-1'];
        yield ['192.0.2.300'];
        yield ['localhost'];
        yield [''];
    }

    #[DataProvider('invalidCidrs')]
    public function testInvalidCidrIsRejected(string $cidr): void
    {
        $config = [['email_pattern' => '/.+/', 'networks' => [['cidr' => [$cidr], 'links' => []]]]];

        self::assertNotSame([], LinkResolverService::validate($config));
        $this->expectException(\InvalidArgumentException::class);
        new LinkResolverService($config);
    }

    public function testMissingCidrIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new LinkResolverService([['email_pattern' => '/.+/', 'networks' => [['links' => []]]]]);
    }

    public function testInvalidRegexIsReported(): void
    {
        self::assertNotSame([], LinkResolverService::validate([['email_pattern' => '/(/', 'links' => []]]));
    }

    public function testShippedConfigIsValid(): void
    {
        $yaml = \Symfony\Component\Yaml\Yaml::parseFile(\dirname(__DIR__, 2).'/config/packages/app_links.yaml');

        self::assertSame([], LinkResolverService::validate($yaml['parameters']['app.landing_links']));
    }
}
