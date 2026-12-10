# AGENTS.md – Arbeitsregeln für KI-Assistenten (dashboard-page)

Gilt für jede KI, die in diesem Repo Code schreibt oder ändert. Grundlage: llm-wiki `asdlfkjiueriuz32874/llm-wiki`, Thema `entwicklungsvorgaben/` und `anwendungen/dashboard-page/`. Entscheidungen und Abweichungen stehen in [`DECISIONS.md`](DECISIONS.md).

## 1. Zweck und Stack

- Landingpage/Link-Hub nach Keycloak-Login (OIDC, Authorization Code). Kacheln je Benutzer nach E-Mail-Gruppe und Client-IP (CIDR), konfiguriert in `config/packages/app_links.yaml`.
- PHP ≥ 8.3 (Image: PHP 8.4, `serversideup/php:8.4-fpm-apache`), Symfony 7.4 (Framework, Security, Twig, HttpClient), Tailwind 3 lokal gebaut (npm, Node 22).
- Kein Datenbank-Layer, kein OAuth-Bundle: Login in `src/Security/KeycloakAuthenticator.php` (eigene Implementierung).
- Deploy: Push auf `main` → `prod.yml` (Tests → semantische Version + Release → Docker-Image (mehrstufig: Node baut CSS, dann PHP-Image) `reg.h2-invent.com/dashboard-page/symfony:<version>` und `:latest`).

## 2. Aufbau

```
config/packages/app_links.yaml   Header + Link-Gruppen (E-Mail → Netze → Default)
config/packages/framework.yaml   u. a. trusted_proxies (TRUSTED_PROXIES)
src/Security/                    Keycloak-Authenticator, User, UserProvider
src/Service/LinkResolverService  Auswahl der Links (E-Mail, IP/CIDR, Default) + Konfig-Prüfung
src/Command/LinksResolveCommand  app:links:resolve [email] [ip]
src/Controller/                  Landing (/), Login, Logout, Callback
templates/                       Twig
assets/styles/app.css            Tailwind-Eingabe; tailwind.config.js; Ausgabe public/build/ (nicht im Repo)
tests/                           PHPUnit (Unit + WebTestCase)
.github/workflows/               ci.yml (Lint/Tests), prod.yml (Release + Image)
```

## 3. Arbeitsablauf

1. Projektstand lesen (diese Datei, `DECISIONS.md`, README, betroffener Code), Plan schriftlich darlegen, dann umsetzen.
2. Änderungen nur auf einem Branch mit Pull Request. Die KI merged nie und gibt sich nie selbst frei. Issues sind im Repo deaktiviert; Bezug im PR auf den To-do-Eintrag in llm-wiki `anwendungen/dashboard-page/to-dos.md`.
3. Der PR nennt: Nutzerfall, betroffene Daten, Vertrauensgrenze, sicheren Fehlerzustand, neue Abhängigkeiten (Paket, Version, Lizenz, Grund), ausgeführte Befehle mit Ergebnis, offene Risiken.
4. Vor der Implementierung mindestens einen Negativfall als Test formulieren.
5. Nach Merge: Stand im llm-wiki nachziehen (`anwendungen/dashboard-page/`, Chat-Eintrag).

## 4. Befehle

```bash
COMPOSER_ALLOW_SUPERUSER=1 composer install   # als root nötig, sonst fehlt vendor/autoload_runtime.php
npm ci && npm run build                        # CSS; vor PHPUnit, sonst wird TailwindBuildTest übersprungen
vendor/bin/phpunit
APP_ENV=test php bin/console lint:yaml config --parse-tags
APP_ENV=test php bin/console lint:twig templates
APP_ENV=test php bin/console lint:container
php bin/console app:links:resolve [email] [ip]
docker compose up --build                     # braucht .env.local
```

Vor jedem PR: PHPUnit und alle Lints grün.

## 5. Sicherheit (verbindlich)

- Vertrauensgrenzen: Browser ↔ App, App ↔ Keycloak, Reverse-Proxy ↔ App.
- OIDC-State immer prüfen; Tokens und Client-Secret nie loggen, ausgeben oder in Tests/Fixtures echt verwenden.
- Client-IP nur über `Request::getClientIp()`. `X-Forwarded-*` wird ausschließlich von `TRUSTED_PROXIES` übernommen; nie direkt Header lesen.
- Die IP-Auswahl steuert nur, **welche Links angezeigt werden**. Sie ist keine Zugriffskontrolle; die Zielsysteme schützen sich selbst.
- Konfigurationsfehler (ungültige CIDR) führen zu einem Fehler, nicht zu stillem Ignorieren.
- Tests nur mit synthetischen Daten: Domains `*.example`, `example.com/.org`, IPs aus Dokumentationsnetzen (192.0.2.0/24, 198.51.100.0/24, 203.0.113.0/24, 2001:db8::/32).
- Keine Secrets ins Repo. `.env` enthält nur Demo-Werte; echte Werte in `.env.local` bzw. Umgebung.

## 6. Abhängigkeiten und CI

- Jede neue Abhängigkeit im PR begründen. Bevorzugt Symfony-Komponenten 7.4.*.
- Lockfiles `composer.lock` und `package-lock.json` sind eingecheckt und werden mit `composer.json`/`package.json` zusammen geändert; CI prüft das (`composer validate --strict`, `npm ci`).
- Dev-Abhängigkeiten gehören nicht ins Image (`composer install --no-dev` im Dockerfile; Node nur in der Build-Stufe).
- Keine Skripte oder Stylesheets von Fremd-Servern (CDN); sie werden mit dem Image ausgeliefert. Bilder/Logos aus `app_links.yaml` sind davon ausgenommen.
- Alle Actions an volle Commit-SHA binden mit Versionskommentar (auch bei Updates); `permissions: contents: read` als Default; `persist-credentials: false`.
- Prüfungen nie abschalten oder abschwächen, um CI grün zu bekommen; Ursache beheben.
- Änderungen an `.github/`, `AGENTS.md`, `DECISIONS.md` und `src/Security/` nur mit ausdrücklicher Freigabe von Andreas.

## 7. Konventionen

- Oberfläche, Doku, PRs und Kommentare: Deutsch. Bezeichner: Englisch.
- Datum JJJJ-MM-TT.
- Konfiguration bleibt abwärtskompatibel; Formatänderungen an `app_links.yaml` in README und `DECISIONS.md` dokumentieren und mit Test für das alte Format absichern.
- Design: Vorbild h2-invent.com, meetling.de, unsere-schulkindbetreuung.de.
