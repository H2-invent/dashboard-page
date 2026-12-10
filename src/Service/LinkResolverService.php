<?php

namespace App\Service;

use App\Security\KeycloakUser;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Ermittelt die Link-Liste für einen Benutzer.
 *
 * Ablauf:
 *  1. Die erste Gruppe, deren email_pattern (PHP-Regex) auf die E-Mail passt, wird gewählt.
 *  2. Innerhalb dieser Gruppe wird die erste Netzregel (networks[]) gesucht, deren
 *     CIDR-Liste die aktuelle Client-IP enthält. Deren Links werden angezeigt.
 *  3. Passt keine Netzregel (oder ist keine IP bekannt), gelten die Default-Links
 *     der Gruppe (Schlüssel "links"). Fehlen diese, ist die Liste leer.
 *
 * Es wird nie in die nächste E-Mail-Gruppe weitergesprungen.
 */
final class LinkResolverService
{
    /**
     * @var list<array{
     *     email_pattern: string,
     *     links: list<array<string, string>>,
     *     networks: list<array{name: string, cidr: list<string>, links: list<array<string, string>>}>
     * }>
     */
    private readonly array $groups;

    /**
     * @param list<array<string, mixed>> $linkGroups Konfiguration aus app.landing_links
     */
    public function __construct(array $linkGroups)
    {
        $this->groups = self::normalize($linkGroups);
    }

    /**
     * @return list<array<string, string>>
     */
    public function resolveForUser(?UserInterface $user, ?string $clientIp = null): array
    {
        if (!$user instanceof KeycloakUser) {
            return [];
        }

        return $this->resolve($user->getEmail(), $clientIp)['links'];
    }

    /**
     * Liefert neben den Links auch, welche Gruppe und welche Regel gegriffen hat
     * (für Diagnose und den Konsolenbefehl app:links:resolve).
     *
     * @return array{group: ?int, network: ?string, links: list<array<string, string>>}
     */
    public function resolve(string $email, ?string $clientIp): array
    {
        $ip = self::normalizeIp($clientIp);

        foreach ($this->groups as $index => $group) {
            if (1 !== @preg_match($group['email_pattern'], $email)) {
                continue;
            }

            if (null !== $ip) {
                foreach ($group['networks'] as $network) {
                    if (IpUtils::checkIp($ip, $network['cidr'])) {
                        return ['group' => $index, 'network' => $network['name'], 'links' => $network['links']];
                    }
                }
            }

            return ['group' => $index, 'network' => null, 'links' => $group['links']];
        }

        return ['group' => null, 'network' => null, 'links' => []];
    }

    /**
     * Prüft die Konfiguration und liefert eine Liste lesbarer Fehler (leer = in Ordnung).
     *
     * @param list<array<string, mixed>> $linkGroups
     *
     * @return list<string>
     */
    public static function validate(array $linkGroups): array
    {
        try {
            $groups = self::normalize($linkGroups);
        } catch (\InvalidArgumentException $exception) {
            return [$exception->getMessage()];
        }

        $errors = [];
        foreach ($groups as $index => $group) {
            if (false === @preg_match($group['email_pattern'], '')) {
                $errors[] = sprintf('Gruppe %d: email_pattern "%s" ist kein gültiger regulärer Ausdruck.', $index, $group['email_pattern']);
            }
        }

        return $errors;
    }

    /**
     * Prüft, ob ein Eintrag eine gültige IP-Adresse oder ein gültiges CIDR-Netz ist.
     */
    public static function isValidCidr(string $value): bool
    {
        $parts = explode('/', $value, 2);
        $address = $parts[0];

        if (false !== filter_var($address, \FILTER_VALIDATE_IP, \FILTER_FLAG_IPV4)) {
            $maxBits = 32;
        } elseif (false !== filter_var($address, \FILTER_VALIDATE_IP, \FILTER_FLAG_IPV6)) {
            $maxBits = 128;
        } else {
            return false;
        }

        if (!isset($parts[1])) {
            return true;
        }

        if (1 !== preg_match('/^\d{1,3}$/', $parts[1])) {
            return false;
        }

        return (int) $parts[1] <= $maxBits;
    }

    /**
     * IPv4-mapped IPv6 (::ffff:192.0.2.1) auf IPv4 zurückführen, damit IPv4-Netze greifen.
     */
    private static function normalizeIp(?string $ip): ?string
    {
        if (null === $ip || '' === $ip || false === filter_var($ip, \FILTER_VALIDATE_IP)) {
            return null;
        }

        if (1 === preg_match('/^::ffff:(\d{1,3}(?:\.\d{1,3}){3})$/i', $ip, $match)
            && false !== filter_var($match[1], \FILTER_VALIDATE_IP, \FILTER_FLAG_IPV4)) {
            return $match[1];
        }

        return $ip;
    }

    /**
     * @param list<array<string, mixed>> $linkGroups
     *
     * @return list<array{
     *     email_pattern: string,
     *     links: list<array<string, string>>,
     *     networks: list<array{name: string, cidr: list<string>, links: list<array<string, string>>}>
     * }>
     */
    private static function normalize(array $linkGroups): array
    {
        $groups = [];

        foreach (array_values($linkGroups) as $groupIndex => $group) {
            if (!\is_array($group)) {
                throw new \InvalidArgumentException(sprintf('app.landing_links[%d] muss ein Objekt sein.', $groupIndex));
            }

            $pattern = $group['email_pattern'] ?? '';
            if (!\is_string($pattern) || '' === $pattern) {
                continue;
            }

            $networks = [];
            foreach (array_values($group['networks'] ?? []) as $networkIndex => $network) {
                $where = sprintf('app.landing_links[%d].networks[%d]', $groupIndex, $networkIndex);

                if (!\is_array($network)) {
                    throw new \InvalidArgumentException(sprintf('%s muss ein Objekt sein.', $where));
                }

                $cidrs = $network['cidr'] ?? [];
                $cidrs = \is_string($cidrs) ? [$cidrs] : $cidrs;
                if (!\is_array($cidrs) || [] === $cidrs) {
                    throw new \InvalidArgumentException(sprintf('%s: "cidr" fehlt oder ist leer.', $where));
                }

                $cleanCidrs = [];
                foreach ($cidrs as $cidr) {
                    $cidr = \is_string($cidr) ? trim($cidr) : '';
                    if (!self::isValidCidr($cidr)) {
                        throw new \InvalidArgumentException(sprintf('%s: "%s" ist keine gültige IP-Adresse oder CIDR-Angabe.', $where, $cidr));
                    }
                    $cleanCidrs[] = $cidr;
                }

                $networks[] = [
                    'name' => \is_string($network['name'] ?? null) ? $network['name'] : implode(', ', $cleanCidrs),
                    'cidr' => $cleanCidrs,
                    'links' => self::links($network['links'] ?? [], $where),
                ];
            }

            $groups[] = [
                'email_pattern' => $pattern,
                'links' => self::links($group['links'] ?? [], sprintf('app.landing_links[%d]', $groupIndex)),
                'networks' => $networks,
            ];
        }

        return $groups;
    }

    /**
     * @return list<array<string, string>>
     */
    private static function links(mixed $links, string $where): array
    {
        if (null === $links) {
            return [];
        }

        if (!\is_array($links)) {
            throw new \InvalidArgumentException(sprintf('%s: "links" muss eine Liste sein.', $where));
        }

        return array_values($links);
    }
}
