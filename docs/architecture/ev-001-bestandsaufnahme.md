# EV-001 – Bestandsaufnahme und Architekturplan

Ursprüngliche Bestandsaufnahme: 28. Dezember 2026 · Aktualisierung: 30. Dezember 2026

## Anforderungsanalyse und Konflikte

- Das Lastenheft 0.2 beschreibt den fachlichen MVP für Personen/Mitgliedschaften, Organisation, Finanzen, Termine, Kommunikation und Portal; Rollen und Datenzugriffe müssen mindestens nach Verein, Gruppe, Aktion und Gültigkeit begrenzt werden. Es kennzeichnet quantitative Ziele und SaaS-Ausprägung als Vorschläge bzw. offene Annahmen.
- Das Pflichtenheft 0.2 und der Backlog legen Symfony/PHP, Doctrine und MariaDB fest. Die Vorgaben dieser Projektanweisung präzisieren Symfony 7.4/PHP 8.4 und verbieten PostgreSQL.
- EV-001 im Backlog schlägt Nginx/PHP-FPM und Docker vor. Prompt 0.3 priorisiert die vorhandene DDEV-Umgebung; daher bleibt Apache-FPM bestehen und es wurde keine Compose-Datei oder zusätzliche lokale Infrastruktur angelegt. GitHub Actions wurde später gewählt; der vom Auftraggeber geteilte Lauf `#2` für `043bba4` war erfolgreich.
- Die vorgefundene DDEV-Webserver-Konfiguration ist `apache-fpm`, nicht Nginx. Diese bestehende Konfiguration wurde nicht umgestellt. `public/` ist bereits Document Root.
- Vor der Korrektur verwendeten Testkonfigurationen einen PostgreSQL-Fallback. `DATABASE_URL` hat keinen PostgreSQL-Standard mehr; im Testmodus verwendet Doctrine `MARIADB_TEST_URL`. `bin/ci-test` prüft `APP_ENV=test`, MariaDB und `DATABASE() = test`, bevor es Migrationen oder PHPUnit ausführt.
- Das Git-Repository ist auf Branch `main`; GitHub Actions ist als CI-Anbieter eingerichtet. Der erste erfolgreiche Lauf für `043bba4` schließt den CI-Akzeptanzpunkt von EV-001.

## Tatsächlich geprüfte lokale Umgebung

| Merkmal | Ergebnis |
| --- | --- |
| Projektverzeichnis | `/Users/eckhardbecker/httpdocs/clubman` |
| DDEV-Projekt / URL | `clubman`; `https://clubman.ddev.site` (DDEV-primäre URL) |
| DDEV | `v1.25.6`; Web- und DB-Dienst laufen |
| Webserver / Document Root | `apache-fpm` / `public` |
| PHP im Webcontainer | `8.4.28`; `pdo_mysql`, `intl`, `mbstring`, `openssl`, `sodium`, `xml`, `zip`, `gd` u. a. vorhanden |
| Datenbank | MariaDB `11.8.9-MariaDB-ubu2404-log`; DDEV-Service `db`; Anwendungsschema `db` |
| Datenbestand | Bei der ersten Prüfung keine Tabellen, bei einer späteren lesenden Nachprüfung sechs vorhandene Tabellen im Anwendungsschema `db`; dort wurde keine Migration ausgeführt. |
| Testziel | DDEV-Schema `test`, Verbindung vom Webcontainer geprüft; Tests/Migrationen werden explizit dorthin gerichtet. |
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

- OIDC-Anbieter, Client-Konfiguration, privilegierte Rollen/MFA-Verifikation und Logout-Policy vor EV-003/Produktivnutzung.
- SaaS-/Mandantenbetriebsmodell ist im Lastenheft ausdrücklich offen; Tenant-Isolation wird unabhängig davon verbindlich umgesetzt.
- Retentions-/Löschfristen, steuerliche Beitragsregeln, finale Finanzprozesse und Datenschutzfreigaben benötigen Vereinsfach-/Datenschutzabnahme vor den jeweiligen MVP-Tickets.
- GitHub Actions ist eingerichtet und der erste Lauf für EV-001 war erfolgreich; EV-002-Änderungen benötigen vor dem nächsten Ticket Review und CI für den neuen Stand.
- Die Geschäftsentscheidung zu Tenant-Slugänderungen und Aufbewahrung globaler Identitäten ist vor produktiver Kontoverwaltung zu bestätigen.
- Entscheidung vom 30.12.2026: Mitgliedschafts- und Rollendaten gelten am lokalen Kalendertag der Vereinszeitzone; ist die Zeitzone nicht gesetzt, gilt UTC. Ungültige Zeitzonen und fehlende Einstellungsdatensätze führen zur Zugriffsverweigerung.

## EV-001-Arbeitsstand

