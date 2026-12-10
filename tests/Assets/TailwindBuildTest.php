<?php

namespace App\Tests\Assets;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Prüft das gebaute CSS (npm run build). Die CI baut es vor den Tests;
 * lokal wird der Test übersprungen, wenn public/build/app.css fehlt.
 */
final class TailwindBuildTest extends TestCase
{
    private static function css(): string
    {
        $file = \dirname(__DIR__, 2).'/public/build/app.css';
        if (!is_file($file)) {
            self::markTestSkipped('public/build/app.css fehlt – zuerst "npm run build" ausführen.');
        }

        return (string) file_get_contents($file);
    }

    private static function selector(string $class): string
    {
        return '.'.preg_replace('/([:\/\[\]\.()])/', '\\\\$1', $class);
    }

    /**
     * Kachel-Farben stehen nur in der Konfiguration; fehlen sie im CSS, sind die Kacheln ohne Farbbalken.
     */
    public function testAllColorClassesFromLinkConfigAreBuilt(): void
    {
        $css = self::css();
        $config = Yaml::parseFile(\dirname(__DIR__, 2).'/config/packages/app_links.yaml');

        $classes = [];
        foreach ($config['parameters']['app.landing_links'] as $group) {
            $lists = [$group['links'] ?? []];
            foreach ($group['networks'] ?? [] as $network) {
                $lists[] = $network['links'] ?? [];
            }
            foreach ($lists as $links) {
                foreach ($links as $link) {
                    foreach (preg_split('/\s+/', trim((string) ($link['color'] ?? ''))) as $class) {
                        if ('' !== $class) {
                            $classes[$class] = true;
                        }
                    }
                }
            }
        }

        self::assertNotSame([], $classes);
        foreach (array_keys($classes) as $class) {
            self::assertStringContainsString(self::selector($class), $css, sprintf('Klasse "%s" fehlt im CSS.', $class));
        }
    }

    public function testTemplateClassesAreBuilt(): void
    {
        $css = self::css();

        foreach (['min-h-screen', 'bg-slate-50', 'rounded-[2rem]', 'xl:grid-cols-3', 'hover:bg-slate-50', 'bg-gradient-to-r'] as $class) {
            self::assertStringContainsString(self::selector($class), $css, sprintf('Klasse "%s" fehlt im CSS.', $class));
        }
        self::assertStringContainsString('Inter', $css);
    }
}
