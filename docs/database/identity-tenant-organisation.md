# Erstes Datenmodell: Identität, Tenant und Organisation

Stand: 31. Dezember 2026 · Release 0 / EV-001–EV-006 (Teilumfang)

Das Modell ist eine technische Baseline, keine vollständige Umsetzung der späteren Mitglieder-, Rollen- oder OIDC-Anwendungsfälle. Es speichert keine Zugangstokens und enthält keine realen Personen- oder Vereinsdaten. Alle UUIDs liegen als `BINARY(16)` vor; die Anwendung stellt UUIDs als String dar und übernimmt die UTC-Zeitstempel in Mikrosekunden.

```mermaid
erDiagram
    TENANT ||--o{ TENANT_ACCOUNT : has
    IDENTITY_ACCOUNT ||--o{ TENANT_ACCOUNT : belongs_to
    TENANT_ACCOUNT ||--o{ TENANT_ACCOUNT_ROLE : grants
    TENANT_ACCOUNT_ROLE ||--o{ TENANT_ACCOUNT_ROLE_SCOPE : limits
    TENANT ||--o{ ORGANIZATION_UNIT : contains
    ORGANIZATION_UNIT ||--o{ TENANT_ACCOUNT_ROLE_SCOPE : assigned_to
    TENANT ||--|| TENANT_SETTINGS : configures
    TENANT ||--o{ ASYNC_JOB : schedules
    TENANT ||--o{ ASYNC_OUTBOX : owns
    TENANT_ACCOUNT o|--o{ ASYNC_JOB : requested_by
    ASYNC_JOB ||--o| ASYNC_OUTBOX : signals
    ORGANIZATION_UNIT o|--o{ ORGANIZATION_UNIT : parent_of
    IDENTITY_ACCOUNT ||--o{ IDENTITY_ACCOUNT_OIDC_SESSION : authenticates

    TENANT {
        binary16 id PK
        varchar slug UK
        varchar name
        datetime6 created_at
        datetime6 updated_at
        uint row_version
    }
    IDENTITY_ACCOUNT {
        binary16 id PK
        varchar issuer
        varchar subject
        varchar status
        uint session_version
        datetime6 created_at
        datetime6 updated_at
        uint row_version
    }
    IDENTITY_ACCOUNT_OIDC_SESSION {
        binary16 id PK
        binary16 account_id FK
        varbinary issuer
        varbinary provider_sid
        binary32 session_binding
        datetime6 created_at
        datetime6 revoked_at
    }
    OIDC_LOGOUT_TOKEN_JTI {
        binary16 id PK
        varbinary issuer
        varbinary provider_sid
        varbinary jti
        datetime6 issued_at
        datetime6 expires_at
    }
    TENANT_ACCOUNT {
        binary16 id PK
        binary16 tenant_id FK
        binary16 account_id FK
        varchar status
        date valid_from
        date valid_to
        datetime6 created_at
        datetime6 updated_at
        uint row_version
    }
    TENANT_ACCOUNT_ROLE {
        binary16 id PK
        binary16 tenant_id FK
        binary16 account_id FK
        varchar role_code
        date valid_from
        date valid_to
        datetime6 created_at
        datetime6 updated_at
        uint row_version
    }
    TENANT_ACCOUNT_ROLE_SCOPE {
        binary16 id PK
        binary16 tenant_id FK
        binary16 account_id FK
        varchar role_code
        binary16 organization_unit_id FK
        date valid_from
        date valid_to
        datetime6 created_at
        datetime6 updated_at
        uint row_version
    }
    TENANT_SETTINGS {
        binary16 id PK
        binary16 tenant_id FK UK
        varchar time_zone
        char currency
        uint fiscal_year_start_month
        uint fiscal_year_start_day
        datetime6 created_at
        datetime6 updated_at
        uint row_version
    }
    ORGANIZATION_UNIT {
        binary16 id PK
        binary16 tenant_id FK
        binary16 parent_id FK
        varchar name
        datetime6 created_at
        datetime6 updated_at
        uint row_version
    }
    ASYNC_JOB {
        binary16 id PK
        binary16 tenant_id FK
        binary16 actor_account_id FK
        varchar idempotency_key
        varchar message_type
        json references_json
        varchar status
        smallint attempts
        datetime6 available_at
        binary16 lease_token
        datetime6 lease_until
        datetime6 created_at
        datetime6 updated_at
        uint row_version
    }
    ASYNC_OUTBOX {
        binary16 id PK
        binary16 tenant_id FK
        binary16 job_id FK
        datetime6 created_at
        datetime6 dispatched_at
        uint row_version
    }
```

