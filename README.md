# Vereinsverwaltung

Modularer Symfony-Monolith für Vereinsverwaltung. Die maßgeblichen Fach- und Technikvorgaben sowie 56 Tickets stehen in `docs/requirements/`; die verfügbare Entwicklungsumgebung ist DDEV.

**Umgebungstrennung:** Entwicklung, Migrationstests, Browserprüfungen und Testdaten bleiben im bestehenden lokalen DDEV-Projekt. Dogado/Plesk (`https://clubman.diversworld.eu`) ist ausschließlich für den späteren Produktivbetrieb vorgesehen, nicht als Staging-, Entwicklungs- oder Testsystem.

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

Der DDEV-Datenbankdienst wird im Webcontainer unter `db:3306` angeboten. Das Anwendungsschema `db` und die getrennten Testschemata `test`, `test_mysql84` und `test_mysql84_rehearsal` sind keine Produktionsziele. Es werden nur diese vier Umgebungsdateien benötigt: `.env` enthält nicht geheime Standardwerte; `.env.local` enthält lokale `APP_SECRET`-, `DATABASE_URL`-, Mailer- und optionale OIDC-Werte; `.env.test` enthält Testdefaults; `.env.test.local` enthält ausschließlich die lokale `TEST_DATABASE_URL` und zeigt im normalen Arbeitslauf auf `test`. `test_mysql84` war bereits vorhanden und wurde nicht als leeres Schema verwendet; `test_mysql84_rehearsal` ist die separate, zuvor leer geprüfte lokale Datenbank für die frische MySQL-8.4-Migrationsqualifizierung. Die lokalen Dateien dürfen keine Produktionszugänge enthalten. Die nicht benötigte `.env.dev` und ungenutzte Legacy-DB-/Mailer-Variablen wurden entfernt. Niemals echte Vereins-, Mitglieder- oder Bankdaten in Entwicklungsumgebungen verwenden.

### Datenbank bei der Installation wählen

Jede Installation legt ihre Verbindung geschützt über `DATABASE_URL` fest; eine grafische Installationsauswahl existiert noch nicht. Die ursprüngliche Qualifizierungsbaseline ist MariaDB. Der aktuelle lokale DDEV-Stand wurde mit MySQL `8.4.13` und dem isolierten Testschema geprüft; diese Prüfung qualifiziert nicht automatisch andere MySQL-/Percona-Versionen oder eine künftige Produktionsumgebung. Weitere Serverfamilien und Versionen benötigen passende Migrationen und Integrationstests. Andere Datenbanksysteme sind nicht freigegeben. Doctrine ermittelt die Plattform automatisch oder kann sie über einen passenden `serverVersion`-URL-Parameter erhalten; ein veralteter oder falscher Wert kann die falsche SQL-Plattform auswählen.

```dotenv
# Beispiele ohne Zugangsdaten: Werte URL-kodieren und ausschließlich geschützt setzen.
DATABASE_URL="mysql://<benutzer>:<passwort>@<host>:<port>/<schema>?charset=utf8mb4"
# Alternativ: &serverVersion=<tatsächliche-version>, bei MariaDB mit -MariaDB-Suffix.
```

`information_schema` ist ein Systemkatalog, keine geeignete Anwendungs- oder Testdatenbank. Vor einem Wechsel stets Ziel, Berechtigungen, bestehende Daten und Backup prüfen; keine Migration auf einer nicht ausdrücklich zugeordneten Datenbank ausführen. `bin/ci-test` akzeptiert ausschließlich `test` oder eindeutig benannte `test_<suffix>`-Schemas und eine MariaDB- oder MySQL-8.4-Plattform. Der normale DDEV-Testpfad ist `test`; die saubere MySQL-8.4-Migrationsqualifizierung lief separat gegen `test_mysql84_rehearsal`. Das zuvor vorhandene Schema `test_mysql84` wurde nicht verändert. Das Anwendungsschema `db` blieb unberührt. Der historische Percona-Testlauf gegen Dogado wird nicht wiederholt.

## Datenbank, Assets und Tests

