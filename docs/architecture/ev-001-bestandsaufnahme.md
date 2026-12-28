# EV-001 – Bestandsaufnahme und Architekturplan

Stand: 28. Dezember 2026

## Anforderungsanalyse und Konflikte

- Das Lastenheft 0.2 beschreibt den fachlichen MVP für Personen/Mitgliedschaften, Organisation, Finanzen, Termine, Kommunikation und Portal; Rollen und Datenzugriffe müssen mindestens nach Verein, Gruppe, Aktion und Gültigkeit begrenzt werden. Es kennzeichnet quantitative Ziele und SaaS-Ausprägung als Vorschläge bzw. offene Annahmen.
- Das Pflichtenheft 0.2 und der Backlog legen Symfony/PHP, Doctrine und MariaDB fest. Die Vorgaben dieser Projektanweisung präzisieren Symfony 7.4/PHP 8.4 und verbieten PostgreSQL.
- Der ältere Docker-/Compose-Vorschlag im Pflichtenheft/Backlog widerspricht der bestehenden DDEV-Vorgabe. DDEV hat Vorrang; es wurde keine Compose-Datei oder zusätzliche lokale Infrastruktur angelegt.
- Die vorgefundene DDEV-Webserver-Konfiguration ist `apache-fpm`, nicht Nginx. Diese bestehende Konfiguration wurde nicht umgestellt. `public/` ist bereits Document Root.
- Vor der Korrektur verwendete `phpunit.xml.dist` eine PostgreSQL-URL und Doctrine enthielt eine PostgreSQL-Identity-Präferenz. Beides passte nicht zur verbindlichen MariaDB-Laufzeit und wurde entfernt bzw. auf MariaDB ausgerichtet.
- CI-Anbieter/Remote-Repository sind nicht festgelegt. Im Workspace ist kein Git-Repository und keine CI-Konfiguration vorhanden; daher wurde keine Plattform angenommen und kein externer CI-Lauf behauptet.

## Tatsächlich geprüfte lokale Umgebung

| Merkmal | Ergebnis |
| --- | --- |
| Projektverzeichnis | `/Users/eckhardbecker/httpdocs/clubman` |
| DDEV-Projekt / URL | `clubman`; `https://clubman.ddev.site` (DDEV-primäre URL) |
| DDEV | `v1.25.6`; Web- und DB-Dienst laufen |
| Webserver / Document Root | `apache-fpm` / `public` |
| PHP im Webcontainer | `8.4.28`; `pdo_mysql`, `intl`, `mbstring`, `openssl`, `sodium`, `xml`, `zip`, `gd` u. a. vorhanden |
| Datenbank | MariaDB `11.8.9-MariaDB-ubu2404-log`; DDEV-Service `db`; Anwendungsschema `db` |
| Datenbestand | Abfrage der Tabellen im Anwendungsschema lieferte keine Tabellen. Keine Migration gegen `db` ausgeführt. |
| Testziel | DDEV-Schema `test`, Verbindung vom Webcontainer geprüft; Tests/Migrationen werden explizit dorthin gerichtet. |
| Vorhandene Anwendung | Composer-Projekt, `composer.lock`, `bin/console`, Symfony 7.4.27, Doctrine ORM/DBAL/Migrations, Twig, AssetMapper, UX vorhanden. |
| DDEV-Konfiguration | Bestehende `.ddev/config.yaml` bewahrt; kein `ddev config`, kein Neustart und keine Versionsänderung. |

Nicht protokolliert werden Zugangsdaten. Die DDEV-URL wurde im Browser-Smoke-Test verwendet. Der installierte DDEV-Mailpit-Dienst wird nicht zum Versand externer Nachrichten genutzt.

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
- CI-Provider und Remote-Repository vor Einrichtung eines CI-Workflows festlegen.
- Die Geschäftsentscheidung zu Tenant-Slugänderungen und Aufbewahrung globaler Identitäten ist vor produktiver Kontoverwaltung zu bestätigen.

## EV-001-Arbeitsstand

- Symfony 7.4 / PHP 8.4 und vorhandene DDEV-Konfiguration bleiben erhalten; `symfony/yaml` wurde für den startfähigen Symfony-Kernel ergänzt.
- Doctrine ist für die erkannte MariaDB-Version konfiguriert. PHPUnit verwendet explizit DDEVs isoliertes `test`-Schema.
- Liveness (`/health/live`) ist datenbankunabhängig; Readiness (`/health/ready`) prüft MariaDB und gibt bei Fehlern nur `503`/`unavailable` zurück.
- Versionierte Basismigration und ER-Diagramm/Datenwörterbuch sind in den zugehörigen Verzeichnissen dokumentiert; die Migration wird nur auf `test` ausgeführt.
- CI bleibt offen, da weder Repository noch CI-Anbieter vorhanden sind. Das ist kein erfolgreicher CI-Nachweis.
