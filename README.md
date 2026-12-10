# Bühl Landingpage

Mit Updated PHP base Image

Eine kleine Symfony-Anwendung, die nach erfolgreicher Keycloak-Anmeldung eine helle, moderne Landingpage mit konfigurierbaren Link-Karten anzeigt.

## Funktionsumfang

- **Pflegbare Landingpage-Links** über `config/packages/app_links.yaml`
- **Konfigurierbarer Header** für Organisationslogo, Logo-Link, Badge, Titel und Beschreibung
- **Kleine Website-Logos pro Kachel** über eine Bild-URL in der Konfiguration
- **Keycloak/OpenID-Connect Login** vor der Startseite
- **Keycloak-Logout** inklusive Abmeldung aus der Keycloak-Session
- **Twig + TailwindCSS** für ein modernes, freundliches UI (lokal gebaut, kein CDN)
- **Docker Compose** startet App und Keycloak gemeinsam

## Schnellstart

```bash
docker compose up --build
```

Der PHP-Container installiert beim ersten Start automatisch die Composer-Abhängigkeiten und leert anschließend den Symfony-Cache.

Danach sind die Dienste erreichbar unter:

- Landingpage: <http://localhost:8080>
- Keycloak: <http://localhost:8081>

### Demo-Login

- Benutzername: `demo`
- Passwort: `demo`
- Keycloak Admin: `admin` / `admin`

## Landingpage konfigurieren

Die Texte im oberen Bereich, das Organisationslogo und die Link-Karten werden in `config/packages/app_links.yaml` gepflegt:

```yaml
parameters:
    app.landing_header:
        logo: 'https://www.google.com/s2/favicons?sz=128&domain_url=https://example.org'
        logo_alt: 'Organisationslogo'
        logo_href: 'https://example.org'
        badge: 'Geschützt via Keycloak SSO'
        title: 'Willkommen auf deinem persönlichen Link-Hub.'
        description: 'Alle Karten werden zentral aus einer Symfony-Konfigurationsdatei geladen.'

    app.landing_links:
        - text: 'Symfony Dokumentation'
          url: 'https://symfony.com/doc'
          color: 'from-sky-500 to-cyan-500'
          image: 'https://www.google.com/s2/favicons?sz=64&domain_url=https://symfony.com'
```

### Organisationslogo im Header

Für das Logo deiner Organisation im oberen Bereich setzt du einfach in `app.landing_header.logo` eine Bild-URL oder einen lokalen Asset-Pfad. Über `logo_href` machst du das Logo klickbar, zum Beispiel auf die Hauptseite oder das Organisationsportal.

Beispiele:

- Externe Bild-URL: `https://example.com/logo.png`
- Lokale Datei: `/images/organisation-logo.svg`
- Klick-Ziel: `https://example.org`
- Favicon-artiges Logo: `https://www.google.com/s2/favicons?sz=128&domain_url=https://example.org`

Über `logo_alt` kannst du den sichtbaren Alternativtext im Header anpassen.

### Bild-Logos pro Kachel

Jede Kachel kann mit einem kleinen Website-Logo versehen werden. Dafür gibst du einfach eine Bild-URL in `image:` an.

Beispiele:

- Favicon über Google S2: `https://www.google.com/s2/favicons?sz=64&domain_url=https://example.com`
- Eigenes Logo: `https://example.com/logo.png`
- Lokale Datei im Projekt: `/images/logo.svg`

Falls du aus Kompatibilitätsgründen noch `icon:` statt `image:` verwendest, wird der bisherige Icon-Fallback weiterhin unterstützt.

## Links nach E-Mail und IP-Adresse

Welche Kacheln ein Benutzer sieht, wird bei jedem Aufruf der Startseite in drei Schritten bestimmt:

1. **Login** über Keycloak/OIDC.
2. **E-Mail:** Die erste Gruppe in `app.landing_links`, deren `email_pattern` (PHP-Regex) passt, wird gewählt.
3. **IP-Adresse:** Innerhalb dieser Gruppe gewinnt die erste Regel unter `networks`, deren `cidr` die aktuelle Client-IP enthält. Passt keine Regel, gelten die `links` der Gruppe als **Default**.