DB-Integrationstests und Migrationen ausschließlich im bestehenden DDEV-Webcontainer mit `APP_ENV=test` und dem Guard ausführen. Der Guard prüft Zielname und Serverfamilie, migriert nur bei ausstehenden Migrationen und startet danach PHPUnit. Keine Migration gegen das Anwendungsschema `db` ausführen.

```sh
# Lesende Kontrolle des tatsächlichen Testziels:
ddev exec env APP_ENV=test php bin/console dbal:run-sql 'SELECT VERSION(), DATABASE()' --no-ansi
ddev exec env APP_ENV=test php bin/console doctrine:migrations:status --no-ansi
# Guarded migration check and complete test suite:
ddev exec env APP_ENV=test bash bin/ci-test
ddev exec php bin/console asset-map:compile
ddev exec php bin/console lint:container
ddev exec php bin/console lint:twig templates/
ddev composer audit
```

### Historischer Percona-Kompatibilitätsversuch (nicht erneut ausführen)

Die Entwicklung und regulären Tests erfolgen lokal im bestehenden DDEV-Projekt. Das entfernte Percona-Schema `h20292_clubman_test` war zwischenzeitlich für einen Kompatibilitätsversuch angelegt, wird nach der Klarstellung des Betreibers aber nicht als Entwicklungsdatenbank verwendet. Ein früherer Migrationstest scheiterte mit Fehler `3780`; die nachfolgende Plesk-Prüfung meldete außerdem `1932` für `doctrine_migration_versions`. Der entfernte Schema-Zustand bleibt ungeklärt. **Keinen Tunnel öffnen, `bin/ci-test-percona` nicht ausführen und das Schema nicht löschen oder zurücksetzen.** MySQL-/Percona-Kompatibilität für den späteren Plesk-Produktivbetrieb muss vor dessen Migration separat qualifiziert werden.

