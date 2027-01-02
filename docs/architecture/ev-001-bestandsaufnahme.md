# EV-001 – Bestandsaufnahme und Architekturplan

Ursprüngliche Bestandsaufnahme: 28. Dezember 2026 · Aktualisierung: 2. Januar 2027

## Anforderungsanalyse und Konflikte

- Das Lastenheft 0.2 beschreibt den fachlichen MVP für Personen/Mitgliedschaften, Organisation, Finanzen, Termine, Kommunikation und Portal; Rollen und Datenzugriffe müssen mindestens nach Verein, Gruppe, Aktion und Gültigkeit begrenzt werden. Es kennzeichnet quantitative Ziele und SaaS-Ausprägung als Vorschläge bzw. offene Annahmen.
- Das Pflichtenheft 0.2 und der Backlog legen Symfony/PHP, Doctrine und MariaDB fest. Die Vorgaben dieser Projektanweisung präzisieren Symfony 7.4/PHP 8.4 und verbieten PostgreSQL.
- EV-001 im Backlog schlägt Nginx/PHP-FPM und Docker vor. Prompt 0.3 priorisiert die vorhandene DDEV-Umgebung; daher bleibt Apache-FPM bestehen und es wurde keine Compose-Datei oder zusätzliche lokale Infrastruktur angelegt. GitHub Actions wurde später gewählt; der vom Auftraggeber geteilte Lauf `#2` für `043bba4` war erfolgreich.
- Die vorgefundene DDEV-Webserver-Konfiguration ist `apache-fpm`, nicht Nginx. Diese bestehende Konfiguration wurde nicht umgestellt. `public/` ist bereits Document Root.
- Vor der Korrektur verwendeten Testkonfigurationen einen PostgreSQL-Fallback. `DATABASE_URL` hat keinen PostgreSQL-Standard mehr; im Testmodus verwendet Doctrine `TEST_DATABASE_URL`. `bin/ci-test` prüft `APP_ENV=test`, das erwartete `test`- beziehungsweise `test_<suffix>`-Schema und MariaDB oder MySQL 8.4, bevor es Migrationen oder PHPUnit ausführt.
- Das Git-Repository ist auf Branch `main`; GitHub Actions ist als CI-Anbieter eingerichtet. Der erste erfolgreiche Lauf für `043bba4` schließt den CI-Akzeptanzpunkt von EV-001.

## Tatsächlich geprüfte lokale Umgebung

| Merkmal | Ergebnis |
| --- | --- |
| Projektverzeichnis | `/Users/eckhardbecker/httpdocs/clubman` |
| DDEV-Projekt / URL | `clubman`; `https://clubman.ddev.site` (DDEV-primäre URL) |
| DDEV | `v1.25.6`; Web- und DB-Dienst laufen |
| Webserver / Document Root | `apache-fpm` / `public` |
| PHP im Webcontainer | `8.4.28`; `pdo_mysql`, `intl`, `mbstring`, `openssl`, `sodium`, `xml`, `zip`, `gd` u. a. vorhanden |
| Datenbank | MySQL `8.4.13`; DDEV-Service `db`; Anwendungsschema `db` (in dieser Arbeit nicht verändert) |
| Datenbestand | Historisch wurden sechs Tabellen lesend erfasst. Eine Read-only-Prüfung am 30.12.2026 zeigte in `db` sieben Migrationen bis `Version20261230170000` sowie die Tabellen `async_job`, `async_outbox` und `messenger_messages` (Erstellungszeit `16:01:34`); Herkunft nicht geklärt. |
| Testziel | Reguläres DDEV-Schema `test`; zusätzlich frisch migriertes, isoliertes Schema `test_mysql84` für MySQL-8.4-Qualifizierung. |
| Vorhandene Anwendung | Composer-Projekt, `composer.lock`, `bin/console`, Symfony 7.4.27, Doctrine ORM/DBAL/Migrations, Twig, AssetMapper, UX vorhanden. |
| DDEV-Konfiguration | Bestehende `.ddev/config.yaml` bewahrt; kein `ddev config` und keine Versionsänderung. Nach Mutagen-Timeouts erfolgte ein vom Auftraggeber freigegebener Neustart; danach synchronisierten die Dateien wieder. |

