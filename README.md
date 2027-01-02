# Vereinsverwaltung

Modularer Symfony-Monolith für Vereinsverwaltung. Die maßgeblichen Fach- und Technikvorgaben sowie 56 Tickets stehen in `docs/requirements/`; die verfügbare Entwicklungsumgebung ist DDEV.

## Voraussetzungen

- DDEV `1.25.6` oder kompatibel und Docker Desktop
- PHP `8.4` in DDEV; MariaDB ist die ursprüngliche Qualifizierungsbaseline, während die derzeit konfigurierte DDEV-Datenbank MySQL `8.4` ist
- Composer 2 innerhalb des DDEV-Webcontainers

## Lokaler Start

Die Erstprüfung am 28.12.2026 mit DDEV `v1.25.6` meldete `https://clubman.ddev.site`, Webserver `apache-fpm`, Document Root `public`, PHP `8.4.28` und MariaDB `11.8.9`. Nach dem späteren freigegebenen DDEV-Neustart meldet die aktuelle Konfiguration MySQL `8.4`; die frühere MariaDB-Angabe ist historisch. DDEV verwaltet weiterhin Webserver, Routing und Datenbank; es wird kein konkurrierender Compose-Stack angelegt.

```sh
ddev describe
# Nur wenn das zuvor identifizierte Projekt gestoppt ist:
# ddev start
ddev composer install
ddev exec php bin/console about
```

Der DDEV-Datenbankdienst wird im Webcontainer unter `db:3306` angeboten. Das Anwendungsschema `db` enthielt am 29.12.2026 bereits sechs Tabellen und wurde damals nur lesend geprüft. Für Tests ist ausschließlich ein getrenntes DDEV-Schema wie `test` zulässig; der gesonderte Upgrade-Test benötigt ein eigenes leeres Schema. `phpunit.xml.dist` setzt `APP_ENV=test`; Doctrine liest hierfür `MARIADB_TEST_URL` aus der lokalen, ignorierten Konfiguration. Aktuell scheitert die Verbindung damit an fehlender Berechtigung für Benutzer `db` auf Schema `test`; bis Ziel und Rechte behoben und verifiziert sind, keine Migrationen oder datenbankgebundenen Tests ausführen. Niemals echte Vereins-, Mitglieder- oder Bankdaten in Entwicklungsumgebungen verwenden.

### Datenbank bei der Installation wählen

Jede Installation legt ihre Verbindung geschützt über `DATABASE_URL` fest. Eine grafische Installationsauswahl existiert noch nicht. Die Anwendung ist lokal gegen MariaDB 11.8 getestet; die gewünschte MySQL-/Percona-Alternative muss für die jeweilige Version mit Migrationen und Integrationstests gesondert qualifiziert werden. Andere Datenbanksysteme sind nicht freigegeben. Doctrine erkennt die Serverversion anhand der Verbindung automatisch; optional kann ein zur tatsächlichen Serverversion passender URL-Parameter `serverVersion` gesetzt werden. Ein fest eingestellter falscher Wert führt zu ungeeigneter Plattformwahl.

```dotenv
# Beispiele ohne Zugangsdaten: Werte URL-kodieren und ausschließlich geschützt setzen.
DATABASE_URL="mysql://<benutzer>:<passwort>@<host>:<port>/<schema>?charset=utf8mb4"
# Alternativ: &serverVersion=<tatsächliche-version>, bei MariaDB mit -MariaDB-Suffix.
```

`information_schema` ist ein Systemkatalog, keine geeignete Anwendungs- oder Testdatenbank. Vor einem Wechsel stets Ziel, Berechtigungen, bestehende Daten und Backup prüfen; keine Migration auf einer nicht ausdrücklich zugeordneten Datenbank ausführen. Der bestehende DDEV-MariaDB-Guard bleibt strikt auf `test`; der separate Percona-Prüflauf ist ausschließlich für das bestätigte Testschema `h20292_clubman_test` über den lokalen SSH-Tunnel vorgesehen.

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

### Separater Percona-Kompatibilitätslauf

