# Vereinsverwaltung

Modularer Symfony-Monolith für Vereinsverwaltung. Die maßgeblichen Fach- und Technikvorgaben sowie 56 Tickets stehen in `docs/requirements/`; die verfügbare Entwicklungsumgebung ist DDEV.

## Voraussetzungen

- DDEV `1.25.6` oder kompatibel und Docker Desktop
- PHP `8.4` in DDEV, MariaDB `11.8`
- Composer 2 innerhalb des DDEV-Webcontainers

## Lokaler Start

Die Projektkonfiguration wurde am 28.12.2026 mit DDEV `v1.25.6` geprüft. Projekt `clubman` ist unter `https://clubman.ddev.site` erreichbar; Webserver `apache-fpm`, Document Root `public`, PHP `8.4.28`, DDEV-Datenbankdienst MariaDB `11.8.9`. Die bestehende `.ddev/config.yaml` bleibt unverändert. Kein Compose-Stack und kein zweiter Webserver werden angelegt.

```sh
ddev describe
# Nur wenn das zuvor identifizierte Projekt gestoppt ist:
# ddev start
ddev composer install
ddev exec php bin/console about
```

Die vorhandene MariaDB ist im Webcontainer unter `db:3306` erreichbar. Das Anwendungsschema `db` enthielt am 29.12.2026 bereits sechs Tabellen und wurde in diesem Durchlauf nur lesend geprüft. Für Migrationen und Integrationstests ausschließlich das getrennte DDEV-Schema `test` verwenden. `phpunit.xml.dist` setzt `APP_ENV=test`; die Doctrine-Testkonfiguration verwendet für PHPUnit und Symfony-Konsole dieselbe separate Variable `MARIADB_TEST_URL`. Diese im Webcontainer oder in der ignorierten `.env.test.local` konfigurieren. Niemals echte Vereins-, Mitglieder- oder Bankdaten in Entwicklungsumgebungen verwenden.

## Datenbank, Assets und Tests

```sh
# Erst nach Bestätigung von MariaDB und DATABASE() = test fortfahren:
ddev exec php bin/console doctrine:query:sql 'SELECT VERSION(), DATABASE()' --env=test
ddev exec php bin/console doctrine:migrations:status --env=test
ddev exec php bin/console doctrine:migrations:migrate --no-interaction --env=test
ddev exec php bin/console asset-map:compile
ddev exec php bin/console lint:container
ddev exec php bin/console lint:twig templates/
ddev exec vendor/bin/phpunit
ddev composer audit
```

Das Anwendungsschema `db` nicht migrieren. Migrationen nutzen die echte DDEV-MariaDB, nicht SQLite. `doctrine:schema:update --force` ist kein unterstützter Setup-Schritt. Für den Worker wird nach Einrichtung von EV-005 zeitlich begrenzt `ddev exec php bin/console messenger:consume async --time-limit=60` verwendet.

## Release 0 – EV-001

- Bestandsaufnahme, Zielmodulgrenzen, Abhängigkeiten EV-001–006 und offene Entscheidungen: `docs/architecture/ev-001-bestandsaufnahme.md`.
- Erstes ER-Diagramm und Datenwörterbuch: `docs/database/identity-tenant-organisation.md`.
- Health-Endpunkte: `/health/live` (ohne DB-Abhängigkeit) und `/health/ready` (MariaDB-Readiness).
- Versionierte Basismigration: `migrations/Version20261228160000.php`; Tenant-Isolation durch zusammengesetzten Organisations-FK.
- GitHub Actions (`.github/workflows/ci.yml`) prüft Pull Requests und Pushes auf `main` in einem eigenen DDEV-Projekt auf dem kurzlebigen Runner. Die dort verwendeten DDEV-Standardwerte gelten nur für diesen Runner. Lokal nach Prüfung des Testziels mit `ddev exec env APP_ENV=test bash bin/ci-test` Migration und PHPUnit ausführen. EV-001 bleibt bis zum ersten erfolgreichen GitHub-Lauf in Arbeit.
- Historische Verifikation vom 28.12.2026: Basismigration im Schema `test`, PHPUnit mit 4 Tests und HTTP-Smoke-Test für `/health/live` und `/health/ready`; siehe Bestandsaufnahme.
- Nachprüfung am 29.12.2026: Doctrine im Entwicklungsmodus meldete MariaDB `11.8.9` im Schema `db`. Der Testmodus reproduzierte vor der Korrektur den PostgreSQL-Fehler. Der Webcontainer hatte nach der Korrektur weiterhin einen abweichenden Stand von `config/packages/doctrine.yaml`; `ddev mutagen sync` lief in ein Timeout. Daher wurden die geänderte Testverbindung, PHPUnit und Migrationen in diesem Durchlauf nicht abgenommen. Vor Wiederholung zuerst die Dateisynchronisierung prüfen. EV-002 wurde nicht begonnen.