Nicht protokolliert werden Zugangsdaten. Nach Ergänzung der fehlenden Apache-Rewrite-Regeln in `public/.htaccess` antworten `/health/live` mit `{"status":"ok"}` und `/health/ready` mit `{"status":"ready"}` über die DDEV-URL im Browser. Der installierte DDEV-Mailpit-Dienst wird nicht zum Versand externer Nachrichten genutzt.

## Zielarchitektur und Modulgrenzen

Modularer Symfony-Monolith mit gemeinsamem Application-Code für Web/API und Worker. Controller bleiben dünn; Regeln liegen in typisierten Application-/Domain-Diensten; Persistenz, OIDC und Objekt-/Mailadapter liegen in Infrastructure. Web und spätere REST-Endpunkte verwenden dieselben Use Cases.

| Modul | Zuständigkeit / Grenze |
| --- | --- |
| `Identity` | Externe Identität, Konten, Anmeldung und Authenticator; keine Vereinsmitgliedschaft. |
| `Organisation` | Tenant, Abteilungen/Mannschaften/Kurse und deren Hierarchie. |
| `Membership` | Personenakte, Vereinsmitgliedschaft, Eintritt/Austritt, Gruppenmitgliedschaften und Vertretung. |
| `Finance` | Tarife, Forderungen, Zahlungen und Exporte; centbasierte Beträge. |
| `Planning` | Termine, Serien, Ressourcen, Zu-/Absagen und Anwesenheit. |
| `Communication` | Freigegebene Zielgruppen, Nachrichten, E-Mail-Adapter und Veröffentlichungsworkflow. |
| `Portal` | Eigene/vertretungsberechtigte Projektionen, getrennt von internen Verwaltungsansichten. |
| `Administration` | Tenant-Einstellungen, Audit-/Datenschutzverwaltung und freigegebene Systemaktionen. |
| `Integration` | Spätere API-/Verbands-/Zahlungsadapter; keine Duplikation fachlicher Services. |
| `Shared` | Tenant-Kontext, Autorisierung, Clock, UUID/Money, Fehlerformat und technische Querschnittsdienste. |

Global ohne `tenant_id` sind nur bewusst globale Tabellen, etwa `tenant` als Tenant-Verzeichnis und `identity_account` als globale OIDC-Identität. Jede fachliche Tenant-Tabelle trägt `tenant_id NOT NULL`; zusammengesetzte Tenant-FKs schützen die Datenbankgrenze zusätzlich zur Autorisierung. Rollen-/Rechteprüfung bleibt serverseitig und deny-by-default.

## Release-0-Abhängigkeiten EV-001–EV-006

| Ticket | Umfang | Vorgänger / Reihenfolge |
| --- | --- | --- |
| EV-001 | Symfony-/Composer-Grundsystem, DDEV/MariaDB, Health-/Readiness-Grundlage | Startticket; bestehende DDEV-Basis verwenden |
| EV-002 | Tenant-Grundlage, TenantContext/Scope und Tenant-gebundene Datenzugriffe | EV-001 |
| EV-003 | Security, Identität, Rollen/Voters und OIDC-Schnittstelle | EV-002 |
| EV-004 | Audit, private Dateiablage/Quarantäne und Zugriffsschutz | EV-002, EV-003 |
| EV-005 | Outbox/Job-Modell, Messenger-Zustellung und Retry/Failure-Verhalten | EV-001, EV-002 |
| EV-006 | Twig/UX-Designsystem, Admin-/Portal-Shell und Navigation | EV-003 |

Damit kann EV-004 und EV-006 nach EV-003, und EV-005 nach EV-002 unabhängig weiterlaufen; Release 1 startet erst nach technischer Abnahme des Release 0.

## Offene Entscheidungen vor den abhängigen Tickets