Der Percona-Lauf verändert ausschließlich das ausdrücklich reservierte Testschema `h20292_clubman_test`. Er verlangt den lokalen DDEV-Webcontainer-Tunnel auf `127.0.0.1:13307`, Serverkennung Percona, Benutzer `clubman_test` und ein leeres Schema. Bei falschem Ziel oder vorhandenen Tabellen bricht er ohne Löschversuch ab. Für den ersten Lauf den Tunnel in einem Terminal geöffnet lassen und in der gitignorierten `.env.test.local` ausschließlich lokal ergänzen:

```dotenv
PERCONA_TEST_DATABASE_URL="mysql://clubman_test:<URL-kodiertes-Passwort>@127.0.0.1:13307/h20292_clubman_test?charset=utf8mb4"
```

Dann im Projektstamm ausführen:

```sh
ddev exec env APP_ENV=test php bin/ci-test-percona --preflight-only
ddev exec env APP_ENV=test php bin/ci-test-percona
```

Der Guard prüft zuerst URL-Ziel, `DATABASE()`, Percona-Serverkennung und Tabellenzahl; erst bei null Tabellen führt er Migrationen und PHPUnit aus. Migrationen auf MySQL sind nicht notwendigerweise transaktional. Bei einem Fehler nichts löschen oder erneut initialisieren; erst das Testschema und den Migrationsstand lesend prüfen. Für eine Wiederholung nach der ersten Migration ist eine gesonderte Prüfung des bestehenden Schemas nötig. Keine Anwendungs- oder Plesk-Datenbank verwenden.

Das Anwendungsschema `db` nicht migrieren. DDEV ist aktuell auf MySQL 8.4 konfiguriert; die zuvor dokumentierten MariaDB-Läufe sind historische Ergebnisse einer anderen DDEV-Konfiguration und belegen keine MySQL-Kompatibilität. SQLite ist kein Stellvertreter. `doctrine:schema:update --force` ist kein unterstützter Setup-Schritt. Für einen begrenzten Integrationslauf im zuvor verifizierten Testschema stehen Relay, Worker und Statusabfrage bereit; diese Befehle enthalten keine registrierten fachlichen Handler und sind keine Freigabe für produktive Worker:

```sh
ddev exec env APP_ENV=test php bin/console app:outbox:status
ddev exec env APP_ENV=test php bin/console app:outbox:relay --limit=100
ddev exec env APP_ENV=test php bin/console messenger:consume async --time-limit=60
```

## Release 0 – EV-001 bis EV-006

### Aktueller Ticketstand (02.01.2027)