Das Anwendungsschema `db` nicht migrieren. DDEV ist aktuell auf MySQL `8.4.13` konfiguriert; die frische Migration in `test_mysql84_rehearsal` qualifiziert diese konkrete lokale Plattform. Sie qualifiziert keine anderen MySQL-/Percona-Versionen oder spätere Produktionsumgebungen. SQLite ist kein Stellvertreter. `doctrine:schema:update --force` ist kein unterstützter Setup-Schritt. Für einen begrenzten Integrationslauf im isolierten Testschema stehen Relay, Worker und Statusabfrage bereit; diese Befehle enthalten keine registrierten fachlichen Handler und sind keine Freigabe für produktive Worker:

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
- **EV-003 – In Arbeit, nicht produktionsfreigegeben:** `OrganizationUnitScopeResolver` prüft pro Anfrage aktive Mitgliedschaft, Trainerrolle, Vereinszeitzone und aktuell gültigen Organisationseinheiten-Scope. `GET /api/v1/clubs/{clubId}/organization-units` und `/app/v/{clubId}/organization-units` liefern ausschließlich zugewiesene Einheiten; der Workspace zeigt Trainervereine nur nach erfolgreicher Voter-Prüfung. Das bleibt ein begrenzter Use Case und ersetzt keinen allgemeinen Voter-/Permission-Service.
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
- Verifikation am 02.01.2027: Das gemeinsame `base.html.twig` bindet nun `assets/styles/app.css` ein, sodass auch die Loginseite gestylt ist; `LoginFlowTest` sichert den Stylesheet-Link ab. Der IDE-Browser zeigte `/login` bei 375 × 812 CSS-Pixeln mit dem responsiven Login-Kartenlayout. Das ist keine Abnahme des Admin-Dashboards oder einer Mitgliederportal-Funktion.
- Verifikation am 02.01.2027 (vor Einrichtung des isolierten MySQL-8.4-Schemas): Workspace-/Trainerroute und Audit-Writer bestanden datenbankfreie PHPUnit-Tests (10 Tests, 47 Assertions zusammen mit Outboxstatus und Voter). Die negative Trainerseitenprüfung bestätigt, dass ein fehlender Scope vor jedem DBAL-Aufruf verweigert wird. Route `club_organization_units`, PHPStan Level 0, Container- und Twig-Lint bestanden. Die neue Migration `Version20270102103000` war zu diesem Zeitpunkt noch nicht ausgeführt; Datenbankgebundene Admin-Provisionierungstests und append-only DB-Rechte waren offen.
- **EV-004 – In Arbeit, nicht abgeschlossen:** `AuditEventRecorder` schreibt beim Provisionierungs-Admin-Grant innerhalb derselben Tenant-Transaktion einen strukturierten `role.granted`-Eintrag ohne freie Nutzdaten/IBAN; `Version20270102103000` bindet Akteur und Betroffenen an tenantbezogene Mitgliedschaften. Die Migration wurde zusammen mit den übrigen 10 Migrationen frisch im isolierten DDEV-Schema `test_mysql84_rehearsal` auf MySQL `8.4.13` ausgeführt. Es fehlen dennoch ein menschlich zurechenbarer Akteur für CLI-Provisionierung, vollständige Grant-/Revocation-Auditierung, Runtime-DB-Rechte ohne `UPDATE`/`DELETE`, Auditansicht, private Dateiablage mit Quarantäne/Scan, S3-Adapter und tenantgebundener Download-Voter. Die EV-003-Abhängigkeit blockiert die Abnahme weiterhin.
- Verifikation am 02.01.2027: Die lokale Testverbindung enthielt noch `serverVersion=11.8.9-MariaDB`, obwohl DDEV MySQL `8.4.13` bereitstellt. Doctrine wählte dadurch MariaDB-Metadaten-SQL, das MySQLs `information_schema.CHECK_CONSTRAINTS` mit einer nicht vorhandenen Spalte ansprach. In der gitignorierten `.env.test.local` wurde nur dieser Versionswert auf `8.4.13` korrigiert; Benutzername, Passwort und URL wurden nicht ausgegeben. Danach bestätigte der reguläre Guard `DATABASE() = test`, 14 vorhandene Tabellen und `Version20270102103000` als aktuelle Migration; PHPUnit bestand mit 109 Tests und 404 Assertions.
- Frische MySQL-8.4-Migrationsqualifizierung am 02.01.2027: Das neue Schema `test_mysql84_rehearsal` wurde vor Anlage lesend als nicht vorhanden bestätigt, dann im DDEV-Datenbankdienst erstellt und dem DDEV-Testkonto schema-lokal freigegeben. Mit `EXPECTED_TEST_SCHEMA=test_mysql84_rehearsal` führte `bin/ci-test` alle 11 Migrationen auf MySQL `8.4.13` aus und bestand anschließend mit 109 Tests/404 Assertions. `.env.test.local` wurde danach auf das reguläre `test` zurückgestellt. Das vorhandene Schema `test_mysql84` wurde nicht verändert; es gab keine Migration gegen `db`, keine Nutzung der entfernten Percona-Datenbank und keinen DDEV-Konfigurationswechsel.
- Abschlussprüfung nach der Env-Bereinigung: Standard-`bin/ci-test` auf `test` bestand mit 109 Tests/404 Assertions; Container- und Twig-Lint bestanden, YAML-Lint bestand mit Custom-Tags (25 Dateien), PHPStan Level 0 mit geladenem Percona-Testhelper bestand, Composer Audit meldete keine Advisories, `bash -n bin/ci-test`, ungültiger Schema-Guard und gezieltes `git diff --check` bestanden. Der PhpStorm-Build meldete Erfolg mit eingeschränkter Diagnostik; ein GitHub-Actions-Lauf für den aktuellen uncommitteten Stand wurde nicht ausgeführt.

#### Auth0: lokale Entwicklung und spätere Produktion

