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

## Release 0 – EV-001 und EV-002

### Aktueller Ticketstand (30.12.2026)

- **EV-001 – Abgeschlossen:** Der vom Auftraggeber geteilte GitHub Actions-Lauf `first commit #2` für `043bba4` war erfolgreich. Er installierte Composer-Abhängigkeiten, lintete Container/Twig/YAML, bestand PHPStan Level 0 und Composer Audit und migrierte das isolierte MariaDB-Testschema; PHPUnit bestand mit 13 Tests und 54 Assertions.
- EV-001-Artefakte umfassen insbesondere `.env`, `config/packages/doctrine.yaml`, `phpunit.xml.dist`, `migrations/Version20261228160000.php`, `public/.htaccess`, `.github/workflows/ci.yml` und `bin/ci-test`; die vollständigen DDEV-Prüfschritte sind unten dokumentiert.
- **EV-002 – In Arbeit:** Tenant-Kontext, tenantgebundene Einstellungen und Zugriffsschutz für Admin-Dashboard/REST sind implementiert. Lokale MariaDB-Akzeptanztests decken A/B-Trennung, nicht zugeordnete, widerrufene und abgelaufene Rechte sowie den zusammengesetzten Fremd-Tenant-FK ab; der aktuelle DDEV-Lauf bestand mit 20 Tests und 104 Assertions.
- EV-002-Artefakte: `src/Shared/Tenant/`, `src/Organisation/`, `src/Identity/Infrastructure/Security/IdentityAccountUserProvider.php`, `src/Controller/Admin/DashboardController.php`, `config/packages/security.yaml`, `migrations/Version20261229170600.php` und die zugehörigen Tests/Dokumentation. Offen bleiben Review und CI auf einem veröffentlichten Stand sowie EV-003-OIDC/MFA-Freigaben.
- Migration `Version20261229170600` wurde ausschließlich im DDEV-Schema `test` ausgeführt. Das Anwendungsschema `db` wurde nicht migriert. Neu angelegte Einstellungen starten mit nicht gesetzten Fachwerten; Währung, Zeitzone und Geschäftsjahresbeginn werden nicht ohne Vereinsfreigabe angenommen.
- EV-002 bleibt bis zum erfolgreichen GitHub-CI-Lauf und zur Abnahme der Migration mit bestehenden synthetischen Tenants in Arbeit. EV-003 ist noch nicht begonnen.
- Review vom 30.12.2026: Ein WebTestCase mit synthetischer Identität bestätigt, dass ein Mitgliedschaftswiderruf und ein abgelaufenes Adminrecht in derselben Testsitzung bei Folgeanfragen auf Dashboard und API greifen. Dies ist kein OIDC-Login- oder Identitätsanbieter-Widerrufstest. Nach Entscheidung des Auftraggebers gelten Datumsgrenzen in der Vereinszeitzone, bei nicht gesetzter Zeitzone in UTC. Ungültige Zeitzonen und fehlende Einstellungsdatensätze verweigern den Zugriff. Ein Migrationstest mit bereits vorhandenen synthetischen Tenants steht noch aus.

- Bestandsaufnahme, Zielmodulgrenzen, Abhängigkeiten EV-001–006 und offene Entscheidungen: `docs/architecture/ev-001-bestandsaufnahme.md`.
- Erstes ER-Diagramm und Datenwörterbuch: `docs/database/identity-tenant-organisation.md`.
- Health-Endpunkte: `/health/live` (ohne DB-Abhängigkeit) und `/health/ready` (MariaDB-Readiness).
- Versionierte Basismigration: `migrations/Version20261228160000.php`; Tenant-Isolation durch zusammengesetzten Organisations-FK.
- GitHub Actions (`.github/workflows/ci.yml`) prüft Pull Requests und Pushes auf `main` in einem eigenen DDEV-Projekt auf dem kurzlebigen Runner. Die dort verwendeten DDEV-Standardwerte gelten nur für diesen Runner. Lokal nach Prüfung des Testziels mit `ddev exec env APP_ENV=test bash bin/ci-test` Migration und PHPUnit ausführen. Der erfolgreiche Lauf für `043bba4` schließt den CI-Akzeptanzpunkt von EV-001.
- Historische Verifikation vom 28.12.2026: Basismigration im Schema `test`, PHPUnit mit 4 Tests und HTTP-Smoke-Test für `/health/live` und `/health/ready`; siehe Bestandsaufnahme.
- Historischer Zwischenstand am 29.12.2026 vor Abschluss der Dateisynchronisierung: Doctrine im Entwicklungsmodus meldete MariaDB `11.8.9` im Schema `db`; der Testmodus reproduzierte zuvor einen PostgreSQL-Fallback. Mutagen lieferte zunächst veraltete Containerdateien und lief in Timeouts. Der spätere Neustart und der erfolgreiche DDEV-Lauf sind im aktuellen Ticketstand oben dokumentiert.

- Wiederholungsprüfung am 29.12.2026: Die SHA-256-Prüfsummen von `.env`, `config/packages/doctrine.yaml` und `phpunit.xml.dist` unterschieden sich jeweils zwischen Host und Webcontainer. `ddev mutagen sync` wurde nach 120 Sekunden abgebrochen. `ddev mutagen status -l` meldete beide Seiten verbunden und `Scanning files`. Vor Tests die Ausgaben von `shasum -a 256 .env config/packages/doctrine.yaml phpunit.xml.dist` auf dem Host und `ddev exec sha256sum .env config/packages/doctrine.yaml phpunit.xml.dist` vergleichen. Neustart nur nach Freigabe.