- Der Auftraggeber bestätigte später eine Auth0-Regular-Web-Application mit verpflichtender MFA und verfügbarem Back-Channel Logout. Das ist eine Betreiberangabe, keine nachgewiesene Tenantkonfiguration; Auth0 stellt Back-Channel Logout nur in Enterprise-Plänen bereit. Client-ID/Secret, Discovery, Callback-URLs, Recovery-Verhalten, Subscription und öffentlicher Testhost sind nicht verifiziert. Keycloak ist nicht implementiert.
- SaaS-/Mandantenbetriebsmodell ist im Lastenheft ausdrücklich offen; Tenant-Isolation wird unabhängig davon verbindlich umgesetzt.
- Retentions-/Löschfristen, steuerliche Beitragsregeln, finale Finanzprozesse und Datenschutzfreigaben benötigen Vereinsfach-/Datenschutzabnahme vor den jeweiligen MVP-Tickets.
- GitHub Actions ist eingerichtet; die vom Auftraggeber bestätigten Läufe für EV-001 und EV-002 waren erfolgreich.
- Die Geschäftsentscheidung zu Tenant-Slugänderungen und Aufbewahrung globaler Identitäten ist vor produktiver Kontoverwaltung zu bestätigen.
- Entscheidung vom 30.12.2026: Mitgliedschafts- und Rollendaten gelten am lokalen Kalendertag der Vereinszeitzone; ist die Zeitzone nicht gesetzt, gilt UTC. Ungültige Zeitzonen und fehlende Einstellungsdatensätze führen zur Zugriffsverweigerung.

## EV-001-Arbeitsstand

- Symfony 7.4 / PHP 8.4 und vorhandene DDEV-Konfiguration bleiben erhalten; `symfony/yaml` wurde für den startfähigen Symfony-Kernel ergänzt. `public/.htaccess` stellt das Apache-Routing zum Frontcontroller bereit; `.ddev/config.yaml` wurde nicht geändert.
- In der ursprünglichen MariaDB-Baseline war Doctrine auf die erkannte MariaDB-Version konfiguriert und PHPUnit auf das DDEV-`test`-Schema gerichtet. Die aktuelle DDEV-MySQL-8.4-Konfiguration und den frischen Testlauf dokumentiert der Nachtrag am Dateiende.
- Liveness (`/health/live`) ist datenbankunabhängig; Readiness (`/health/ready`) prüft die konfigurierte Datenbankverbindung und gibt bei Fehlern nur `503`/`unavailable` zurück.
- Versionierte Basismigration und ER-Diagramm/Datenwörterbuch sind dokumentiert; `Version20261228160000` wurde ausschließlich auf `test` ausgeführt. Bei der ersten Prüfung enthielt `db` keine Tabellen; später wurden dort lesend sechs vorhandene Tabellen bestätigt. Das Schema `db` wurde nicht migriert.
- Verifikation: PHPUnit `4` Tests / `15` Assertions; PHPStan auf vier geänderten PHP-Dateien fehlerfrei; Container- und Twig-Lint erfolgreich; AssetMapper mit `11` Assets kompiliert; `composer audit` ohne Advisories.
- Historischer Stand dieser Bestandsaufnahme: EV-001 war wegen des damals offenen CI-Providers und PostgreSQL-Testfallbacks noch `In Arbeit`; beide Punkte sind inzwischen behoben.
- GitHub Actions ist für den Commit `043bba4` erfolgreich gelaufen. Die separate aktuelle Abnahme und der EV-002-Status stehen im folgenden Abschnitt.

## Technische Abnahme EV-001/EV-002 und Arbeitsstand EV-003 (30.12.2026)

### EV-001 – abgeschlossen

- Der vom Auftraggeber geteilte GitHub Actions-Lauf `first commit #2` für Commit `043bba4` war erfolgreich. Der Lauf nutzte ein isoliertes DDEV-Projekt mit MariaDB `11.8`, installierte `composer.lock`, bestand Container-, Twig- und YAML-Lint, PHPStan Level 0 sowie `composer audit` und migrierte das Schema `test`.
- Die GitHub-Tests bestanden mit 13 Tests und 54 Assertions. Das Anwendungsschema `db` wurde nicht migriert.

### EV-002 – abgeschlossen

