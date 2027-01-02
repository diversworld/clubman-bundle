---
sessionId: session-261229-162104-1ois
---

# Überblick

### Was noch fehlt
EV-001 und EV-002 sind abgeschlossen. Für EV-003 ist der Auth0-OIDC-Code bereits vorhanden. Der zuletzt dokumentierte DDEV-Lauf auf MySQL `8.4.13` bestand mit **11 frischen Migrationen, 109 Tests und 404 Assertions**. Das ist ein Nachweis für den damaligen lokalen Stand, kein Nachweis für einen echten Auth0-Login oder eine Produktionsfreigabe.

- **Du als Betreiber:** separaten Auth0-Testclient einrichten, synthetische Konten mit MFA bereitstellen und den echten Browserlauf samt Recovery durchführen. Es sind keine Auth0-Secrets im Chat oder in Git nötig.
- **Entwicklung:** installationsweite Wahl zwischen lokalem Passwort mit verpflichtender MFA und OIDC fertigstellen; lokale MFA-Ersteinrichtung und Recovery, Einladung und Rechteentzug sowie die zentrale Rollen-/Scope-Prüfung für die EV-003-Anwendungsfälle implementieren und testen.
- **Abnahme:** App-seitigen Widerruf in DDEV belegen und den separaten Nachweis echter Auth0-Back-Channel-Zustellung nicht mit der lokalen Simulation verwechseln. Erst nach erfüllten Kriterien den Backlogstatus ändern. EV-004 bis EV-006 haben eigene Abnahmen.

**Grenzen:** Entwicklung und Tests nur im vorhandenen DDEV. Keine DDEV-Konfigurationsänderung, keine Migration gegen `db`, kein Zugriff auf Plesk oder `h20292_clubman_test`, kein Tunnel und keine Veröffentlichung von DDEV.

# Deine Auth0-Checkliste

### 1. Testclient im Auth0-Dashboard einrichten
- [ ] Unter **Applications → Applications** eine eigene **Regular Web Application** für Clubman DDEV anlegen oder die vorhandene als reinen DDEV-Testclient bestätigen. Produktivclient und echte Benutzerverbindungen nicht verwenden.
- [ ] **Allowed Callback URLs:** `https://clubman.ddev.site/login/oidc/callback`. **Allowed Logout URLs:** `https://clubman.ddev.site/login`. Keine Wildcards, keine Plesk-URLs und keine DDEV-Adresse als Back-Channel-URI eintragen.
- [ ] `Authorization Code`, `RS256` und Token-Endpunkt-Authentifizierung `Basic` (`client_secret_basic`) einstellen; der vorhandene Clubman-Client verwendet PKCE `S256`. Den Issuer exakt aus `/.well-known/openid-configuration` übernehmen; beim angegebenen Auth0-Tenant ist das `https://dev-2l38o6mibclo5mlw.us.auth0.com/` **mit abschließendem `/`**. Bei einem separaten Testtenant dessen eigenen Issuer verwenden.
- [ ] Unter **Security → Multi-factor Auth** einen zugelassenen Faktor (z. B. OTP) und den Recovery-Weg bereitstellen. In einem dedizierten Testtenant MFA auf **Always** setzen. Bei einem geteilten Tenant die Login-Action nach [Betriebsanleitung](docs/operations/plesk-staging-ev003.md) nur für die Test-Client-ID aktivieren; bestehende SSO-Sitzungen gesondert prüfen. Das von Auth0 ausgestellte ID-Token muss `amr` mit `mfa`, eine `sid` und das echte Benutzer-`sub` liefern. Fehlende Claims nicht simulieren oder die App-Prüfung abschwächen.

