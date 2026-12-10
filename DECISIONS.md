# DECISIONS.md – Entscheidungen (dashboard-page)

Neueste oben. Format: Kontext, Entscheidung, Folgen. Status: entschieden | vorgeschlagen (wartet auf Andreas) | ersetzt.
Abweichungen von llm-wiki `entwicklungsvorgaben/` stehen in der Tabelle am Ende.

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
| O-1 | `composer.lock` einchecken | Ja, laut `entwicklungsvorgaben` Pflicht. Bisher nicht im Repo, Builds sind damit nicht reproduzierbar. |
| O-2 | Actions in `prod.yml` auf Commit-SHA pinnen | Ja (checkout, semantic-version, release-action, docker/*). In diesem PR nur für die neuen Schritte umgesetzt. |
| O-3 | Issues im Repo aktivieren | Ja, für den Issue-first-Ablauf aus dem llm-wiki. |
| O-4 | CODEOWNERS anlegen | Ja, alle Pfade bei Andreas. |
| O-5 | Tailwind per CDN | Durch gebautes CSS ersetzen (keine Laufzeitabhängigkeit, CSP möglich). |

## Abweichungen von entwicklungsvorgaben/

| Thema | Vorgabe | Stand / Entscheidung |
|---|---|---|
| Lockfile | Lockfiles immer einchecken | noch nicht eingecheckt (O-1) |
| Actions-Pinning | volle Commit-SHA | `prod.yml` noch mit Tags (O-2) |
| Issue-first | Issue vor Umsetzung | Issues im Repo deaktiviert; Bezug über llm-wiki to-dos.md (O-3) |
| CODEOWNERS | Pflicht | fehlt (O-4) |
| Security-Workflow (CodeQL), Gitleaks | Pflicht | fehlt; als To-do im llm-wiki |