```yaml
app.landing_links:
    - email_pattern: '/@company-a\.com$/i'
      networks:
          - name: 'Büro Kunde A'          # optional, nur zur Anzeige/Diagnose
            cidr:                         # String oder Liste
                - '192.0.2.0/24'          # Subnetz
                - '198.51.100.17'         # Einzel-IP (= /32 bzw. /128)
                - '2001:db8:a::/48'       # IPv6
            links:
                - { text: 'Intranet (intern)', url: 'https://intranet.company-a.com', color: 'from-sky-500 to-cyan-500' }
      links:                              # Default außerhalb der Netze
          - { text: 'Helpdesk', url: 'https://helpdesk.company-a.com', color: 'from-violet-500 to-fuchsia-500' }
```

Regeln:

- Reihenfolge zählt: spezifische Netze vor breiten Netzen, spezifische E-Mail-Muster vor dem Catch-All.
- Fehlt `links` in einer Gruppe und passt kein Netz, bleibt die Seite leer. Es wird **nicht** in die nächste Gruppe weitergesprungen.
- Gruppen ohne `networks` verhalten sich wie bisher.
- Ungültige IP-/CIDR-Angaben führen zu einem Fehler beim Aufruf, statt still ignoriert zu werden.

Prüfen und Simulieren:

```bash
php bin/console app:links:resolve                              # nur Konfiguration prüfen
php bin/console app:links:resolve max@company-a.com 192.0.2.5  # welche Links bekommt diese Kombination?
```

### Betrieb hinter einem Reverse-Proxy

Die Client-IP stammt aus `REMOTE_ADDR`. Läuft die App hinter einem Reverse-Proxy oder Ingress, muss dessen Adresse in `TRUSTED_PROXIES` stehen (kommagetrennt, IP oder CIDR, z. B. `10.0.0.0/8` oder `PRIVATE_SUBNETS`). Nur dann wird `X-Forwarded-For` ausgewertet. Ohne diese Einstellung sieht die App die IP des Proxys, und alle Benutzer landen im Default. Einen Proxy nur dann eintragen, wenn er `X-Forwarded-For` selbst setzt bzw. überschreibt, sonst kann ein Client seine IP vortäuschen.

## Tests

```bash
composer install
vendor/bin/phpunit
```

Für `TailwindBuildTest` vorher `npm run build` ausführen, sonst wird er übersprungen. Die Tests decken die Link-Auswahl (E-Mail, IPv4/IPv6, Einzel-IP, Subnetz, Default, ungültige Angaben), den Keycloak-Login (gemockter HTTP-Client), Logout, UserProvider und die Startseite ab. GitHub Actions: `.github/workflows/ci.yml` läuft bei Push und Pull Request. `prod.yml` baut Release und Image nur, wenn die Tests grün sind.

## Wichtige Umgebungsvariablen

Die Keycloak-Verbindung ist in `.env` vorbelegt und passt zu `docker-compose.yml`:

- `APP_URL`
- `TRUSTED_PROXIES` (optional, Reverse-Proxy; siehe oben)
- `KEYCLOAK_SERVER_URL`
- `KEYCLOAK_PUBLIC_URL`
- `KEYCLOAK_REALM`
- `KEYCLOAK_CLIENT_ID`
- `KEYCLOAK_CLIENT_SECRET`
- `KEYCLOAK_REDIRECT_URI`

## Lokale Entwicklung ohne Docker

Sobald Composer-Abhängigkeiten installiert sind, kann die App auch lokal gestartet werden:

```bash
composer install
npm ci && npm run build        # CSS nach public/build/app.css
php bin/console cache:clear
php -S 127.0.0.1:8000 -t public
```

## CSS (Tailwind)

Tailwind 3 wird lokal gebaut, nicht per CDN geladen. Eingabe: `assets/styles/app.css`, Konfiguration: `tailwind.config.js`, Ausgabe: `public/build/app.css` (nicht im Repo, wird im Docker-Build erzeugt).

```bash
npm run build    # einmalig, minifiziert
npm run watch    # während der Entwicklung
```

Tailwind erzeugt nur Klassen, die in `templates/`, `src/` oder `config/packages/app_links.yaml` vorkommen. Neue Kachel-Farben in `app_links.yaml` werden deshalb automatisch übernommen, sobald das Image neu gebaut wird. Ein Test prüft, dass alle Farben aus der Konfiguration im CSS stehen.