- `TenantContextResolver` akzeptiert ausschließlich persistierte `Identity\Domain\User`-Konten und löst die angeforderte UUID über die aktive Mitgliedschaft und eine aktuell gültige `club_admin`-Rolle auf. Der Resolver prüft die Gültigkeitsintervalle pro Anfrage, damit Widerrufe ab der nächsten Anfrage wirken.
- Admin-Dashboard und `GET /api/v1/clubs/{clubId}/settings` verwenden denselben expliziten Tenant-Kontext. Anonyme API-Aufrufe erhalten `401` JSON; fehlende, fremde, widerrufene oder abgelaufene Zuordnungen erhalten `403`. Dev-/Test-Passwortkonten erhalten keine Tenant-Zuordnung.
- `tenant_settings` enthält pro Tenant eine Zeitzone, Währung und einen Geschäftsjahresbeginn; diese Fachwerte bleiben bis zur Vereinskonfiguration `NULL`. Die Migration `Version20261229170600` legt Einträge für vorhandene Tenants im jeweiligen Ziel an; sie wurde ausschließlich in isolierten DDEV-Testschemata ausgeführt.
- A/B-Integrationstests prüfen Dashboard, REST, DBAL-Repository und ungültige Rechte. Ein zusätzlicher WebTestCase bestätigt die Wirkung von Mitgliedschaftswiderruf und Rollenablauf auf Folgeanfragen derselben Testsitzung; er simuliert die Anmeldung und beweist keinen OIDC-Login. Der bestehende zusammengesetzte Organisations-FK-Negativtest blieb erhalten. Die Zeitzonenregel wird um Mitternacht und bei Sommerzeit mit einer Testuhr geprüft. DDEV: Migration erfolgreich; zuletzt 20 PHPUnit-Tests / 104 Assertions, Container-/Twig-/YAML-Lint und PHPStan Level 0 bestanden.
- Der Auftraggeber bestätigte den erfolgreichen GitHub-Actions-Lauf `52739172623` für `62e9a3ce`; die Warnung zu Node.js 20 betrifft `actions/checkout@v4`. Das nachträglich ergänzte Upgradeprüfskript war nicht Teil dieses CI-Laufs.
- Die Upgradeprüfung in den isolierten DDEV-Testschemata `test_ev002_upgrade` und `test_ev002_upgrade_2` bestand mit zwei vor der Migration vorhandenen synthetischen Vereinen und deren Beziehungen; Datenbestand und Settings-Backfill wurden verglichen. Widerruf beim Identitätsanbieter, produktiver Login und Session-/Logout-Regeln sind vor realer Nutzung im Rahmen von EV-003 zu lösen und zu testen.

### EV-003 – OIDC-/MFA-Teil umgesetzt, Sicherheitsabnahme offen

