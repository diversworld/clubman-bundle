# Erstes Datenmodell: Identität, Tenant und Organisation

Stand: 28. Dezember 2026 · Release 0 / EV-001

Das Modell ist eine technische Baseline, keine vollständige Umsetzung der späteren Mitglieder-, Rollen- oder OIDC-Anwendungsfälle. Es speichert keine Zugangstokens und enthält keine realen Personen- oder Vereinsdaten. Alle UUIDs liegen als `BINARY(16)` vor; die Anwendung stellt UUIDs als String dar und übernimmt die UTC-Zeitstempel in Mikrosekunden.

```mermaid
erDiagram
    TENANT ||--o{ TENANT_ACCOUNT : has
    IDENTITY_ACCOUNT ||--o{ TENANT_ACCOUNT : belongs_to
    TENANT ||--o{ ORGANIZATION_UNIT : contains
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
| `tenant_account` | Verknüpft ein globales Konto mit genau einem Tenant-Kontext. | Verpflichtendes `tenant_id`, `account_id`, Status `active`/`suspended`/`revoked` sowie Gültigkeitsbeginn/-ende. Eindeutigkeit pro Tenant/Konto; beide FKs verwenden `RESTRICT`. Enthält noch keine Rollen oder Berechtigungen. |
| `organization_unit` | Abteilungen, Mannschaften, Kurse oder andere Organisationseinheiten eines Tenants. | Verpflichtendes `tenant_id`; `parent_id` ist nullable. Der zusammengesetzte selbstreferenzielle FK `(tenant_id, parent_id)` → `(tenant_id, id)` verhindert Eltern aus einem anderen Tenant. Leere Namen sind per `CHECK` ausgeschlossen. |

## Constraints und Migrationshinweise

- Alle Tabellen verwenden InnoDB und `utf8mb4`; fachliche Tenant-Tabellen enthalten `tenant_id NOT NULL`.
- Tenant-gebundene Elternobjekte haben `UNIQUE (tenant_id, id)`, damit MariaDB zusammengesetzte Tenant-FKs erzwingen kann.
- Es gibt bewusst keine ORM-Beziehung auf einen Nicht-PK-Verweis; zusammengesetzte Beziehungen werden in der versionierten MariaDB-Migration als SQL-FKs gesichert.
- `created_at` und `updated_at` besitzen keine Datenbank-Zeitdefaults: die Anwendung muss UTC liefern, unabhängig von der DDEV-Serverzeitzone.
- `migrations/Version20261228160000.php` erstellt dieses Basisschema. Die Migration wurde ausschließlich im isolierten DDEV-Schema `test` erprobt; das vorhandene Schema `db` wurde nicht migriert.