- **EV-001 – Abgeschlossen:** Der vom Auftraggeber geteilte GitHub Actions-Lauf `first commit #2` für `043bba4` war erfolgreich. Er installierte Composer-Abhängigkeiten, lintete Container/Twig/YAML, bestand PHPStan Level 0 und Composer Audit und migrierte das isolierte MariaDB-Testschema; PHPUnit bestand mit 13 Tests und 54 Assertions.
- EV-001-Artefakte umfassen insbesondere `.env`, `config/packages/doctrine.yaml`, `phpunit.xml.dist`, `migrations/Version20261228160000.php`, `public/.htaccess`, `.github/workflows/ci.yml` und `bin/ci-test`; die vollständigen DDEV-Prüfschritte sind unten dokumentiert.
- **EV-002 – Abgeschlossen:** Tenant-Kontext, tenantgebundene Einstellungen und Zugriffsschutz für Admin-Dashboard/REST sind implementiert. Lokale MariaDB-Akzeptanztests decken A/B-Trennung, nicht zugeordnete, widerrufene und abgelaufene Rechte sowie den zusammengesetzten Fremd-Tenant-FK ab; der aktuelle DDEV-Lauf bestand mit 20 Tests und 104 Assertions.
- EV-002-Artefakte: `src/Shared/Tenant/`, `src/Organisation/`, `src/Identity/Infrastructure/Security/IdentityAccountUserProvider.php`, `src/Controller/Admin/DashboardController.php`, `config/packages/security.yaml`, `migrations/Version20261229170600.php` und die zugehörigen Tests/Dokumentation. OIDC/MFA und der Identitätsanbieter-Widerruf bleiben EV-003-Freigaben.
- Migration `Version20261229170600` wurde im DDEV-Schema `test` sowie in den eigens isolierten Prüfschemata `test_ev002_upgrade` und `test_ev002_upgrade_2` ausgeführt. Neu angelegte Einstellungen starten mit nicht gesetzten Fachwerten; Währung, Zeitzone und Geschäftsjahresbeginn werden nicht ohne Vereinsfreigabe angenommen. Der unten dokumentierte spätere Read-only-Befund zeigt zusätzliche Migrationen im Anwendungsschema `db`.
- Der Auftraggeber bestätigte den erfolgreichen GitHub-Actions-Lauf [52739172623](https://github.com/diversworld/clubman-bundle/actions/runs/52739172623) für `62e9a3ce`. Die Node.js-20-Meldung von `actions/checkout@v4` ist eine Warnung. Die nachträglich ergänzte Upgradeprüfung war nicht Bestandteil dieses Laufs.
- **EV-003 – In Arbeit, nicht produktionsfreigegeben:** `OrganizationUnitScopeResolver` prüft pro Anfrage aktive Mitgliedschaft, Trainerrolle, Vereinszeitzone und aktuell gültigen Organisationseinheiten-Scope. `GET /api/v1/clubs/{clubId}/organization-units` liefert ausschließlich zugewiesene Einheiten; der Trainer-Scope bleibt ein begrenzter Use Case und ersetzt keinen allgemeinen Voter-/Permission-Service.
- Der OIDC-Authorization-Code-Flow verwendet `state`, `nonce`, PKCE `S256` und einmalig verwendbare, fünf Minuten gültige Anfragen. `facile-it/php-openid-client` und der Jose-Verifier prüfen Discovery, TLS-Endpunkte, ID-Token-Signatur/JWKS und Issuer; die Anwendungs-Policy prüft `aud`/`azp`, `exp`, `iat`, `nonce`, `sub`, `sid` sowie zwingend `amr=mfa`. Es werden keine Providerrollen aus Claims übernommen; das Konto muss vorher exakt per Issuer-/Subject-Paar provisioniert sein.
- Auth0-Back-Channel-Logout wird nur akzeptiert, wenn Discovery `backchannel_logout_supported` und `backchannel_logout_session_supported` meldet. Der Endpoint prüft signierte Logout-Tokens, exakten Issuer/Audience, Zeitfenster, `jti`, `sid`, `sub`, das leere Logout-Eventobjekt und das Fehlen von `nonce`; JTI-/SID-Tombstones schützen vor Replay und nachträglicher Sessionregistrierung. `sid` wird mit einem HMAC der lokalen Symfony-Session verknüpft; beim nächsten Request wird nur diese App-Session verweigert. Der Front-Channel-Logout verwendet `logout_hint` und die erlaubte Logout-URL.
- Auf `https://clubman.diversworld.eu` war laut bereitgestellter SSH-Ausgabe Commit `62e9a3c` installiert; er enthält noch nicht den späteren OIDC-Flow. Die vom Auftraggeber geteilte TLS-Ausgabe bestätigt ein gültiges Zertifikat für `*.diversworld.eu`. Die frühere Verbindung nutzte MySQL `5.7.44` mit sieben Tabellen; der neu eingerichtete Server meldet Percona `8.0.26-16`. Der Auftraggeber bestätigte `h20292_clubman_test` ausschließlich für synthetische Tests; eine lesende Katalogabfrage zeigte dort null sichtbare Tabellen. Eine manuelle read-only CLI-Verbindung über den DDEV-SSH-Tunnel wurde bestätigt; die Symfony-/Doctrine-Testverbindung, Migrationen und MySQL-Kompatibilität sind noch nicht nachgewiesen. Auth0 ist laut Auftraggeber eingerichtet und ein Tenant-Admin provisioniert; die ausführende Datenbank des Befehls ist nicht nachgewiesen. Keine erneute Provisionierung ohne Zielprüfung. Betreiberaktionen: [`docs/operations/plesk-staging-ev003.md`](docs/operations/plesk-staging-ev003.md). Eine lokale Passwort-/TOTP-Anmeldung samt Recovery existiert nicht.
- Verifikation am 31.12.2026: `ddev exec env APP_ENV=test bash bin/ci-test` bestätigte ausschließlich das Testschema `test` bis `Version20261231123000`; 78 PHPUnit-Tests mit 260 Assertions bestanden. Darin enthalten sind synthetische RSA/JWKS-Signaturtests, ungültige Signatur, MFA-/Claim-Negativfälle, exakter `sid`-Widerruf, Replay-Schutz, die Ablehnung einer bereits abgemeldeten `sid` und serialisierte Logout-/Sessionregistrierung. Container-, YAML- und Twig-Lint, PHPStan Level 0, Composer Audit und staged/unstaged `git diff --check` bestanden. Im Anwendungsschema `db` wurde nichts migriert; für diesen Stand gibt es keinen GitHub-Actions-Lauf.
- Verifikation am 01.01.2027: Nach freigegebenem DDEV-Neustart stimmten Host-/Containerdateien überein. Im Schema `test` mit MariaDB `11.8.9` waren alle Migrationen bis `Version20261231123000` aktuell; der Guard-Lauf bestand mit 82 Tests und 267 Assertions. Drei Tests prüfen die nicht festgelegte Plattform, die MySQL-8-Plattformwahl anhand einer expliziten Versionsangabe ohne Serververbindung sowie die tatsächliche MariaDB-Autodetektion. Das ist kein Percona-Integrationstest. Ein zusätzlicher Test reproduzierte und prüft die Korrektur eines falschen Ausnahmeaufrufs im `down`-Pfad der Trainer-Scope-Migration; keine Rückmigration wurde ausgeführt. Container-/Twig-/YAML-Lint, PHPStan Level 0 (`src`, `migrations`) und Composer Audit bestanden. Das später bestätigte Percona-Testschema wurde dabei nicht verwendet.
- Verifikation am 01.01.2027 nach erneutem DDEV-Neustart: `ddev describe` meldet PHP 8.4, Docroot `public` und MySQL 8.4. Ein lesender Doctrine-Aufruf mit `APP_ENV=test` scheitert aktuell vor einer Abfrage mit `Access denied` für Benutzer `db` auf Schema `test`; daher wurden in diesem Lauf keine Migrationen oder Datenbanktests ausgeführt. Der neue datenbankfreie Regressionstest reproduzierte vor dem Fix `ON DUPLICATE KEY UPDATE ... revoked_at = NULL`; nach Entfernung des Upserts bestanden Registry-Regression (1 Test/4 Assertions), Logout-Handler (4/31) und Authenticator (1/3). PHPStan Level 0 für die geänderten Dateien, PHP-Syntax, Container-Lint und IDE-Build bestanden; der IDE-Build meldete eingeschränkte Diagnostik.
- Das Back-Channel-Feature ist Auth0-seitig laut Hersteller nur für Enterprise-Pläne verfügbar; Auth0 erwartet bei erfolgreicher Zustellung HTTP `200`. Eine Callback-Zustellung, Auth0-MFA-Recovery und der Ende-zu-Ende-Widerruf sind hier nicht abgenommen. **Keine Freigabe für reale Nutzer; EV-003 bleibt in Arbeit.**
- Die OIDC-Callback-Regression entfernt bei fehlgeschlagener Speicherung der lokalen Sitzungsbindung das von Symfony bereits gesetzte Security-Token aus dem Token-Storage und verweigert die Anmeldung fail-closed. Der datenbankfreie DDEV-Test besteht aktuell mit 1 Test und 3 Assertions.
- Lokaler OIDC-Logout widerruft vor einem möglichen Auth0-Redirect genau die Sessionbindung des aktuellen Kontos; Identität und Binding werden unter derselben Identitätssperre wie die Registrierung geprüft. Bei Datenbank- oder Providerfehler fällt der Handler auf den lokalen Login zurück, damit Symfony den Logout weiter abschließen kann. Datenbankfreie DDEV-Regressionstests für Handler und Binding-Registry bestanden zusammen mit 5 Tests und 35 Assertions; die echte DB-Integration bleibt mangels Zugriff auf das isolierte Schema ungeprüft.
- Verifikation am 02.01.2027: Neuer datenbankfreier DDEV-Integrationstest verbindet `OidcAuthorizationFlow` mit dem echten `FacileOidcProviderClient` und synthetischen Discovery-, Token- und JWKS-Antworten. Sechs Tests mit 27 Assertions prüfen einen gültig signierten ID-Token, den übertragenen PKCE-Verifier sowie Ablehnung von ungültiger Signatur, Audience, Nonce, fehlendem `amr=mfa` und fehlendem ID-Token. Die gezielte OIDC-Suite bestand mit 45 Tests und 120 Assertions; PHPStan Level 0, Container-Lint, PHP-Syntax, Diffprüfung und IDE-Build bestanden (IDE-Build mit eingeschränkter Diagnostik). Der Test belegt keine echte Auth0-Anmeldung, MFA-/Recovery-Konfiguration oder Back-Channel-Zustellung; DB-Integrationstests wurden wegen fehlender Berechtigung am isolierten DDEV-Schema nicht ausgeführt.
- **EV-004 – Blockiert, nicht abgeschlossen:** Das Ticket hängt laut Backlog von EV-002 und EV-003 ab. EV-003 ist nicht abgenommen; Audit mit Rollenwechsel-Nachweis sowie private Dateiablage mit Quarantäne, S3-Adapter und tenantgebundenem Download-Voter sind hier nicht als vollständig implementiert oder abgenommen belegt. Deshalb wurde EV-004 nicht als erledigt markiert.

#### OIDC-Konfiguration für Plesk-Staging

Setze die Werte lokal in der Git-ignorierten `.env.local` oder als geschützte Hosting-Umgebungsvariablen. Keine Client-Secrets in `.env`, README oder GitHub eintragen; vorhandene lokale Dateien nicht überschreiben. Die Beispielwerte sind Platzhalter:

```dotenv
OIDC_ENABLED=1
OIDC_ISSUER=https://dev-2l38o6mibclo5mlw.us.auth0.com/
OIDC_CLIENT_ID=<client-id>
OIDC_CLIENT_SECRET=<locally-stored-secret>
OIDC_REDIRECT_URI=https://clubman.diversworld.eu/login/oidc/callback
OIDC_POST_LOGOUT_REDIRECT_URI=https://clubman.diversworld.eu/login
OIDC_TOKEN_ENDPOINT_AUTH_METHOD=client_secret_basic
```

In Auth0 müssen Callback- und Logout-URLs exakt mit den Umgebungswerten übereinstimmen; Back-Channel Logout muss auf `https://clubman.diversworld.eu/login/oidc/backchannel-logout` zeigen. Discovery muss `end_session_endpoint`, `backchannel_logout_supported` und `backchannel_logout_session_supported` ausweisen. Die ID-Tokens müssen `sid` und `amr` mit `mfa` enthalten. Laut Betreiber sind Enterprise-Plan, MFA-Recovery und synthetisches MFA-Testkonto vorhanden; diese wurden hier nicht unabhängig im Staging ausgeführt. Der Auth0-Client-Secret bleibt ausschließlich in geschützten Plesk-Umgebungswerten oder einer nicht öffentlichen Secret-Datei. Siehe die Plesk-Checkliste für TLS, getrennte Datenbank, Deployment und End-to-End-Abnahme.

- **EV-005 – In Arbeit, Workerpfad teilweise umgesetzt:** `async_job` bleibt fachliche Statusquelle; `async_outbox` liefert den tenantgebundenen Zustellhinweis. `TransactionalOutbox` arbeitet innerhalb der Fachtransaktion, dedupliziert pro Tenant und speichert nur UUID-Referenzen. Der begrenzte Relay dispatcht an Symfony Messenger/Doctrine und begrenzt die erneute Zustellung abgelaufener Worker-Leases auf höchstens einen Dispatch je fünf Minuten. Der Processor nutzt eine fünfminütige Lease und höchstens fünf Versuche, prüft Actor-Mitgliedschaft/Rolle sowie handlerbezogene Scopes vor Ausführung und behandelt temporäre Autorisierungsfehler als Retry; explizite Verweigerungen werden terminal. `app:outbox:status` zeigt aggregierte Jobzahlen, abgelaufene Leases und erneut zuzustellende Jobs.
- `Version20261230160000`, `Version20261230161500` und `Version20261230170000` sind im isolierten Schema `test` vorhanden. Eine spätere Read-only-Prüfung am 30.12.2026 fand im Anwendungsschema `db` ebenfalls sieben Migrationseinträge, darunter `Version20261229170600`, `Version20261230152900`, `Version20261230160000`, `Version20261230161500` und `Version20261230170000`; `async_job`, `async_outbox` und `messenger_messages` wurden dort mit Erstellungszeit `16:01:34` gesehen. Die Herkunft dieser Migrationen ist nicht geklärt. Es wurde weder zurückgerollt noch eine weitere Migration ausgeführt oder Tabelleninhalt gelesen. Der aktuelle DDEV-Prüflauf im Schema `test` bestand mit 37 Tests und 166 Assertions; Worker-Tests decken Relay-Drosselung, Lease-Wiederaufnahme, doppelte Zustellung, temporären Autorisierungsausfall, Versuchslimit, Retry, Rechteentzug und handlerbezogene Ablehnung ab.
- EV-005 ist nicht abgenommen: Es existiert noch kein fachlicher Produktivhandler, dessen Wiederanlauf nach externem Seiteneffekt getestet wäre. „Exactly once“ ist nicht zugesichert; kein realer Versand wurde ausgeführt. Eine gesicherte Restore-Übung mit bestätigten RPO-/RTO-Werten sowie ausgereifte Metrik-/Alarmierung fehlen.
- **EV-006 – In Arbeit, UI-Shell teilweise umgesetzt:** Das Admin-Dashboard hat ein eigenständiges responsives Kartenlayout und sichtbare Fokusgestaltung; ein Twig-Portal-Shell-Template mit Skip-Link ist vorhanden. Der Dashboard-Zugriff wird serverseitig tenantgebunden geprüft. Portalroute/-navigation, rollenbasierte Modulnavigation und konkrete Turbo-/Stimulus-Interaktionen fehlen; 375-px-Browser-/Tastaturabnahme wurde nicht durchgeführt. EV-006 hängt von der offenen EV-003-Sicherheitsbasis ab.
- **EV-004 – Vorgeschlagen:** Audit- und sichere Dateiablage sind nicht umgesetzt. Die aktuellen lokalen Änderungen zu EV-005/006 sind nicht veröffentlicht; für diesen Stand liegt kein GitHub-Actions-Lauf vor.
- Review vom 30.12.2026: Ein WebTestCase mit synthetischer Identität bestätigt, dass ein Mitgliedschaftswiderruf und ein abgelaufenes Adminrecht in derselben Testsitzung bei Folgeanfragen auf Dashboard und API greifen. Dies ist kein OIDC-Login- oder Identitätsanbieter-Widerrufstest. Nach Entscheidung des Auftraggebers gelten Datumsgrenzen in der Vereinszeitzone, bei nicht gesetzter Zeitzone in UTC. Ungültige Zeitzonen und fehlende Einstellungsdatensätze verweigern den Zugriff.
- Die Migration mit zwei bestehenden synthetischen Vereinen einschließlich Identität, Mitgliedschaften, Rollen und Organisationseinheiten wurde in MariaDB erfolgreich geprüft. Bestehende Datensätze blieben unverändert; für jeden Verein wurde genau ein Einstellungsdatensatz mit leeren Fachwerten und übernommenen Zeitstempeln angelegt. Das Prüfschema bleibt erhalten; es wird nicht automatisch zurückgesetzt oder gelöscht.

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

### EV-002-Upgradeprüfung wiederholen

Die Prüfung benötigt ein **neues, leeres** Schema im vorhandenen DDEV-MariaDB-Dienst. Nach lesender Prüfung, dass der gewählte Name noch nicht existiert, kann beispielsweise `test_ev002_upgrade_3` als separate Testdatenbank angelegt werden; nie ein vorhandenes Schema zurücksetzen oder löschen. Das Skript benötigt `MARIADB_TEST_URL` für das bestehende Schema `test`, prüft DDEV-Projekt, MariaDB, Zielname und leeres Schema sowie das Symfony-Migrationsziel und verwendet ausschließlich synthetische Daten:

```sh
ddev mysql -e "SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME='test_ev002_upgrade_3'"
# Nur wenn die Abfrage kein Schema zurückliefert:
ddev mysql -e "CREATE DATABASE test_ev002_upgrade_3 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
ddev exec env APP_ENV=test php bin/ev002-upgrade-test.php test_ev002_upgrade_3
```

Die Prüfung hinterlässt die synthetischen Daten im genannten Schema und ist nicht Teil des bisherigen GitHub-Actions-Laufs. Ein erneuter Aufruf gegen ein bereits befülltes Schema bricht ab.

### Percona-Testlauf

Das MariaDB-Schutzskript `bin/ci-test` bleibt unverändert. Der separate `bin/ci-test-percona` akzeptiert ausschließlich die bestätigte Tunneladresse `127.0.0.1:13307`, den Benutzer `clubman_test`, das leere Testschema `h20292_clubman_test` und Percona Server `8.0.x`; eine fest konfigurierte Doctrine-`serverVersion` wird zurückgewiesen, damit der reale Server erkannt wird. Vorhandene Tabellen führen zum Abbruch. Der Lauf ist deshalb absichtlich einmalig für ein leeres Schema; er setzt keine Tabellen zurück und repariert keine Teilmigration.

Den SSH-Tunnel zum Plesk-Port `127.0.0.1:3307` im DDEV-Webcontainer geöffnet lassen. Die geheime, URL-kodierte Verbindung lokal in der gitignorierten `.env.test.local` ergänzen, ohne vorhandene Werte wie `MARIADB_TEST_URL` zu überschreiben:

```dotenv
PERCONA_TEST_DATABASE_URL="mysql://clubman_test:<url-kodiertes-passwort>@127.0.0.1:13307/h20292_clubman_test"
```

Zuerst nur die Verbindung und das leere Zielschema lesend prüfen, danach – nur bei erfolgreicher Vorprüfung – Migration und PHPUnit ausführen:

```sh
ddev exec env APP_ENV=test php bin/ci-test-percona --preflight-only
ddev exec env APP_ENV=test php bin/ci-test-percona
```

Das Skript redigiert Datenbank-URLs aus Prozessausgaben. MySQL-DDL ist nicht transaktional; bei einem Fehler nicht erneut ausführen, Tabellen löschen oder das Schema zurücksetzen. Die manuelle Tunnelabfrage für `h20292_clubman_test` war lesend. Bei einem späteren Migrationstestversuch auf diesem entfernten Percona-Schema trat Fehler `3780` auf; danach meldete die Plesk-Diagnose für `doctrine_migration_versions` Fehler `1932`. Der daraus entstandene Schemastand ist ungeklärt; es wurde weder bereinigt noch erneut migriert. Nach der Klarstellung, dass lokal entwickelt/getestet und Plesk später produktiv genutzt werden soll, wurden weitere Remote-Tests eingestellt. Diese Fehler sind kein erfolgreicher Kompatibilitätsnachweis.

## Architektur und Status

- EasyAdmin `5.13` ist als Admin-Oberfläche registriert. Das Dashboard unter `/app/v/{clubId}/admin` erfordert eine vollständig authentifizierte persistierte Identität mit aktiver, gültiger `club_admin`-Zuordnung für exakt diesen Verein. Ein globales `ROLE_ADMIN`- oder Dev-/Test-Passwortkonto erteilt keine Tenant-Berechtigung; der Zugriff wird pro Request über `TenantContextResolver` gegen MariaDB geprüft.
- `GET /api/v1/clubs/{clubId}/settings` gibt nur die Einstellungen des autorisierten Vereins aus. Anonyme API-Aufrufe erhalten `401` JSON, ein authentifiziertes Konto ohne gültige Zuordnung `403` JSON. Die API greift über `TenantSettingsRepository` mit explizitem `TenantContext` auf MariaDB zu.
- Admin-Verifikation in DDEV prüft anonymen Login-Redirect, erlaubten Zugriff auf den eigenen Verein, abgewiesenen Zugriff auf fremde/unkonfigurierte Vereine und tenantgebundene Navigation. Passwortkonten bleiben ausschließlich in `APP_ENV=dev`/`test` und sind keinem Verein zugeordnet.
- `/login` bietet in Produktion ausschließlich den konfigurierten OIDC-Einstieg; er bleibt deaktiviert, solange `OIDC_ENABLED` nicht explizit aktiviert und vollständig konfiguriert ist. In `APP_ENV=dev` und `APP_ENV=test` können weiterhin getrennte In-Memory-Testkonten für Controller-Tests verwendet werden; diese Konten besitzen keine persistenten Vereinsrechte und sind kein Produktions-Fallback.
- `App\Identity\Domain\User` ist die persistierte OIDC-Identität. `IdentityAccountUserProvider` lädt Kontostatus und Sessionrevision direkt aus MariaDB und prüft OIDC-Sessionbindungen bei Folgeanfragen. `app:user:create-admin` legt nach geprüfter Migration Tenant, `tenant_settings`-Grunddatensatz und `club_admin`-Zuordnung für ein exakt identifiziertes Konto an; es speichert kein Passwort. Die laufende OIDC-/MFA- und `sid`-Integration ersetzt weder Auth0-E2E-Abnahme noch allgemeine rollen-/scopebasierte Voter. Produktionslogin und reale Nutzer sind nicht freigegeben.
- `src/`: modulare Symfony-Anwendung (Identity, Mandanten, Organisation und später Fachmodule)
- `migrations/`: versioniertes DDL; MariaDB ist die ursprüngliche Testbaseline, MySQL-/Percona-Kompatibilität ist separat nachzuweisen
- `templates/`, `assets/`: Twig, Symfony UX, AssetMapper
- `tests/`: PHPUnit-Unit-, Kernel- und MariaDB-Integrationstests
- `.ddev/`: bestehende DDEV-Umgebung; die aktuell eingelesene Konfiguration meldet PHP 8.4 und MySQL 8.4

Nach dem freigegebenen DDEV-Neustart wegen festhängender Mutagen-Synchronisierung wurden Web- und Datenbankcontainer wieder gesund; `ddev describe` bestätigt `https://clubman.ddev.site`, PHP 8.4, Docroot `public` und MySQL 8.4. Die DDEV-Konfiguration enthält gegenüber der ursprünglichen MariaDB-Baseline eine MySQL-8.4-Auswahl. Im aktuellen Arbeitslauf wurde keine Migration ausgeführt und kein Datenbankschema verändert. Die frühere Datenbankverbindung unter `APP_ENV=test` ist derzeit nicht autorisiert, das Schema `test` zu öffnen; vor weiteren DB-Tests muss ein ausdrücklich isoliertes lokales Testziel samt minimalen Rechten verifiziert werden.

Release 0 wird abhängigkeitsgesteuert über `EV-001` bis `EV-006` umgesetzt. Ein Ticket gilt erst nach erfüllten Akzeptanzkriterien und tatsächlich ausgeführten Tests als abgeschlossen. OIDC-Provider, MFA-Recovery, öffentlich erreichbarer Back-Channel-Callback, Security-Review und rechtliche Aufbewahrungsregeln bleiben dokumentierte Freigabepunkte; es gibt keinen produktiven lokalen Authentifizierungsbypass.