- Voraussetzung EV-002 ist abgeschlossen. Die Migration `Version20261230152900` erweitert die tenantgebundene Rolle um `trainer` und ergänzt `tenant_account_role_scope`; zusammengesetzte Fremdschlüssel binden Rolle und Organisationseinheit an denselben Tenant. Sie ist im geschützten DDEV-Testschema `test` angewendet. Die spätere Read-only-Prüfung zeigt sie auch in `db` mit Zeitstempel `16:01:34`; die Ausführung dort ist nicht zugeordnet und wurde nicht verändert.
- `OrganizationUnitScopeResolver` prüft pro Anfrage eine persistierte Identität, aktive und gültige Mitgliedschaft, Trainerrolle, Vereinszeitzone sowie aktuell gültigen Organisationseinheiten-Scope. `GET /api/v1/clubs/{clubId}/organization-units` liefert nur zugewiesene Einheiten; anonyme Requests erhalten `401`, fehlende, fremde oder abgelaufene Rechte `403`. Das ist ein begrenzter Trainer-Use-Case, kein vollständiger Voter-/Permission-Service und keine allgemeine Berechtigung für weitere Fachobjekte.
- A/B-Webtests prüfen die eigene Gruppe, fremde Gruppe, Ablauf des Scopes und Mitgliedschaftswiderruf auf Folgeanfragen derselben Testsitzung; ein MariaDB-Test weist den tenantübergreifenden Fremd-Tenant-FK nach. `ddev exec env APP_ENV=test bash bin/ci-test` bestand mit 23 Tests und 116 Assertions. Container-, Twig- und YAML-Lint, PHPStan Level 0, Composer Audit und `git diff --check` bestanden ebenfalls. Für diesen lokalen Arbeitsstand liegt noch kein GitHub-Actions-Lauf vor.
- `OidcAuthorizationFlow` und `OidcAuthenticator` implementieren den Authorization-Code-Flow mit einmaligem `state`, `nonce`, PKCE `S256` und fünfminütigem Requestfenster. `FacileOidcProviderClient` nutzt Discovery, HTTPS-Endpunkte, JWKS und die etablierte Facile/Jose-Verifikation; `OidcClaimsPolicy` prüft exakt konfigurierten Issuer, `aud`/`azp`, Ablauf/Alter, Nonce, `sub`, `sid` und zwingendes `amr=mfa`. Es werden nur `openid`-Scopes angefordert und keine Rollen aus Provider-Claims übernommen. Ein Konto muss vorher exakt per Issuer-/Subject-Paar provisioniert sein.
- `OidcApplicationSessionRegistry` speichert die Verknüpfung von Provider-`sid` und App-Session nur über einen HMAC-Hash mit `kernel.secret`; bei jeder Sessionerneuerung prüft `IdentityAccountUserProvider` den Widerrufsstatus direkt in MariaDB. Der Back-Channel-Endpoint akzeptiert ausschließlich POST-Formdaten, verifiziert das signierte Logout-Token gegen dynamische JWKS und validiert die Event-/Claimregeln. Er sperrt innerhalb derselben Transaktion die per Issuer-/Subject-Index gefundene und bytegenau bestätigte Identität, schreibt den `jti`-Tombstone und widerruft die passende Provider-`sid`-Session; damit wird Logout gegen eine gleichzeitige Sessionregistrierung serialisiert. `200` bestätigt die Verarbeitung; Replay wird idempotent beantwortet, und der widerrufene `sid` kann nicht nachträglich registriert werden. Die Session wird bei ihrer nächsten Anfrage abgewiesen, nicht vor einer bereits laufenden Anfrage.
- Der Front-Channel-Logout verwendet den gespeicherten `sid` als Auth0-`logout_hint` sowie die konfigurierte `post_logout_redirect_uri`; bei fehlendem Provider-Endpunkt bleibt lokaler Logout möglich. Auth0 liefert laut Dokumentation `sid` und `sub`; der Client verlangt beide im Login und `sid`/`sub` im Logout-Token. Die Callback-Adresse für Back-Channel muss öffentlich via HTTPS erreichbar sein; die DDEV-Domain ist dafür nicht geeignet.
- Die lokale Testsuite besteht im MariaDB-Testschema `test` mit 78 Tests und 260 Assertions bis `Version20261231123000`; sie deckt signierte RSA/JWKS- und ungültige Signaturfälle, MFA-/Claim-Negativfälle, einmalige Callbackverarbeitung, exakte Sessionregistrierung, selektiven `sid`-Widerruf, Replay, Tombstone-Registrierung und konkurrierende Logout-/Sessionregistrierung ab. Container-, YAML-/Twig-Lint, PHPStan Level 0, Composer Audit und staged/unstaged `git diff --check` bestanden. Im Anwendungsschema `db` wurde keine Migration ausgeführt; ein GitHub-Actions-Lauf für diesen Stand existiert nicht.
- Für `clubman.diversworld.eu` bestätigt die später vom Auftraggeber geteilte TLS-Ausgabe ein passendes Zertifikat für `*.diversworld.eu`. Die Plesk-CLI zeigte Commit `62e9a3c`, PHP `8.4.12`, Symfony `7.4.28` und lokale Änderungen an `.env`, `composer.lock` und `config/reference.php`; der spätere OIDC-Code ist in diesem Checkout nicht nachgewiesen. Die bisherige Anwendung nutzte MySQL `5.7.44` mit sieben Tabellen. Der vom Auftraggeber gewünschte neue Server meldet Percona `8.0.26-16`; für `h20292_clubman_test` zeigte die geteilte Katalogabfrage null sichtbare Tabellen und der Auftraggeber bestätigte die ausschließliche Testnutzung. SSH-Tunnel und eine lesende Anmeldung aus DDEV wurden bestätigt; der neue Percona-Guard, Migration und Testsuite sind noch nicht ausgeführt. Doctrine ist über `DATABASE_URL` installationsbezogen konfigurierbar; MySQL-/Percona-Kompatibilität ist daher nicht nachgewiesen. Auth0 ist laut Auftraggeber eingerichtet und ein Tenant-Admin provisioniert; die ausführende Datenbank des Befehls ist nicht nachgewiesen. Auth0-E2E, MFA-Claims und Back-Channel-Zustellung sind nicht abgenommen. Eine lokale Passwort-/MFA-Alternative mit Recovery fehlt. EV-003 ist nicht abgeschlossen und nicht für reale Nutzer freigegeben. Betreiberaktionen: `docs/operations/plesk-staging-ev003.md`.

### EV-004 bis EV-006 – Betriebs- und Oberflächenarbeit