- Der freigegebene `ddev restart` für `clubman` überschritt 240 Sekunden und wurde abgebrochen. Danach antwortete `https://clubman.ddev.site/health/ready` mit `{"status":"ready"}`, aber alle drei Prüfwerte im Container blieben unverändert. Kein Mutagen-Reset durchgeführt.

- Historischer Zwischenstand nach dem manuellen Neustart am 29.12.2026: Mutagen `watching`, alle drei Prüfsummen identisch; `.env.test.local` enthielt `MARIADB_TEST_URL`; die Migration `Version20261228173000` und 13 Tests / 54 Assertions bestanden. Der damalige Hinweis „CI bleibt offen“ wurde durch den erfolgreichen Lauf `#2` für `043bba4` aufgehoben.

- CI-Vorprüfung am 29.12.2026 in DDEV: `bin/ci-test` bestätigte das MariaDB-Testschema, keine Migration offen, 13 Tests mit 54 Assertions bestanden. PHPStan (Level 0) und YAML-Syntax des Workflows fehlerfrei. Der anschließend vom Auftraggeber geteilte GitHub-Runner-Lauf `#2` für `043bba4` war erfolgreich.

## Architektur und Status

- EasyAdmin `5.13` ist als Admin-Oberfläche registriert. Das Dashboard unter `/app/v/{clubId}/admin` erfordert eine vollständig authentifizierte persistierte Identität mit aktiver, gültiger `club_admin`-Zuordnung für exakt diesen Verein. Ein globales `ROLE_ADMIN`- oder Dev-/Test-Passwortkonto erteilt keine Tenant-Berechtigung; der Zugriff wird pro Request über `TenantContextResolver` gegen MariaDB geprüft.
- `GET /api/v1/clubs/{clubId}/settings` gibt nur die Einstellungen des autorisierten Vereins aus. Anonyme API-Aufrufe erhalten `401` JSON, ein authentifiziertes Konto ohne gültige Zuordnung `403` JSON. Die API greift über `TenantSettingsRepository` mit explizitem `TenantContext` auf MariaDB zu.
- Admin-Verifikation in DDEV prüft anonymen Login-Redirect, erlaubten Zugriff auf den eigenen Verein, abgewiesenen Zugriff auf fremde/unkonfigurierte Vereine und tenantgebundene Navigation. Passwortkonten bleiben ausschließlich in `APP_ENV=dev`/`test` und sind keinem Verein zugeordnet.
- Für den lokalen Login-Test sind `/login` und ein In-Memory-Nutzer ausschließlich in `APP_ENV=dev` bzw. `APP_ENV=test` aktiviert: DDEV-Entwicklungszugang `dev-admin` / `dev-only-password`, PHPUnit-Zugang `test-admin` / `test-only-password`. Der unsichere Klartext-Hasher gilt nur für diese isolierten In-Memory-Konten; in Produktion existieren weder diese Route noch diese Konten. Dieser Login testet nicht OIDC und erzeugt keinen persistenten Datenbanknutzer.
- `App\Identity\Domain\User` ist die OIDC-gebundene User-Entity; `IdentityAccountUserProvider` lädt persistierte Konten für die Session-Erneuerung. `ddev exec php bin/console app:user:create-admin --tenant-name="Verein" --tenant-slug="verein"` legt nach geprüfter Migration Tenant, `tenant_settings`-Grunddatensatz und `club_admin`-Zuordnung an. Einstellungen bleiben initial fachlich ungesetzt. Der Befehl erwartet ein bestehendes OIDC-Subjekt und speichert kein Passwort. OIDC-Authenticator, MFA und vollständiger Voter-/Scope-Service bleiben EV-003-Freigabepunkte; ein produktiver Login ist noch nicht eingerichtet.
- `src/`: modulare Symfony-Anwendung (Identity, Mandanten, Organisation und später Fachmodule)
- `migrations/`: versioniertes MariaDB-DDL
- `templates/`, `assets/`: Twig, Symfony UX, AssetMapper
- `tests/`: PHPUnit-Unit-, Kernel- und MariaDB-Integrationstests
- `.ddev/`: vorhandene PHP-8.4/MariaDB-11.8-Umgebung

Nach dem freigegebenen DDEV-Neustart wegen festhängender Mutagen-Synchronisierung wurden Web- und Datenbankcontainer wieder gesund; `/health/ready` lieferte über `https://clubman.ddev.site` `{"status":"ready"}`. `.ddev/config.yaml`, Datenbankdienst und Anwendungsschema `db` blieben unverändert.

Release 0 wird abhängigkeitsgesteuert über `EV-001` bis `EV-006` umgesetzt. Ein Ticket gilt erst nach erfüllten Akzeptanzkriterien und tatsächlich ausgeführten Tests als abgeschlossen. OIDC-Provider, MFA-Policy und rechtliche Aufbewahrungsregeln bleiben dokumentierte Freigabepunkte; einen produktiven lokalen Authentifizierungsbypass gibt es nicht.
