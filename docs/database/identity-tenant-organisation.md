# Erstes Datenmodell: Identität, Tenant und Organisation

Stand: 29. Dezember 2026 · Release 0 / EV-001–EV-002

Das Modell ist eine technische Baseline, keine vollständige Umsetzung der späteren Mitglieder-, Rollen- oder OIDC-Anwendungsfälle. Es speichert keine Zugangstokens und enthält keine realen Personen- oder Vereinsdaten. Alle UUIDs liegen als `BINARY(16)` vor; die Anwendung stellt UUIDs als String dar und übernimmt die UTC-Zeitstempel in Mikrosekunden.

```mermaid
erDiagram
    TENANT ||--o{ TENANT_ACCOUNT : has
    IDENTITY_ACCOUNT ||--o{ TENANT_ACCOUNT : belongs_to
    TENANT_ACCOUNT ||--o{ TENANT_ACCOUNT_ROLE : grants
    TENANT ||--o{ ORGANIZATION_UNIT : contains
    TENANT ||--|| TENANT_SETTINGS : configures
    ORGANIZATION_UNIT o|--o{ ORGANIZATION_UNIT : parent_of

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
        datetime6 created_at
        datetime6 updated_at
        uint row_version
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
```

## Datenwörterbuch

| Tabelle | Umfang | Spalten und Regeln |
| --- | --- | --- |
| `tenant` | Globales Tenant-Verzeichnis; absichtlich ohne `tenant_id`, da es den Tenant selbst definiert. | `id` ist UUID-PK; `slug` ist global eindeutig; `name` ist der Vereinsname. `created_at`/`updated_at` sind UTC `DATETIME(6)`, `row_version` startet bei 1. |
| `identity_account` | Globale technische Identität, keine Vereinsmitgliedschaft. | `issuer` und `subject` identifizieren ein OIDC-Subjekt eindeutig und verwenden binäre Kollation, damit Vergleiche groß-/kleinschreibungssensitiv sind. Es werden keine Tokens gespeichert. |
| `tenant_account` | Verknüpft ein globales Konto mit genau einem Tenant-Kontext. | Verpflichtendes `tenant_id`, `account_id`, Status `active`/`suspended`/`revoked` sowie Gültigkeitsbeginn/-ende. Eindeutigkeit pro Tenant/Konto; beide FKs verwenden `RESTRICT`. |
| `tenant_account_role` | Speichert Rollen ausschließlich innerhalb einer Tenant-Mitgliedschaft. | Zusammengesetzter FK `(tenant_id, account_id)` auf `tenant_account`; Rolle `club_admin` mit Gültigkeitsintervall. Keine globale Symfony-Adminrolle. Die tenantgebundene Club-Admin-Prüfung erfolgt pro Request durch `TenantContextResolver`; weitere Objekt-/Gruppen-/Feld-Scope-Prüfungen folgen EV-003. |
| `tenant_settings` | Ein Settings-Datensatz je Tenant. | UUID-PK `id`, verpflichtendes globales `tenant_id` mit `UNIQUE` und FK auf `tenant`; optionale `time_zone`, dreistellige Währung und zusammengehöriger Geschäftsjahresbeginn (Monat/Tag). Fachwerte sind initial `NULL`, nicht implizit auf EUR, Berlin oder Kalenderjahr gesetzt. `row_version` startet bei 1. |
| `organization_unit` | Abteilungen, Mannschaften, Kurse oder andere Organisationseinheiten eines Tenants. | Verpflichtendes `tenant_id`; `parent_id` ist nullable. Der zusammengesetzte selbstreferenzielle FK `(tenant_id, parent_id)` → `(tenant_id, id)` verhindert Eltern aus einem anderen Tenant. Leere Namen sind per `CHECK` ausgeschlossen. |

## Constraints und Migrationshinweise

- Alle Tabellen verwenden InnoDB und `utf8mb4`; fachliche Tenant-Tabellen enthalten `tenant_id NOT NULL`.
- Tenant-gebundene Elternobjekte haben `UNIQUE (tenant_id, id)`, damit MariaDB zusammengesetzte Tenant-FKs erzwingen kann.
- Es gibt bewusst keine ORM-Beziehung auf einen Nicht-PK-Verweis; zusammengesetzte Beziehungen werden in der versionierten MariaDB-Migration als SQL-FKs gesichert.
- `created_at` und `updated_at` besitzen keine Datenbank-Zeitdefaults: die Anwendung muss UTC liefern, unabhängig von der DDEV-Serverzeitzone.
- `migrations/Version20261228160000.php` erstellt das Basisschema; `Version20261228173000.php` ergänzt tenantgebundene Rollen; `Version20261229170600.php` ergänzt die Settings-Tabelle und backfillt bestehende Tenants. Die neue Migration wurde ausschließlich im isolierten DDEV-Schema `test` angewendet; das Anwendungsschema `db` blieb unverändert.
- `App\Identity\Domain\User` bildet das persistierte OIDC-Konto `identity_account` ab. `IdentityAccountUserProvider` lädt es für Session-Erneuerungen; `TenantContextResolver` prüft pro Anfrage Mitgliedschaft und Gültigkeit. `app:user:create-admin` erzeugt Tenant, leere Settings und eine `club_admin`-Zuordnung für ein bestehendes OIDC-Subjekt. Es entsteht weder ein Passwort noch eine OIDC-Anmeldung; Authenticator, MFA und vollständiger Voter-/Scope-Service bleiben EV-003-Arbeit.
- Der lokale MariaDB-Prüflauf bestand mit 20 PHPUnit-Tests und 104 Assertions; darunter A/B-Zugriffe auf Dashboard/API/DBAL, ein Widerruf bzw. Rollenablauf zwischen Folgeanfragen einer Testsitzung und die Zeitgrenzen mit Vereinszeitzone beziehungsweise UTC-Fallback. Ein vollständiger Migrationstest mit vorab vorhandenen synthetischen Tenants steht noch aus. Die GitHub-Actions-Abnahme von EV-001 bleibt separat dokumentiert in `docs/architecture/ev-001-bestandsaufnahme.md`.
