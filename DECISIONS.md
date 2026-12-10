# DECISIONS.md – Entscheidungen (dashboard-page)

Neueste oben. Format: Kontext, Entscheidung, Folgen. Status: entschieden | vorgeschlagen (wartet auf Andreas) | ersetzt.
Abweichungen von llm-wiki `entwicklungsvorgaben/` stehen in der Tabelle am Ende.

## 2026-12-10 – D-009: Tailwind lokal bauen statt CDN
- Status: entschieden (Auftrag Andreas, 2026-12-10; vorher O-5)
- Kontext: `cdn.tailwindcss.com` (Play-CDN, nicht für Produktion gedacht) wurde zur Laufzeit im Browser geladen und erzeugte das CSS per JavaScript.
- Entscheidung: Tailwind 3.4 (gleiche Hauptversion wie das CDN) als npm-Dev-Abhängigkeit; `tailwind.config.js` scannt `templates/`, `src/` und `config/packages/app_links.yaml` (Kachel-Farben). Ausgabe `public/build/app.css`, nicht im Repo. Dockerfile mehrstufig: `node:22-alpine` baut das CSS, das PHP-Image übernimmt nur `public/build/`. CI baut das CSS und prüft per Test, dass alle Farben aus `app_links.yaml` enthalten sind.
- Folgen: Kein Fremd-JavaScript mehr; CSP möglich. Neue Farben in `app_links.yaml` brauchen einen neuen Image-Build (war wegen `COPY .` ohnehin so). Lokal ohne Docker: `npm ci && npm run build`.

## 2026-12-10 – D-008: Actions auf Commit-SHA gepinnt, minimale Rechte in prod.yml
- Status: entschieden (Auftrag Andreas, 2026-12-10; vorher O-2)
- Entscheidung: Alle Actions in `ci.yml` und `prod.yml` mit voller Commit-SHA und Versionskommentar, innerhalb der bisherigen Hauptversionen (checkout v4.3.1, semantic-version v5.0.2, release-action v1.21.0, login-action v3.7.0, build-push-action v6.19.2, setup-php 2.40.0, setup-node v4.4.0). `prod.yml`: Default `contents: read`, nur der Release-Job `contents: write`; `persist-credentials: false`; Release explizit auf `github.sha`; keine parallelen Release-Läufe (`concurrency`).
- Folgen: Updates der Actions bewusst per PR (SHA + Kommentar ändern). Job „docker_image“ heißt jetzt „Build and push Docker image“ (vorher doppelter Name).

## 2026-12-10 – D-007: Lockfiles einchecken
- Status: entschieden (Auftrag Andreas, 2026-12-10; vorher O-1)
- Entscheidung: `composer.lock` und `package-lock.json` liegen im Repo. CI prüft `composer validate --strict` (Lock passt zu composer.json) und installiert per `npm ci`.
- Folgen: Builds sind reproduzierbar; Abhängigkeits-Updates kommen als eigener PR (`composer update`, `npm update`) mit grüner CI.

## 2026-12-10 – D-006: Tests und CI als Voraussetzung für Releases
- Status: entschieden (Auftrag Andreas, 2026-12-10)
- Kontext: Bisher gab es keine Tests; jeder Push auf `main` erzeugte direkt Release und Image.
- Entscheidung: PHPUnit 11 + Symfony WebTestCase. `ci.yml` (Push außer main, PR, manuell, `workflow_call`) prüft composer validate/audit, YAML/Twig/Container-Lint, `app:links:resolve` und PHPUnit auf PHP 8.3 und 8.4. `prod.yml` ruft `ci.yml` auf; Release und Image erst nach grünen Tests.
- Folgen: Dev-Abhängigkeiten `phpunit/phpunit`, `symfony/browser-kit`, `symfony/css-selector`; Dockerfile installiert mit `--no-dev`.

## 2026-12-10 – D-005: Client-IP nur über TRUSTED_PROXIES
- Status: entschieden
- Kontext: Hinter einem Reverse-Proxy ist `REMOTE_ADDR` die Proxy-IP. `X-Forwarded-For` kann jeder Client setzen.
- Entscheidung: `framework.trusted_proxies: '%env(TRUSTED_PROXIES)%'` mit `x-forwarded-for/-proto/-port/-host`. Leer = keinem Proxy vertrauen.
- Folgen: Im Betrieb hinter Proxy/Ingress muss `TRUSTED_PROXIES` gesetzt werden, sonst greift für alle nur der Default. Bisher wurden keine Forwarded-Header ausgewertet; mit gesetzter Variable gilt das jetzt auch für Schema/Host (z. B. https-Erkennung).

## 2026-12-10 – D-004: IP-Auswahl ist Anzeige-Logik, keine Zugriffskontrolle
- Status: entschieden
- Entscheidung: Die IP bestimmt nur die angezeigten Kacheln. Interne Ziele müssen sich selbst schützen.
- Folgen: Kein Schutz gegen Benutzer, die Ziel-URLs kennen; bewusst so.

## 2026-12-10 – D-003: Ablauf E-Mail → Netz → Default, ohne Weiterspringen
- Status: entschieden (Vorgabe Andreas: „Login → Check der E-Mail-Domain → Check der IP-Adresse; immer eine Default-Option möglich“)
- Entscheidung:
  1. Erste Gruppe, deren `email_pattern` passt.
  2. Darin erste Regel unter `networks`, deren `cidr` (Einzel-IP oder Subnetz, IPv4/IPv6, String oder Liste) die Client-IP enthält.
  3. Sonst `links` der Gruppe (Default). Fehlt dieser, ist die Liste leer. Kein Sprung in die nächste E-Mail-Gruppe.
  - Die IP wird bei jedem Seitenaufruf neu geprüft, nicht nur beim Login.
  - `::ffff:a.b.c.d` wird als IPv4 behandelt.
  - Ungültige CIDR-Angaben werfen beim Aufbau des Services einen Fehler.
- Folgen: Bestehende Konfigurationen ohne `networks` verhalten sich unverändert. Implementierung in `LinkResolverService` mit `Symfony\Component\HttpFoundation\IpUtils::checkIp`.

## 2026-12-10 – D-002: Konsolenbefehl app:links:resolve
- Status: entschieden
- Entscheidung: `php bin/console app:links:resolve [email] [ip]` prüft die Konfiguration und zeigt Gruppe, Netzregel und Links. Läuft auch in der CI.

## Bestand (vor 2026-12-10) – D-001: Eigener Keycloak-Authenticator
- Status: entschieden (vorgefunden)
- Entscheidung: OIDC Authorization Code Flow ohne externes OAuth-Bundle, Benutzer nur in der Session (kein Datenbank-Layer). Rollen aus `realm_access.roles` → `ROLE_<NAME>`. Userinfo-Fehler fallen auf Claims aus ID-/Access-Token zurück.

## Offene Entscheidungen (vorgeschlagen, warten auf Andreas)

| Nr. | Thema | Vorschlag |
|---|---|---|
| O-3 | Issues im Repo aktivieren | Ja, für den Issue-first-Ablauf aus dem llm-wiki. |
| O-4 | CODEOWNERS anlegen | Ja, alle Pfade bei Andreas. |

## Abweichungen von entwicklungsvorgaben/

| Thema | Vorgabe | Stand / Entscheidung |
|---|---|---|
| Issue-first | Issue vor Umsetzung | Issues im Repo deaktiviert; Bezug über llm-wiki to-dos.md (O-3) |
| CODEOWNERS | Pflicht | fehlt (O-4) |
| Security-Workflow (CodeQL), Gitleaks | Pflicht | fehlt; als To-do im llm-wiki |
