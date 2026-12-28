# Vereinsverwaltung

Modularer Symfony-Monolith für Vereinsverwaltung. Die maßgeblichen Fach- und Technikvorgaben sowie 56 Tickets stehen in `docs/requirements/`; die verfügbare Entwicklungsumgebung ist DDEV.

## Voraussetzungen

- DDEV `1.25.6` oder kompatibel und Docker Desktop
- PHP `8.4` in DDEV, MariaDB `11.8`
- Composer 2 innerhalb des DDEV-Webcontainers

## Lokaler Start

```sh
ddev start
ddev composer install
ddev exec php bin/console about
```

Die lokale Datenbank ist über DDEV unter `db:3306` erreichbar (`db`/`db`, Schema `db`). Niemals echte Vereins-, Mitglieder- oder Bankdaten in Entwicklungsumgebungen verwenden. `APP_SECRET` und weitere lokale Variablen werden in `.env.local` gepflegt; keine produktiven Zugangsdaten committen.

## Datenbank, Assets und Tests

```sh
ddev exec php bin/console doctrine:migrations:migrate --no-interaction
ddev exec php bin/console asset-map:compile
ddev exec php bin/console lint:container
ddev exec php bin/console lint:twig templates/
ddev exec vendor/bin/phpunit
```

Die Migrationen laufen gegen die DDEV-MariaDB, nicht SQLite. `doctrine:schema:update --force` ist kein unterstützter Setup-Schritt. Für den Worker wird in einer zweiten Shell `ddev exec php bin/console messenger:consume async --time-limit=3600` verwendet.

## Architektur und Status

- `src/`: modulare Symfony-Anwendung (Identity, Mandanten, Organisation und später Fachmodule)
- `migrations/`: versioniertes MariaDB-DDL
- `templates/`, `assets/`: Twig, Symfony UX, AssetMapper
- `tests/`: PHPUnit-Unit-, Kernel- und MariaDB-Integrationstests
- `.ddev/`: vorhandene PHP-8.4/MariaDB-11.8-Umgebung

Release 0 wird abhängigkeitsgesteuert über `EV-001` bis `EV-006` umgesetzt. Ein Ticket gilt erst nach erfüllten Akzeptanzkriterien und tatsächlich ausgeführten Tests als abgeschlossen. OIDC-Provider, MFA-Policy und rechtliche Aufbewahrungsregeln bleiben dokumentierte Freigabepunkte; es gibt keinen lokalen Authentifizierungsbypass.