### 2. Lokales Browser-Ziel und Testkonto vorbereiten
- [ ] DDEV-Projekt, lokale URL und vertrauenswürdiges Browser-TLS prüfen. Für diesen manuellen Lauf ein **eigenes, isoliertes DDEV-Browserschema** wie `test_ev003_browser` und ausschließlich synthetische Daten verwenden. Ziel vor jedem schreibenden Befehl prüfen; die frische Migration über `bin/ci-test` mit passendem `EXPECTED_TEST_SCHEMA` ausführen. Für den Browser muss auch die **wirksame Web-Verbindung** auf exakt dieses Schema zeigen: Ein CLI-`APP_ENV=test` allein ändert die Verbindung des normalen Webrequests nicht. Für einen Lauf im lokalen `dev` die `DATABASE_URL` in der ignorierten `.env.local` nur vorübergehend auf das Browserschema richten und danach zurückstellen. Das automatisierte Testschema nicht mit manuellen Browserdaten vermischen.
- [ ] Mindestens ein synthetisches Auth0-Adminkonto anlegen; dessen `sub` aus Auth0 übernehmen, nicht aus der Client-ID ableiten. Vorhandene Provisionierung mit exakt `iss`/`sub` und der lokalen Zieldatenbank abgleichen. Der bereits gezeigte Admin-Output beweist nicht, dass das Konto im aktuellen Browserschema existiert. Falls dort noch kein Testverein existiert, im verifizierten lokalen Schema `app:user:create-admin` mit neuem synthetischen Vereinsnamen und Slug verwenden. Das Kommando kann keinem bestehenden Verein einen Grant hinzufügen; für Trainer A/B und weitere Rollen vorbereitete synthetische Daten bzw. die neuen Einladungsabläufe verwenden.
- [ ] In der Git-ignorierten `.env.local` ausschließlich lokale Testwerte setzen: `OIDC_ISSUER`, `OIDC_CLIENT_ID`, `OIDC_CLIENT_SECRET`, `OIDC_REDIRECT_URI`, `OIDC_POST_LOGOUT_REDIRECT_URI` und `OIDC_TOKEN_ENDPOINT_AUTH_METHOD=client_secret_basic`. `OIDC_ENABLED=1` erst setzen, wenn Browserziel und synthetische Identität verifiziert sind. Vorhandene `APP_SECRET`- oder Datenbankwerte nicht verlieren; Secrets nie teilen.

### 3. Im Browser prüfen und protokollieren
- [ ] `https://clubman.ddev.site/login` im privaten Fenster öffnen: Ersteinrichtung des Faktors, erfolgreiche MFA, Rückleitung zu Clubman und Zugriff auf den eigenen Vereinsbereich prüfen. Login abbrechen und mit falschem/fehlendem Faktor wiederholen: keine Clubman-Sitzung. Mit bereits vorhandener Auth0-SSO-Sitzung erneut prüfen; ohne bestätigtes MFA darf Clubman nicht anmelden.
- [ ] Mit dem synthetischen Konto den vorgesehenen Auth0-Recovery-Weg praktisch ausführen, anschließend den regulären MFA-Login erneut prüfen. Nur das Ergebnis dokumentieren, keine Token, OTPs oder Recovery-Codes speichern oder teilen.
- [ ] Aus Clubman abmelden: Rückleitung auf `/login`, alte lokale Sitzung darf `/app` nicht mehr öffnen; in einem frischen Browser zusätzlich prüfen, ob die gewünschte Auth0-Sitzung tatsächlich beendet wurde. Ein Clubman-Logout ist noch kein Nachweis, dass Auth0 einen Back-Channel-POST zugestellt hat.
- [ ] Ergebnis mit Datum, lokalem Quellstand und bestanden/fehlgeschlagen dokumentieren. Bei fehlendem `sid`, `amr=mfa`, abgewiesenem Callback oder fehlender Kontozuordnung den betroffenen Schritt offen lassen und nur bereinigte Fehlermeldungen verwenden.

# Entwicklung und Nachweise

### EV-003 im Code vervollständigen
- [ ] `config/packages/security.yaml`, `src/Identity/` und `templates/security/login.html.twig`: eine beim Installieren verbindlich konfigurierte Wahl zwischen lokalem Passwort mit MFA und OIDC ergänzen. Der gewählte Pfad allein ist produktiv nutzbar; kein Passwort-Fallback und keine Dev-/Testkonten in Produktion. Inkompatible oder unvollständige Einstellungen verweigern den Login.
- [ ] Lokalen Passwort-/TOTP-Pfad auf Basis von Symfony Security und etablierter MFA-Bibliothek fertigstellen: sicherer Bootstrap, MFA-Ersteinrichtung mit Bestätigung, keine vollständige Anmeldung vor MFA, Rate-Limits, geschützte TOTP-Geheimnisse und einmalige, geschützt gespeicherte Recovery-Codes. Erneuern und Wiederherstellen müssen alte Recovery-Codes bzw. Faktoren und betroffene Sitzungen entwerten. Migrationen nur am verifizierten lokalen Testziel anwenden.
- [ ] `TenantAccessVoter`, `TenantContextResolver` und `OrganizationUnitScopeResolver` als Ausgangspunkt für einen zentralen, standardmäßig verweigernden Permission-/Scope-Vertrag verwenden. Die für Release 0 tatsächlich exponierten Operationen mit Rolle, aktivem Konto, Mitgliedschaft, Gültigkeit und explizitem Objekt-/Gruppenscope abdecken; spätere Module oder unvollständige Rollen nicht pauschal freischalten. Das Rollenmapping im Pflichtenheft nachvollziehbar dokumentieren.
- [ ] Berechtigte Einladung/Annahme, Rollenvergabe und Entzug als nachvollziehbare Abläufe ergänzen; nicht aus Auth0-Claims ableiten. Mandantenbindung, begrenzte Einladungsgültigkeit, einmalige Nutzung, CSRF bei schreibenden Browseraktionen und keine Selbsteskalation prüfen. Für Entzug vorhandenen `IdentityAccountStatusService` bzw. aktuelle Mitgliedschafts-/Rollenprüfung nutzen, je nachdem, ob Konto oder Vereinsrecht entzogen wird. Relevante Rollenereignisse an die vorhandene Audit-Schnittstelle anbinden; die vollständige Audit-/Dateiabnahme bleibt EV-004.