Für den lokalen Browser-Login eine eigene Auth0-Testanwendung (`Regular Web Application`) mit synthetischen Konten verwenden. Nur dort `https://clubman.ddev.site/login/oidc/callback` als erlaubten Callback und `https://clubman.ddev.site/login` als erlaubtes Logoutziel registrieren. Auth0 leitet den Browser zurück; `clubman.ddev.site` muss für den Browser erreichbar sein und ein vertrautes TLS-Zertifikat ausliefern. Die folgenden Werte gehören ausschließlich in die Git-ignorierte `.env.local`; `OIDC_ENABLED` erst nach geprüfter lokaler Datenbank und Einrichtung der synthetischen Identität aktivieren:

```dotenv
OIDC_ENABLED=1
OIDC_ISSUER=<Issuer-der-Testanwendung-exakt-wie-in-Discovery>
OIDC_CLIENT_ID=<Client-ID-der-Testanwendung>
OIDC_CLIENT_SECRET=<nur-lokal-gespeichertes-Test-Secret>
OIDC_REDIRECT_URI=https://clubman.ddev.site/login/oidc/callback
OIDC_POST_LOGOUT_REDIRECT_URI=https://clubman.ddev.site/login
OIDC_TOKEN_ENDPOINT_AUTH_METHOD=client_secret_basic
```

Der echte Auth0-Back-Channel ist eine Server-zu-Server-Zustellung und erreicht die lokale DDEV-Adresse nicht. DDEV wird dafür nicht öffentlich gemacht, und Plesk wird nicht als Testziel verwendet. Lokal sind Browser-Login, MFA/Recovery und RP-Logout mit dem Testclient sowie simulierte Back-Channel-Zustellung prüfbar. Ob der reale Login gelingt, muss mit diesem Client geprüft werden: Clubman verlangt `amr` mit `mfa` sowie `sid` und `sub` im ID-Token; die Testanwendung muss diese Claims liefern. Fehlen sie, den Login nicht freischalten oder die Prüfung abschwächen.

Die separaten Client-URLs, MFA-Einstellungen und Voraussetzungen für eine spätere Produktionsfreigabe stehen in der [Auth0-/Plesk-Betriebsanleitung](docs/operations/plesk-staging-ev003.md). Ein lokaler Testlauf mit simuliertem Back-Channel ist kein Nachweis der realen Provider-Zustellung.

Eine frühere lokale Bestandsprüfung vor Bereitstellung des Testzugriffs meldete DDEV `1.25.6`, PHP `8.4.28` und MySQL `8.4.13` mit Anwendungsschema `db`; zu diesem Zeitpunkt war `test` im Hostkatalog nicht sichtbar. Login-Layout und datenbankfreie OIDC-Regressionen bestanden damals mit 16 Tests und 78 Assertions. Der nachfolgende DDEV-Testzugriff und die frische Migration in `test_mysql84_rehearsal` sind im aktuellen Verifikationsnachtrag dokumentiert; Auth0-E2E und Plesk-Zugriff fanden nicht statt.