- Wiederholungsprüfung am 29.12.2026: Die SHA-256-Prüfsummen von `.env`, `config/packages/doctrine.yaml` und `phpunit.xml.dist` unterschieden sich jeweils zwischen Host und Webcontainer. `ddev mutagen sync` wurde nach 120 Sekunden abgebrochen. `ddev mutagen status -l` meldete beide Seiten verbunden und `Scanning files`. Vor Tests die Ausgaben von `shasum -a 256 .env config/packages/doctrine.yaml phpunit.xml.dist` auf dem Host und `ddev exec sha256sum .env config/packages/doctrine.yaml phpunit.xml.dist` vergleichen. Neustart nur nach Freigabe.

- Der freigegebene `ddev restart` für `clubman` überschritt 240 Sekunden und wurde abgebrochen. Danach antwortete `https://clubman.ddev.site/health/ready` mit `{"status":"ready"}`, aber alle drei Prüfwerte im Container blieben unverändert. Kein Mutagen-Reset durchgeführt.

- Nach dem manuellen Neustart am 29.12.2026: Mutagen `watching`, alle drei Prüfsummen identisch. Fehlende `MARIADB_TEST_URL` in der ignorierten `.env.test.local` eingerichtet. Doctrine bestätigte mit `APP_ENV=test` MariaDB 11.8.9 und Schema `test`. Dort wurde `Version20261228173000` erfolgreich ausgeführt. Der Dashboard-Test erhielt zunächst eine Weiterleitung zum Login; mit dem konfigurierten Testkonto statt eines abweichenden Passworts bestanden alle 13 Tests mit 54 Assertions. `/health/ready` meldete `ready`. CI bleibt offen.

- CI-Vorprüfung am 29.12.2026 in DDEV: `bin/ci-test` bestätigte das MariaDB-Testschema, keine Migration offen, 13 Tests mit 54 Assertions bestanden. PHPStan (Level 0) und YAML-Syntax des Workflows fehlerfrei. Der GitHub-Runner wurde noch nicht getestet.

## Architektur und Status

- EasyAdmin `5.13` ist als Admin-Oberfläche registriert. Das Dashboard liegt unter `/app/v/{clubId}/admin`, verlangt `ROLE_ADMIN` und zeigt derzeit nur die Übersicht; Dashboard-Navigation erhält die aktuelle Vereins-ID. CRUD-Menüpunkte folgen erst mit echten Fachentitäten sowie tenantgebundener Autorisierung aus EV-002/EV-003. Bis ein freigegebener Identitätsanbieter und Rollenmodell vorhanden sind, ist kein produktiver Admin-Login eingerichtet.
- Admin-Verifikation in DDEV: `ddev exec vendor/bin/phpunit tests/Controller/AdminDashboardAccessTest.php` prüft die Weiterleitung an `/login`, autorisierten Admin-Zugriff und Navigation mit derselben Vereins-ID. Der Test-Admin ist ausschließlich in `APP_ENV=test` konfiguriert.
- Für den lokalen Login-Test sind `/login` und ein In-Memory-Nutzer ausschließlich in `APP_ENV=dev` bzw. `APP_ENV=test` aktiviert: DDEV-Entwicklungszugang `dev-admin` / `dev-only-password`, PHPUnit-Zugang `test-admin` / `test-only-password`. Der unsichere Klartext-Hasher gilt nur für diese isolierten In-Memory-Konten; in Produktion existieren weder diese Route noch diese Konten. Dieser Login testet nicht OIDC und erzeugt keinen persistenten Datenbanknutzer.
- `App\Identity\Domain\User` ist die OIDC-gebundene User-Entity. `ddev exec php bin/console app:user:create-admin --tenant-name="Verein" --tenant-slug="verein"` legt nach der geprüften Migration einen neuen Verein und eine tenantgebundene `club_admin`-Zuordnung an und gibt die neue Tenant-ID aus; Issuer und Subject werden interaktiv abgefragt, damit das Subject nicht in der Shell-History steht. Der Befehl erwartet ein bereits existierendes OIDC-Subjekt, speichert kein Passwort und ermöglicht noch keinen Login. OIDC-Authentifizierung und die Laufzeitprüfung der Vereinsrolle sind EV-003-Freigabepunkte.
- `src/`: modulare Symfony-Anwendung (Identity, Mandanten, Organisation und später Fachmodule)
- `migrations/`: versioniertes MariaDB-DDL
- `templates/`, `assets/`: Twig, Symfony UX, AssetMapper
- `tests/`: PHPUnit-Unit-, Kernel- und MariaDB-Integrationstests
- `.ddev/`: vorhandene PHP-8.4/MariaDB-11.8-Umgebung

Release 0 wird abhängigkeitsgesteuert über `EV-001` bis `EV-006` umgesetzt. Ein Ticket gilt erst nach erfüllten Akzeptanzkriterien und tatsächlich ausgeführten Tests als abgeschlossen. OIDC-Provider, MFA-Policy und rechtliche Aufbewahrungsregeln bleiben dokumentierte Freigabepunkte; einen produktiven lokalen Authentifizierungsbypass gibt es nicht.