### Prüfliste für Entwicklung und Review
- [ ] Im Projektstamm tatsächliches Testziel und Serverversion prüfen; nur bei bestätigtem DDEV-Testziel den Standardlauf starten:
```sh
ddev describe
ddev exec env APP_ENV=test php bin/console dbal:run-sql 'SELECT VERSION(), DATABASE()' --no-ansi
ddev exec env APP_ENV=test bash bin/ci-test
```
- [ ] Tests in `tests/Identity`, `tests/Controller` und `tests/Integration` ergänzen: beide Anmeldemodi; unvollständige MFA-Anmeldung; ungültiges OTP, erneute Verwendung von Recovery-Codes, CSRF, Sitzungswechsel und sichere Cookies; Einladung/Entzug; bestehende OIDC-Negativfälle für State/Nonce/PKCE/Claims und Fehler beim Session-Binding weiter prüfen. Für neue Migrationen frisches Testziel und Upgrade mit synthetischem Bestand prüfen; vorhandenen MariaDB-CI-Nachweis für den neuen Quellstand einholen, ohne lokal den DB-Dienst zu wechseln.
- [ ] A/B-Matrix: Trainer A sieht nur Gruppe A, nicht Gruppe B im selben Verein und nichts im fremden Verein; Adminrechte bleiben tenantgebunden. Rollen- oder Mitgliedschaftsentzug sowie Identitätssperre in einer **bereits bestehenden Sitzung** auslösen: der nächste UI-/API-Request wird verweigert; unabhängige Sitzung bleibt bei gezieltem Sessionwiderruf erhalten. Auch ausstehende Jobs dürfen entzogene Rechte nicht weiterverwenden.
- [ ] `OidcBackchannelLogoutService` und `OidcApplicationSessionRegistry` lokal mit synthetischem Provider prüfen: gültiger Logout entwertet nur die betroffene Session; fremde, ungültige oder widersprüchliche Tokens entwerten keine Sitzung; Replay bleibt ohne zusätzliche Wirkung; ein lokaler Logout oder ein Widerruf darf nicht durch erneute Bindungsregistrierung aufgehoben werden.
- [ ] Container-, Twig- und YAML-Lint mit Custom-Tags, PHPStan, Composer Audit und Security-Review gegen denselben Quellstand dokumentieren. Kein Abschluss mit offenen hohen/kritischen Befunden.

# Abschluss und Freigabe

### Der Nachweis, den DDEV nicht liefern kann
`clubman.ddev.site` ist im lokalen Browser erreichbar, aber nicht vom Auth0-Server. Ein echter Browser-Login ist deshalb möglich; ein echter Auth0-Back-Channel-POST an diese Adresse nicht. Die lokale Simulation bleibt für die App-Abnahme sinnvoll, ersetzt aber keine Zustellung durch den Anbieter.