## Datenwörterbuch

| Tabelle | Umfang | Spalten und Regeln |
| --- | --- | --- |
| `tenant` | Globales Tenant-Verzeichnis; absichtlich ohne `tenant_id`, da es den Tenant selbst definiert. | `id` ist UUID-PK; `slug` ist global eindeutig; `name` ist der Vereinsname. `created_at`/`updated_at` sind UTC `DATETIME(6)`, `row_version` startet bei 1. |
| `identity_account` | Globale technische Identität, keine Vereinsmitgliedschaft. | `issuer` und `subject` identifizieren ein OIDC-Subjekt eindeutig und verwenden binäre Kollation, damit Vergleiche groß-/kleinschreibungssensitiv sind. `status` ist `active`, `suspended` oder `revoked`; `session_version` wird bei Statuswechsel und globalem lokalen Sessionwiderruf erhöht. Bestehende Konten werden auf `active`/`1` initialisiert. Es werden keine Tokens gespeichert. |
| `identity_account_oidc_session` | Globale Zuordnung einer verifizierten Provider-Session zu einer lokalen App-Session. | Fremdschlüssel auf `identity_account`; `issuer` und `provider_sid` werden bytegenau verglichen. `session_binding` speichert nur `HMAC-SHA-256` über die Symfony-Session-ID und ist an `kernel.secret` gebunden; die Klartext-Session-ID wird nicht persistiert. `revoked_at` macht genau diese App-Session beim nächsten Provider-Refresh ungültig. |
| `oidc_logout_token_jti` | Globale Replay-Historie und Tombstone für verifizierte Provider-Logout-Sessions. | `UNIQUE (issuer, jti)` verhindert die erneute Verarbeitung desselben Tokens; Index `(issuer, provider_sid)` verhindert, dass eine bereits ausgeloggte Provider-`sid` später neu registriert wird. Die Tabelle enthält keine rohen Tokens und ist tenantunabhängig. Retention/Archivierung ist vor dem Betrieb festzulegen. |
| `tenant_account` | Verknüpft ein globales Konto mit genau einem Tenant-Kontext. | Verpflichtendes `tenant_id`, `account_id`, Status `active`/`suspended`/`revoked` sowie Gültigkeitsbeginn/-ende. Eindeutigkeit pro Tenant/Konto; beide FKs verwenden `RESTRICT`. |
| `tenant_account_role` | Speichert Rollen ausschließlich innerhalb einer Tenant-Mitgliedschaft. | Zusammengesetzter FK `(tenant_id, account_id)` auf `tenant_account`; Rollen `club_admin` und `trainer` mit Gültigkeitsintervall. Keine globale Symfony-Adminrolle. Club-Admin-Prüfung erfolgt pro Request durch `TenantContextResolver`; Trainer-Zuordnungen werden zusätzlich über `tenant_account_role_scope` begrenzt. |
| `tenant_account_role_scope` | Ordnet Trainer tenantgebunden einer Organisationseinheit mit Gültigkeitsintervall zu. | Zusammengesetzter FK `(tenant_id, account_id, role_code)` auf `tenant_account_role` und `(tenant_id, organization_unit_id)` auf `organization_unit`; `role_code` ist per `CHECK` auf `trainer` begrenzt. Tenant, Rolle und Ziel-Einheit können nicht tenantübergreifend kombiniert werden. |
| `tenant_settings` | Ein Settings-Datensatz je Tenant. | UUID-PK `id`, verpflichtendes globales `tenant_id` mit `UNIQUE` und FK auf `tenant`; optionale `time_zone`, dreistellige Währung und zusammengehöriger Geschäftsjahresbeginn (Monat/Tag). Fachwerte sind initial `NULL`, nicht implizit auf EUR, Berlin oder Kalenderjahr gesetzt. `row_version` startet bei 1. |
| `organization_unit` | Abteilungen, Mannschaften, Kurse oder andere Organisationseinheiten eines Tenants. | Verpflichtendes `tenant_id`; `parent_id` ist nullable. Der zusammengesetzte selbstreferenzielle FK `(tenant_id, parent_id)` → `(tenant_id, id)` verhindert Eltern aus einem anderen Tenant. Leere Namen sind per `CHECK` ausgeschlossen. |
| `async_job` | Tenantgebundener fachlicher Auftrag als maßgeblicher Statusdatensatz. | Eindeutiger Idempotenzschlüssel pro Tenant, stabiler Nachrichtentyp, Status, Versuche und Felder für spätere Lease-Verarbeitung. Der optionale zusammengesetzte FK `(tenant_id, actor_account_id)` erzwingt bei Benutzeraktionen die Mitgliedschaft des aufrufenden Kontos in genau diesem Tenant. `references_json` akzeptiert in der Anwendung ausschließlich `*_id`-UUID-Referenzen; keine Nachrichteninhalte oder personenbezogenen Nutzdaten. |
| `async_outbox` | Transaktionaler technischer Zustellhinweis ohne fachlichen Payload. | Enthält nur `tenant_id`, `job_id` und Zustellzeitpunkte. Zusammengesetzter FK `(tenant_id, job_id)` verweist auf `async_job(tenant_id, id)`; ein Job hat höchstens einen Outbox-Eintrag. |