- **EV-005 – In Arbeit, Workerpfad teilweise umgesetzt:** `async_job` bleibt fachliche Statusquelle; `async_outbox` liefert den tenantgebundenen Zustellhinweis. `TransactionalOutbox` arbeitet innerhalb der Fachtransaktion, dedupliziert pro Tenant und speichert nur UUID-Referenzen. Der begrenzte Relay dispatcht an Symfony Messenger/Doctrine und begrenzt die erneute Zustellung abgelaufener Worker-Leases auf höchstens einen Dispatch je fünf Minuten. Der Processor nutzt eine fünfminütige Lease und höchstens fünf Versuche, prüft Actor-Mitgliedschaft/Rolle sowie handlerbezogene Scopes vor Ausführung und behandelt temporäre Autorisierungsfehler als Retry; explizite Verweigerungen werden terminal. `app:outbox:status` bietet jetzt auch `--format=json` mit `ok`/`degraded` und Fehler-Exitcode für fehlgeschlagene Jobs, abgelaufene Leases und veraltete Zustellungen; das ist ein abrufbarer Monitoring-Output, aber noch keine Alarmierungsintegration.
- Im früheren lokalen MariaDB-Schema `test` waren `Version20261230160000`, `Version20261230161500` und `Version20261230170000` angewendet. Der damalige DDEV-Prüflauf bestand mit 37 Tests und 166 Assertions (u. a. Lease-Wiederaufnahme, doppelte Zustellung, Retry und Rechteentzug). Die lesende Bestandsprüfung am 30.12.2026 fand im damaligen Anwendungsschema `db` ebenfalls sieben Migrationseinträge sowie `async_job`, `async_outbox` und `messenger_messages`; die Herkunft dieser Migrationen ist nicht geklärt. Diese historischen Prüfungen belegen nicht den Zustand der heutigen MySQL-Umgebung.
- EV-005 ist nicht abgenommen: Es existiert noch kein fachlicher Produktivhandler, dessen Wiederanlauf nach externem Seiteneffekt getestet wäre. „Exactly once“ ist nicht zugesichert; kein realer Versand wurde ausgeführt. Eine gesicherte Restore-Übung mit bestätigten RPO-/RTO-Werten sowie ausgereifte Metrik-/Alarmierung fehlen.
- Die Read-only-Statusabfrage `app:outbox:status --format=json` meldete im isolierten DDEV-Testschema `test` `status=ok`, null Jobs in allen vier Zuständen, null abgelaufene Leases und null veraltete Zustellungen. Das ist nur ein Momentaufnahme-Nachweis ohne konfigurierte Alarmierung und ersetzt weder fachliche Handler- noch Restoretests.
- **EV-006 – In Arbeit, UI-Shell teilweise umgesetzt:** Admin-Dashboard und Vereinsauswahl sind responsive und tastaturfokussierbar; der Workspace listet nur per Voter bestätigte Admin- und Trainervereine. Für Trainer ist die HTML-Route `/app/v/{clubId}/organization-units` ergänzt und registriert. Die Loginseite verwendet jetzt das gemeinsame Designsystem und wurde im IDE-Browser bei 375 × 812 CSS-Pixeln visuell geprüft. Eine Mitgliederportal-Route samt autorisierten Anwendungsfällen existiert noch nicht; vollständige Portalnavigation, Admin-Dashboard-/Portal-Browser- und Tastaturabnahme sowie konkrete Turbo-/Stimulus-Interaktionen fehlen. Auch die EV-003-Sicherheitsabhängigkeit bleibt offen.
- Korrektur zum Browserfeedback vom 02.01.2027: Workspace-Vereinslinks und Logout-Formulare setzen `data-turbo="false"`, damit die vollständige Dokumentnavigation einschließlich Symfony-/OIDC-Logout-Weiterleitungen ohne manuelles Neuladen abläuft. Composer-`post-install-cmd` und `post-update-cmd` rufen die Symfony-Auto-Scripts einschließlich `assets:install` auf, damit EasyAdmin-Assets auch nach einer frischen Composer-Installation bereitstehen. Der DDEV-Dashboardtest prüft sowohl den Stylesheet-Link als auch die versionierte CSS-Datei unter `public/bundles/easyadmin`; weitere Tests prüfen Vereinsnavigation und Logout-Markierung. Guard-Lauf: 110 Tests/416 Assertions. Ein erneuter interaktiver Auth0-Browserlauf nach dem Fix ist noch nicht erfolgt.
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

### Percona-Tests (historisch, blockiert)

`bin/ci-test-percona` bleibt als Guard-/Kompatibilitätsartefakt im Repository, ist aber für die lokale Entwicklung nicht vorgesehen. Es wird nicht erneut gegen das entfernte `h20292_clubman_test` ausgeführt: Der vorangegangene DDL-Fehler `3780` und der Diagnosefehler `1932` lassen den Schemazustand ungeklärt. Keine Migration, Reparatur, Bereinigung oder erneute Verbindung ohne neue ausdrückliche Betriebsfreigabe. Der spätere Produktivbetrieb auf Plesk benötigt eine separat freigegebene Kompatibilitäts- und Rolloutprüfung.

## Architektur und Status