- Symfony 7.4 / PHP 8.4 und vorhandene DDEV-Konfiguration bleiben erhalten; `symfony/yaml` wurde für den startfähigen Symfony-Kernel ergänzt. `public/.htaccess` stellt das Apache-Routing zum Frontcontroller bereit; `.ddev/config.yaml` wurde nicht geändert.
- Doctrine ist für die erkannte MariaDB-Version konfiguriert. PHPUnit verwendet explizit DDEVs isoliertes `test`-Schema.
- Liveness (`/health/live`) ist datenbankunabhängig; Readiness (`/health/ready`) prüft MariaDB und gibt bei Fehlern nur `503`/`unavailable` zurück.
- Versionierte Basismigration und ER-Diagramm/Datenwörterbuch sind dokumentiert; `Version20261228160000` wurde ausschließlich auf `test` ausgeführt. Bei der ersten Prüfung enthielt `db` keine Tabellen; später wurden dort lesend sechs vorhandene Tabellen bestätigt. Das Schema `db` wurde nicht migriert.
- Verifikation: PHPUnit `4` Tests / `15` Assertions; PHPStan auf vier geänderten PHP-Dateien fehlerfrei; Container- und Twig-Lint erfolgreich; AssetMapper mit `11` Assets kompiliert; `composer audit` ohne Advisories.
- Historischer Stand dieser Bestandsaufnahme: EV-001 war wegen des damals offenen CI-Providers und PostgreSQL-Testfallbacks noch `In Arbeit`; beide Punkte sind inzwischen behoben.
- GitHub Actions ist für den Commit `043bba4` erfolgreich gelaufen. Die separate aktuelle Abnahme und der EV-002-Status stehen im folgenden Abschnitt.

## Technische Abnahme EV-001 und Arbeitsstand EV-002 (29.12.2026)

### EV-001 – abgeschlossen

- Der vom Auftraggeber geteilte GitHub Actions-Lauf `first commit #2` für Commit `043bba4` war erfolgreich. Der Lauf nutzte ein isoliertes DDEV-Projekt mit MariaDB `11.8`, installierte `composer.lock`, bestand Container-, Twig- und YAML-Lint, PHPStan Level 0 sowie `composer audit` und migrierte das Schema `test`.
- Die GitHub-Tests bestanden mit 13 Tests und 54 Assertions. Das Anwendungsschema `db` wurde nicht migriert.

### EV-002 – in Arbeit, lokale Akzeptanztests bestanden

- `TenantContextResolver` akzeptiert ausschließlich persistierte `Identity\Domain\User`-Konten und löst die angeforderte UUID über die aktive Mitgliedschaft und eine aktuell gültige `club_admin`-Rolle auf. Der Resolver prüft die Gültigkeitsintervalle pro Anfrage, damit Widerrufe ab der nächsten Anfrage wirken.
- Admin-Dashboard und `GET /api/v1/clubs/{clubId}/settings` verwenden denselben expliziten Tenant-Kontext. Anonyme API-Aufrufe erhalten `401` JSON; fehlende, fremde, widerrufene oder abgelaufene Zuordnungen erhalten `403`. Dev-/Test-Passwortkonten erhalten keine Tenant-Zuordnung.
- `tenant_settings` enthält pro Tenant eine Zeitzone, Währung und einen Geschäftsjahresbeginn; diese Fachwerte bleiben bis zur Vereinskonfiguration `NULL`. Die Migration `Version20261229170600` legt Einträge für vorhandene Tenants im jeweiligen Ziel an; die Testausführung erfolgte nur im DDEV-Schema `test`.
- A/B-Integrationstests prüfen Dashboard, REST, DBAL-Repository und ungültige Rechte. Ein zusätzlicher WebTestCase bestätigt die Wirkung von Mitgliedschaftswiderruf und Rollenablauf auf Folgeanfragen derselben Testsitzung; er simuliert die Anmeldung und beweist keinen OIDC-Login. Der bestehende zusammengesetzte Organisations-FK-Negativtest blieb erhalten. Die Zeitzonenregel wird um Mitternacht und bei Sommerzeit mit einer Testuhr geprüft. DDEV: Migration erfolgreich; zuletzt 20 PHPUnit-Tests / 104 Assertions, Container-/Twig-/YAML-Lint und PHPStan Level 0 bestanden.
- Für EV-002 stehen der GitHub-CI-Lauf und die Abnahme der Migration mit bestehenden synthetischen Tenants aus; danach folgt EV-003. OIDC-Authenticator, MFA und vollständige rollen-/scopebasierte Voter bleiben EV-003-Freigabepunkte.
- Review offen: Die Migration mit bestehenden synthetischen Tenants ist noch nicht abgenommen. Widerruf beim Identitätsanbieter, produktiver Login und Session-/Logout-Regeln sind vor realer Nutzung im Rahmen von EV-003 zu lösen und zu testen.