## Constraints und Migrationshinweise

- Alle Tabellen verwenden InnoDB und `utf8mb4`; fachliche Tenant-Tabellen enthalten `tenant_id NOT NULL`.
- Tenant-gebundene Elternobjekte haben `UNIQUE (tenant_id, id)`, damit MariaDB zusammengesetzte Tenant-FKs erzwingen kann; `tenant_account(tenant_id, account_id)` ist ebenfalls tenantlokal eindeutig.
- Es gibt bewusst keine ORM-Beziehung auf einen Nicht-PK-Verweis; zusammengesetzte Beziehungen werden in der versionierten MariaDB-Migration als SQL-FKs gesichert.
- `created_at` und `updated_at` besitzen keine Datenbank-Zeitdefaults: die Anwendung muss UTC liefern, unabhängig von der DDEV-Serverzeitzone.
- `migrations/Version20261230160000.php` ergänzt `async_job` und `async_outbox`; `Version20261230161500.php` ergänzt den optionalen Actor-FK. `TransactionalOutbox` verlangt eine bereits offene Fachtransaktion, nutzt einen Savepoint für die gekoppelte Einreihung und begrenzt Idempotenz auf den Tenant; gleicher Schlüssel mit abweichendem Nachrichtentyp oder Referenzen führt zum Konflikt. Der Job-FK blockiert auch ein Konto aus einem fremden Tenant. Das Anwendungsschema `db` darf hierfür nicht migriert werden.
- `TransactionalOutbox` ist keine Autorisierungsstelle und vertraut einem bereits geprüften `TenantContext`; Anwendungsfälle müssen Identität und Rechte vorher validieren. Vor Jobausführung prüft der Worker erneut aktive Tenant-Mitgliedschaft/Rolle und die handlerbezogene Scope-Entscheidung. Eine OIDC-Sperrung kann mangels integrierter Identitätswiderrufsprüfung weiterhin nicht autoritativ erkannt werden; der Worker ersetzt die offene EV-003-Sicherheitsarbeit nicht.
- EV-005 ist teilweise umgesetzt: `OutboxRelay` übergibt fällige Aufträge tenantgebunden an Symfony Messenger mit Doctrine-Transport. Der Processor beansprucht den fachlich maßgeblichen Jobstatus mit fünfminütiger Lease, behandelt Doppellieferungen statusgebunden, setzt Retry-/Failure-Status und ermöglicht erneute Zustellung abgelaufener Leases. `OutboxStatusCommand` zeigt aggregierte Statuszahlen, abgelaufene Leases und stale Zustellungen ohne Vereinsdaten. Es gibt keinen konkreten fachlichen Produktivhandler; Idempotenz nach externer Wirkung und Wiederanlauf nach externem Seiteneffekt sind nicht geprüft. Messenger garantiert keinen Exactly-once-Versand.
- Retry-/Failure-Transport und Statusabfrage sind lokal konfiguriert; die DDEV-Suite besteht derzeit mit 35 Tests und 156 Assertions. Diese Tests decken unter anderem doppelte Zustellung, abgelaufene Lease, Retry, Actor-Widerruf und handlerbezogene Ablehnung ab. Monitoringintegration/Alarmierung sowie ein gesicherter Backup-/Restore-Nachweis mit bestätigten RPO-/RTO-Werten fehlen; EV-005 bleibt offen.
- `migrations/Version20261228160000.php` erstellt das Basisschema; `Version20261228173000.php` ergänzt tenantgebundene Rollen; `Version20261229170600.php` ergänzt Settings; `Version20261230152900.php` ergänzt Trainerrollen und Scopes; `Version20261230160000.php`/`Version20261230161500.php` ergänzen Outbox und Actor; `Version20261230170000.php` ergänzt Messenger; `Version20261230171500.php` ergänzt Identitätsstatus und Sessionrevision; `Version20261231120000.php` ergänzt die Logout-JTI-Replay-Historie; `Version20261231123000.php` ergänzt die Provider-`sid`-Tombstones und lokale OIDC-Sessionbindungen. `bin/ci-test` bestätigt bis `Version20261231123000` ausschließlich das DDEV-Testschema `test`. Eine separate Read-only-Prüfung vom 30.12.2026 fand sieben Migrationseinträge in `db` und Outbox-/Messenger-Tabellen; deren Herkunft bleibt ungeklärt. Die beiden neuen OIDC-Migrationen wurden in diesem Arbeitslauf nicht im Anwendungsschema ausgeführt.
- `App\Identity\Domain\User` bildet das persistierte Identitätskonto `identity_account` ab. `IdentityAccountUserProvider` lädt Konto/Status/Sessionrevision direkt per DBAL und prüft bei OIDC-Sessions zusätzlich die nicht widerrufene `identity_account_oidc_session`-Bindung. `IdentityAccountStatusService` kann Konten lokal sperren/reaktivieren oder Sessions global widerrufen. Kein Provider-Sperrstatus wird automatisch synchronisiert.
- `OrganizationUnitScopeResolver` prüft je Anfrage persistierte Identität, aktive Mitgliedschaft, Trainerrolle, Vereinszeitzone und Gültigkeit des zugewiesenen Scopes. `GET /api/v1/clubs/{clubId}/organization-units` gibt ausschließlich zugewiesene Einheiten zurück; anonyme Requests erhalten `401`, fehlende/fremde/abgelaufene Scopes `403`. Die aktuelle DDEV-Suite besteht mit 35 Tests und 156 Assertions, darunter A/B-Isolation und zusammengesetzte Fremd-Tenant-FKs.
- OIDC-Authorization-Code-/PKCE-Flow, MFA-Claim-Policy und Auth0-Back-Channel-Sessionbindung sind lokal implementiert; DDEV besteht mit 77 Tests/257 Assertions bis `Version20261231123000`. Es fehlen ein echter Auth0-E2E-Lauf, eine öffentliche HTTPS-Callback-Umgebung, Verifikation des Enterprise-Features und der MFA-Recovery-Konfiguration sowie ein unabhängiges Security-Review. Lokale Passwort-/TOTP-Anmeldung samt Recovery und ein allgemeiner Voter-/Permission-Service sind nicht implementiert. EV-003 ist deshalb nicht abgenommen und nicht für reale Nutzer freigegeben. `bin/ev002-upgrade-test.php` bestätigt separat die EV-002-Upgradeprüfung mit zwei bestehenden synthetischen Vereinen.
- `TransactionalOutbox` verlangt eine offene Fachtransaktion und legt Job plus Outbox-Eintrag savepoint-geschützt zusammen an. Idempotenz ist tenantlokal; identische Wiederholungen ergeben dieselbe Job-UUID, abweichende Daten zum gleichen Schlüssel werden abgelehnt. Nur UUID-Referenzen mit `*_id`-Namen dürfen gespeichert werden; die technische Outbox enthält keinen fachlichen Payload.
- EV-006 ist teilweise umgesetzt: `templates/admin/dashboard.html.twig`, `templates/portal/shell.html.twig` und `assets/styles/app.css` bieten Admin-Dashboard, Portal-Shell, responsive Karten und sichtbaren Fokus. Portalnavigation und Browserabnahme bei 375 px fehlen; daher keine EV-006-Abnahme.