- EasyAdmin `5.13` ist als Admin-Oberfläche registriert. Das Dashboard unter `/app/v/{clubId}/admin` erfordert eine vollständig authentifizierte persistierte Identität mit aktiver, gültiger `club_admin`-Zuordnung für exakt diesen Verein. Ein globales `ROLE_ADMIN`- oder Dev-/Test-Passwortkonto erteilt keine Tenant-Berechtigung; der Zugriff wird pro Request über `TenantContextResolver` gegen die konfigurierte Datenbank geprüft.
- `GET /api/v1/clubs/{clubId}/settings` gibt nur die Einstellungen des autorisierten Vereins aus. Anonyme API-Aufrufe erhalten `401` JSON, ein authentifiziertes Konto ohne gültige Zuordnung `403` JSON. Die API greift über `TenantSettingsRepository` mit explizitem `TenantContext` auf die konfigurierte Datenbank zu.
- Admin-Verifikation in DDEV prüft anonymen Login-Redirect, erlaubten Zugriff auf den eigenen Verein, abgewiesenen Zugriff auf fremde/unkonfigurierte Vereine und tenantgebundene Navigation. Passwortkonten bleiben ausschließlich in `APP_ENV=dev`/`test` und sind keinem Verein zugeordnet.
- `/login` bietet in Produktion ausschließlich den konfigurierten OIDC-Einstieg; er bleibt deaktiviert, solange `OIDC_ENABLED` nicht explizit aktiviert und vollständig konfiguriert ist. In `APP_ENV=dev` und `APP_ENV=test` können weiterhin getrennte In-Memory-Testkonten für Controller-Tests verwendet werden; diese Konten besitzen keine persistenten Vereinsrechte und sind kein Produktions-Fallback.
- `App\Identity\Domain\User` ist die persistierte OIDC-Identität. `IdentityAccountUserProvider` lädt Kontostatus und Sessionrevision direkt aus der konfigurierten Datenbank und prüft OIDC-Sessionbindungen bei Folgeanfragen. `app:user:create-admin` legt nach geprüfter Migration Tenant, `tenant_settings`-Grunddatensatz und `club_admin`-Zuordnung für ein exakt identifiziertes Konto an; es speichert kein Passwort. Die laufende OIDC-/MFA- und `sid`-Integration ersetzt weder Auth0-E2E-Abnahme noch allgemeine rollen-/scopebasierte Voter. Produktionslogin und reale Nutzer sind nicht freigegeben.
- `src/`: modulare Symfony-Anwendung (Identity, Mandanten, Organisation und später Fachmodule)
- `migrations/`: versioniertes DDL; MariaDB ist die ursprüngliche Qualifizierungsbaseline, die aktuelle DDEV-MySQL-8.4-Konfiguration wurde separat geprüft
- `templates/`, `assets/`: Twig, Symfony UX, AssetMapper
- `tests/`: PHPUnit-Unit-, Kernel- und Integrationstests für die qualifizierte Datenbankplattform
- `.ddev/`: bestehende DDEV-Umgebung; die aktuell eingelesene Konfiguration meldet PHP 8.4 und MySQL 8.4

`ddev describe` bestätigt `https://clubman.ddev.site`, PHP `8.4.28`, Docroot `public` und MySQL `8.4.13`. Der reguläre Guard bestätigt das aktive Testschema `test`; zusätzlich bestand die frische Migration in `test_mysql84_rehearsal` mit 11/11 Migrationen und 109 Tests/404 Assertions. Das Anwendungsschema `db` war bei beiden Läufen kein Ziel.

Release 0 wird abhängigkeitsgesteuert über `EV-001` bis `EV-006` umgesetzt. Ein Ticket gilt erst nach erfüllten Akzeptanzkriterien und tatsächlich ausgeführten Tests als abgeschlossen. OIDC-Provider, MFA-Recovery, öffentlich erreichbarer Back-Channel-Callback, Security-Review und rechtliche Aufbewahrungsregeln bleiben dokumentierte Freigabepunkte; es gibt keinen produktiven lokalen Authentifizierungsbypass. `EV-007` bis `EV-014` wurden wegen der offenen Release-0-Abnahmen noch nicht begonnen.