- [ ] Für den späteren, **separat freizugebenden Betriebsnachweis**: Auth0-Enterprise-Berechtigung, öffentlichen HTTPS-Empfang und Aktivierung der benötigten Logout-Initiatoren für den dafür vorgesehenen Client bestätigen. Die dokumentierten Discovery-Werte `backchannel_logout_supported` und `backchannel_logout_session_supported` prüfen. Den Empfangspfad eindeutig konfigurieren, die Tokenprüfung beibehalten und Fehlerzustellung überwachen. Details: [Auth0-Anleitung](https://auth0.com/docs/authenticate/login/logout/back-channel-logout/configure-back-channel-logout) und [Projekt-Betriebsanleitung](docs/operations/plesk-staging-ev003.md).
- [ ] Einen tatsächlich von Auth0 ausgelösten Logout bzw. eine freigegebene administrative Sitzungsbeendigung belegen: Auth0 meldet erfolgreiche Zustellung, Endpoint antwortet `HTTP 200`, die betroffene Clubman-Sitzung verliert beim nächsten geschützten Request den Zugriff, eine unabhängige Sitzung bleibt nutzbar. Separat prüfen und dokumentieren, welche Auth0-Aktion auslöst; eine IdP-Kontosperre nicht automatisch mit zugestelltem Logout gleichsetzen. Lokale Kontosperre ist die betriebliche Maßnahme, wenn Zustellung ausbleibt.
- [ ] Abschlussprotokoll in `README.md` und der Betriebsanleitung: Quellstand, DDEV- und DB-Version, Migrations-/CI-Lauf, positive und negative Ergebnisse beider Anmeldemodi, Recovery, A/B-Matrix, Widerrufsnachweis sowie verantwortliche Abnahme. Keine Secrets oder personenbezogenen Testartefakte. Danach den Status in `docs/requirements/Entwicklungsbacklog_Vereinsverwaltung.csv` aktualisieren.

**Entscheidungsregel:** Wenn öffentliche Zustellung unter der Vorgabe „nur DDEV, Plesk nur Produktion“ nicht nachweisbar ist, bleibt dieser Punkt offen und reale Nutzung mit Auth0 wird nicht freigegeben. Soll ein rein technischer Ticketabschluss davon getrennt werden, muss der Betreiber das ausdrücklich als separates, weiterhin blockierendes Betriebs-Gate vereinbaren; ohne diese Vereinbarung EV-003 nicht geschlossen melden. Diese Checkliste führt keine Änderungen oder Tests aus.

# Delivery Steps

### ✓ Step 1: DDEV-Ziel und Auth0-Testclient vorbereiten
Der synthetische Auth0-Testclient und das isolierte Browserziel sind eindeutig eingerichtet.
- Callback, Logoutziel, Issuer, MFA und Recovery im Testclient konfigurieren.
- Das tatsächliche lokale Web- und CLI-Ziel verifizieren und die synthetischen Identitäten eindeutig provisionieren.
- Lokale OIDC-Testwerte in `.env.local` setzen; keine Produktionswerte übernehmen.

### ! Step 2: Vorhandenen Auth0-Flow im Browser abnehmen
Echter lokaler Auth0-Login, MFA, Recovery und browserbasierter Logout sind anhand konkreter Ergebnisse belegt.
- Positive und negative Browserläufe einschließlich SSO und MFA-Abbruch durchführen.
- Recovery und anschließenden regulären Login mit Testkonto prüfen.
- Fehlende Claims oder abgewiesene Logins dokumentieren, ohne die Policy in `OidcClaimsPolicy` abzuschwächen.

### * Step 3: Lokale MFA und Installationswahl fertigstellen
Die Installation unterstützt genau den gewählten Anmeldeweg; der lokale Pfad verlangt MFA und bietet abgesicherte Wiederherstellung.
- Firewall, lokale Identitätsdaten und Login-Ansicht in `config/packages/security.yaml`, `src/Identity/` und `templates/security/` vervollständigen.
- Einrichtung, Pflicht-MFA, Recovery und Sessionentwertung implementieren und im isolierten DDEV-Schema prüfen.

###   Step 4: Scope, Einladung und Widerruf absichern
Die relevanten Release-0-Operationen verweigern Fremd- und Folgezugriffe nach Rechteentzug serverseitig.
- Den gemeinsamen Voter-/Permission-Vertrag aus den vorhandenen Tenant-/Organisation-Resolvern ausbauen.
- Einladung, Vergabe und Entzug mit Tenant-Prüfung und Audit-Anbindung ergänzen.
- A/B-, Folgeanfrage- und synthetische Back-Channel-Tests im vollständigen Guard-Lauf ausführen.

###   Step 5: EV-003-Abnahme dokumentieren
Der EV-003-Status entspricht den nachweislich erfüllten Kriterien; fehlende Betriebsnachweise blockieren die Freigabe.
- Test-, CI- und Reviewnachweise in `README.md` und der Betriebsanleitung zum geprüften Quellstand zusammenführen.
- Echte Auth0-Back-Channel-Zustellung nur unter separat freigegebenen Betriebsbedingungen belegen; andernfalls offen ausweisen.
- Den Backlog erst nach erfüllten oder ausdrücklich separat vereinbarten Abnahmekriterien auf abgeschlossen setzen.