- EV-004 ist in Arbeit; der Provisionierungs-Admin-Grant wird innerhalb der Tenant-Transaktion strukturiert auditiert und die Migration wurde auf dem lokalen MySQL-8.4-Testziel frisch angewendet. Vollständige Rollenwechsel-/Widerrufsauditierung, Runtime-DB-Rechte ohne `UPDATE`/`DELETE`, Auditansicht sowie Quarantäne, Scan, privater S3-Adapter und tenantgebundener Download-Voter sind weiterhin offen.
- EV-005 bleibt in Arbeit. `OutboxRelay` dispatcht fällige Tenant-Jobs an den Doctrine-Messenger-Transport; `OutboxJobProcessor` beansprucht Jobs mit fünfminütiger Lease, prüft aktuelle Actor-Zuordnung sowie handlerbezogene Berechtigung und führt Retry-/Failure-Übergänge aus. `OutboxStatusCommand` liefert aggregierte Jobzahlen, abgelaufene Leases und erneut zuzustellende Jobs. PHPUnit in DDEV: 35 Tests, 156 Assertions; abgedeckt sind Relay, Doppellieferung, Lease-Wiederaufnahme, Retry und Rechte-/Scope-Ablehnung.
- Für EV-005 fehlt ein konkreter produktiver Fachhandler. Daher sind Wiederholung nach externem Seiteneffekt und fachliche Idempotenz nicht nachgewiesen; „exactly once“ wird nicht behauptet. Es gab keinen echten Versand. Backup-/Restore-Übung sowie freigegebene und gemessene RPO-/RTO-Werte fehlen.
- EV-006 ist in Arbeit. Das Admin-Dashboard besitzt ein responsives Kartenlayout und sichtbare Fokusgestaltung; für das Portal existiert ein Twig-Shell mit Skip-Link. Die Dashboard-Route ist tenantgebunden serverseitig geschützt. Das Loginlayout wurde bei 375 × 812 CSS-Pixeln visuell geprüft; eine nutzbare Portalroute/-navigation, rollenbasierte Modulnavigation, konkrete Turbo-/Stimulus-Interaktionen und die 375-px-/Tastatur-/Screenreader-Abnahme von Admin und Portal fehlen. EV-006 bleibt wegen EV-003 offen.
- Die Änderungen für EV-005/006 liegen nur lokal; ein GitHub-Actions-Lauf für diesen Stand ist noch nicht vorhanden. In diesem Arbeitsschritt wurde die DDEV-Konfiguration nicht geändert; eine bereits vorhandene Arbeitsbaumänderung an `.ddev/config.yaml` blieb unberührt. Das Anwendungsschema `db` wurde nicht migriert.

## Nachtrag zur lokalen DDEV-Qualifizierung (02.01.2027)

- Die lokale Verbindung verwendet MySQL `8.4.13`. Das zuvor fehlende `test_mysql84_rehearsal` wurde lesend als nicht vorhanden bestätigt und anschließend leer im bestehenden DDEV-Datenbankdienst angelegt. Das vorhandene DDEV-Konto `db` erhielt schema-lokale Rechte auf `test_mysql84_rehearsal`; Rechte auf `db`, `test` und das bereits vorhandene `test_mysql84` wurden nicht verändert.
- Der guarded Lauf gegen `test_mysql84_rehearsal` führte alle 11 Migrationen frisch aus (20 SQL-Anweisungen) und bestand anschließend mit 109 PHPUnit-Tests/404 Assertions. `.env.test.local` wurde anschließend auf das reguläre `test` zurückgestellt. Es erfolgte keine Migration gegen Anwendungsschema `db` und kein Zugriff auf das entfernte Percona-Schema.
- Die Umgebungsdateien sind auf `.env`, `.env.local`, `.env.test` und `.env.test.local` begrenzt; `.env.dev` sowie ungenutzte Legacy-Datenbank-/Mailer-Variablen wurden entfernt. Secrets bleiben in ignorierten lokalen Overrides.
- EV-003 bleibt offen: keine echte Auth0-E2E-/Back-Channel-Abnahme, keine lokale Passwort-/MFA-Alternative mit Recovery und keine vollständige Rollen-/Scope-Abdeckung. EV-004 bis EV-006 bleiben wegen der in den Ticketnotizen genannten Audit-/Datei-, Worker-/Restore- und Portal-/Browserabnahmen in Arbeit. EV-007 bis EV-014 sind bis zur Release-0-Abnahme nicht begonnen.
