# Auth0 lokal in DDEV und späterer Produktivbetrieb auf Plesk — EV-003

**Geltungsbereich:** Ausschließlich DDEV für Entwicklung und Tests. `clubman.diversworld.eu` auf Dogado/Plesk ist nur für den späteren Produktivbetrieb vorgesehen, nicht als Staging oder Testziel. Der Dateiname bleibt für vorhandene Links erhalten. Diese Anleitung ist keine Produktionsfreigabe.

## 1. Auth0-Clients strikt trennen

In **Applications → Applications → Settings** je Umgebung eine eigene **Regular Web Application** verwenden, mit eigener Client-ID, eigenem Secret und getrennten Benutzerverbindungen. Nach Möglichkeit Test- und Produktionskonten auch in getrennten Auth0-Tenants führen. Keine Produktionsbenutzer oder Secrets in DDEV übernehmen.

| Auth0-Feld | Jetzt: DDEV-Testclient | Später: Plesk-Produktionsclient |
| --- | --- | --- |
| **Allowed Callback URLs** | `https://clubman.ddev.site/login/oidc/callback` | `https://clubman.diversworld.eu/login/oidc/callback` |
| **Allowed Logout URLs** | `https://clubman.ddev.site/login` | `https://clubman.diversworld.eu/login` |
| **OpenID Connect Back-Channel Logout URI** | Nicht auf DDEV oder Plesk zeigen lassen; Zustellung lokal mittels synthetischem Provider prüfen | `https://clubman.diversworld.eu/login/oidc/backchannel-logout` |
| **Grant Types** | `Authorization Code`; PKCE `S256` im Clubman-Client | Wie Testclient |
| **Token Endpoint Authentication Method** | `Basic` (`client_secret_basic`); muss zu Symfony und Discovery passen | Wie Testclient |
| **ID Token Signature Algorithm** | `RS256` | `RS256` |

Keine Wildcards, Produktions-URLs im Testclient oder DDEV-URLs im Produktionsclient eintragen. Für den serverseitigen Login sind weder `Implicit`, `Password`/ROPG noch `Client Credentials` oder Wildcard-Origins nötig. Clubman fordert nur `openid` an und verwendet keine Rollen aus Auth0-Claims. `client_secret_post` ist ebenfalls zulässig, wenn es auf beiden Seiten konsistent eingestellt ist.

Für den bestehenden Auth0-Tenant ist der [Discovery-Endpunkt](https://dev-2l38o6mibclo5mlw.us.auth0.com/.well-known/openid-configuration) maßgeblich. Der dort veröffentlichte Issuer ist `https://dev-2l38o6mibclo5mlw.us.auth0.com/` einschließlich abschließendem Schrägstrich. Bei getrennten Tenants pro Client den eigenen Discovery-Issuer übernehmen. Für Logout-Funktionen `end_session_endpoint` sowie `backchannel_logout_supported=true` und `backchannel_logout_session_supported=true` am tatsächlich verwendeten Issuer bestätigen. Tenant-Metadaten allein belegen keine Client-Konfiguration oder Zustellung.

## 2. MFA und Recovery im Auth0-Dashboard erzwingen

1. Unter **Security → Multi-factor Auth** einen zugelassenen Faktor (z. B. OTP) und den vorgesehenen Recovery-Weg konfigurieren. In einem ausschließlich für Clubman genutzten Tenant kann **Require Multi-factor Auth → Always** verwendet werden.
2. Bei gemeinsam genutztem Tenant keine globale Einstellung ungeprüft ändern. Unter **Actions → Flows → Login** eine bereitgestellte und aktiv eingebundene Post-Login-Action gezielt auf die Clubman-Client-ID beschränken und MFA mittels `api.multifactor.enable('any', { allowRememberBrowser: false })` anfordern. Die tatsächliche Challenge für neue und bestehende SSO-Sitzungen prüfen; keinen `amr`-Nachweis selbst erzeugen.
3. Das von Auth0 signierte ID-Token muss ein `amr`-Array mit `mfa` sowie `sid` und `sub` enthalten. Keine Ausnahmen für Admins und keine Lockerung, falls der Testclient die Claims nicht liefert. Ein Clubman-Konto vorab explizit dem exakten Paar `iss`/`sub` zuordnen; aus einer Client-ID folgt kein `sub`.
4. Mit synthetischem Konto in einer frischen Browsersitzung Erstanmeldung, Login mit MFA, verworfene Challenge und Recovery praktisch ausführen. Anschließend normalen MFA-Login erneut prüfen. Auth0 kann bei stiller SSO-Erneuerung `amr` weglassen; bestehende SSO-Sitzungen separat prüfen und fehlende Claims nicht als erfolgreich werten. Nur das Ergebnis dokumentieren, keine Tokens, OTPs oder Recovery-Codes teilen.

Referenzen: [Auth0 MFA aktivieren](https://auth0.com/docs/secure/multi-factor-authentication/enable-mfa), [Auth0 Step-up für Webanwendungen](https://auth0.com/docs/secure/multi-factor-authentication/step-up-authentication/configure-step-up-authentication-for-web-apps).

## 3. Lokal in DDEV abnehmen

1. Im vorhandenen DDEV-Dienst ausschließlich isolierte Schemas für synthetische Testdaten verwenden. `bin/ci-test` akzeptiert das ausdrücklich erwartete Schema `test` oder `test_<suffix>` und MariaDB beziehungsweise MySQL `8.4`. Der normale lokale Testpfad ist `test`; das zuvor nicht vorhandene `test_mysql84_rehearsal` wurde leer geprüft und für eine frische MySQL-8.4-Migrationsqualifizierung verwendet. Das bereits vorhandene `test_mysql84` blieb unberührt. Das Anwendungsschema `db` nicht migrieren; keine entfernte Datenbank verwenden.
2. Erst nach geprüftem Schema und Provisionierung des synthetischen Kontos die [lokalen OIDC-Werte](../../README.md#auth0-lokale-entwicklung-und-spätere-produktion) setzen. Im lokalen Browser `https://clubman.ddev.site/login` öffnen. Browser-Callback und RP-Logout benötigen ein im Browser vertrautes DDEV-Zertifikat; sie brauchen keine öffentliche DDEV-Adresse. Einen Auth0-Client, der ohne konfigurierten öffentlichen Logout-Endpunkt kein `sid` liefert, nicht durch Absenken der Claim-Prüfung kompatibel machen.
3. OIDC/MFA/Recovery, Rechteentzug beim nächsten Request und Team-A/B-Grenzen prüfen. Die Back-Channel-Logik mit synthetischem Provider lokal prüfen: Sitzung A entwerten, unabhängige Sitzung B erhalten, Replay und ungültige Tokens verweigern. Den realen Auth0-POST nicht als geprüft melden: Er kann DDEV ohne öffentlichen Endpunkt nicht erreichen. Kein Tunnel, keine Veröffentlichung der lokalen App, kein Plesk-Ersatztest.
4. EV-004: Rollenvergabe und -entzug im Audit nachvollziehen, keine IBAN in Audit oder Logs, Änderung/Löschung mit Runtime-Rolle verweigern; mit synthetischen Dateien Quarantäne, Scan, privaten S3-Adapter und A/B-Download getrennt prüfen. EV-005: Worker-Abbruch und Wiederaufnahme mit idempotenter Wirkung, Alarmierung und Restore im isolierten lokalen Datenbestand belegen; RPO/RTO messen. EV-006: autorisierte Admin- und Portalnavigation auf Desktop und bei 375 CSS-Pixeln per Tastatur prüfen; fremde UI- und API-Zugriffe müssen verweigert werden.

## 4. Spätere Plesk-Produktivbereitstellung (separate Freigabe)

Erst nach Freigabe einen geprüften Release ausrollen. Der historisch diagnostizierte Checkout `62e9a3c` enthält den späteren OIDC-Flow nicht; lokale Änderungen nicht überschreiben. Nur `public/` als Webroot, gültiges öffentliches TLS mit automatischer Erneuerung und PHP `8.4` für PHP-FPM und CLI einrichten. Das Produktionsschema und seine Plattform geschützt über `DATABASE_URL` konfigurieren. Installationswahl und automatische Plattformdetektion ersetzen keine Qualifizierung der konkreten MySQL-/Percona-Version. Das historische entfernte Testschema nicht benutzen, migrieren oder zurücksetzen.

Für PHP-FPM und CLI dieselben geschützten Produktionswerte setzen (`APP_SECRET`, `DATABASE_URL` und OIDC-Secrets nie in Git oder Deployment-Artefakte kopieren). Vor einer tatsächlichen Migration Ziel, Versionskompatibilität und Backup/Restore freigeben. Keine Testdaten oder lokalen Konfigurationsdateien kopieren. `OIDC_ENABLED=0` lassen, bis der geprüfte Release, seine Routen und Auth0-Produktionskonfiguration zur Freigabe bereitstehen:

```dotenv
APP_ENV=prod
APP_DEBUG=0
OIDC_ENABLED=0
OIDC_ISSUER=https://dev-2l38o6mibclo5mlw.us.auth0.com/
OIDC_CLIENT_ID=<Client-ID-aus-Auth0>
OIDC_CLIENT_SECRET=<nur-im-Plesk-Secret-Store>
OIDC_REDIRECT_URI=https://clubman.diversworld.eu/login/oidc/callback
OIDC_POST_LOGOUT_REDIRECT_URI=https://clubman.diversworld.eu/login
OIDC_TOKEN_ENDPOINT_AUTH_METHOD=client_secret_basic
```

Für den späteren Produktivclient verlangt [Auth0 Back-Channel Logout](https://auth0.com/docs/authenticate/login/logout/back-channel-logout/configure-back-channel-logout) einen hierfür berechtigten Tenant (Enterprise) und einen öffentlich erreichbaren HTTPS-Endpunkt. Unter **Back-Channel Logout Initiators** `rp-logout` und `idp-logout` sowie bei Bedarf ausdrücklich freigegebene administrative Sitzungsereignisse aktivieren. Der Server-zu-Server-POST darf nicht durch Basic Auth blockiert werden; nur den konkreten Pfad entsprechend behandeln, ohne die serverseitige Prüfung signierter Logout-Tokens abzuschalten. Auth0 erwartet bei erfolgreicher Zustellung `HTTP 200`. Fehlzustellungen überwachen, lokale Identitätssperre als Betriebsmaßnahme beibehalten und keine sofortige providerseitige Sperrwirkung ohne Zustellnachweis behaupten.

Eine echte öffentliche Provider-Zustellung erfordert einen separat freigegebenen Betriebsnachweis. Das ist keine Erlaubnis, Plesk für Entwicklung, PHPUnit, synthetische Fixtures oder Restore-Übungen zu verwenden. Ohne diesen Nachweis bleibt die Auth0-Integration für reale Nutzer nicht freigegeben.

## Was für EV-003 noch offen ist

- Es besteht kein direkter Plesk-Zugriff. Betreiberangaben bestätigen ein gültiges Zertifikat, den älteren Checkout `62e9a3c`, ein Auth0-Konto und das entfernte Percona-Schema `h20292_clubman_test`. Ein früherer Migrationstestversuch dort meldete Fehler `3780`; die Plesk-Diagnose meldete anschließend Fehler `1932` für `doctrine_migration_versions`. Dieser entfernte Schemastand ist ungeklärt und wurde nicht bereinigt oder erneut migriert; Plesk wird nicht als Entwicklungs- oder Testumgebung verwendet. Lokal in DDEV wurde das zuvor fehlende Schema `test_mysql84_rehearsal` leer geprüft und danach auf MySQL `8.4.13` mit allen 11 Migrationen sowie 109 Tests/404 Assertions erfolgreich qualifiziert. Das vorhandene Schema `test_mysql84` wurde nicht verändert. `.env.test.local` zeigt danach wieder auf das reguläre Testschema `test`. Anwendungsschema `db` und DDEV-Konfiguration blieben unverändert. Plesk-PHP-FPM-Konfiguration, Produktionsschema und öffentliche Auth0-Ende-zu-Ende-Abnahme sind nicht unabhängig verifiziert.
- Der aktuelle Code unterstützt OIDC, aber keine produktive lokale Passwort-/TOTP-Anmeldung samt sicherer MFA-Ersteinrichtung und Recovery. Eine installationsweite Auswahl zwischen lokalem MFA und OIDC ist daher noch keine fertige Funktion.
- Ein gemeinsamer Tenant-Voter schützt lokale Club-Admin- und Trainer-Scopes. Die Trainer-HTML-Route `/app/v/{clubId}/organization-units` ist ergänzt und in der Vereinsauswahl erscheinen Trainervereine nur nach erfolgreicher Voter-Prüfung; die lokale DB-/Browser-Abnahme fehlt. Die Implementierung deckt nicht die gesamte Rollenmatrix aus dem Pflichtenheft ab.
- Das vorliegende Plesk-Checkout ist laut letzter SSH-Ausgabe weiterhin der ältere Commit `62e9a3c`; der aktuelle OIDC-Code und die neuen UI-/Voter-Änderungen sind dort nicht nachgewiesen. Es gibt keinen direkten Plesk-Zugriff aus dieser Entwicklungsumgebung.
- EV-004: `AuditEventRecorder` protokolliert den Provisionierungs-Admin-Grant strukturiert innerhalb der Tenant-Transaktion; `Version20270102103000` wurde im frischen DDEV-Schema `test_mysql84_rehearsal` migriert. Runtime-DB-Rechte ohne `UPDATE`/`DELETE`, vollständige Rollenvergabe-/Widerrufs-Auditierung und private Dateiablage mit Quarantäne/Scan, S3-Adapter und tenantgebundenem Download-Voter fehlen. EV-005 benötigt weiter produktive fachliche idempotente Handler, echte Metrik-/Alarmierung sowie Restore-Übung mit bestätigten RPO/RTO. EV-006 benötigt vollständige Portalnavigation und eine 375-px-/Tastaturabnahme für autorisierte Admin- und Portalabläufe.
- Die vom Betreiber bestätigte Auth0-Policy, das Testkonto und Recovery wurden nicht unabhängig verifiziert. Back-Channel-Zustellung, sofortige Anbieterwiderrufswirkung und die Plesk-MySQL-/Percona-Migrationskompatibilität sind nicht nachgewiesen.
- Die Admin-Shell zeigt nur bereits umgesetzte Bereiche; eine freigegebene Mitgliederportal-Navigation und Portal-Anwendungsfälle fehlen. Am 02.01.2027 wurde im IDE-Browser ausschließlich die Loginseite bei 375 × 812 CSS-Pixeln visuell geprüft; die gemeinsame Basisvorlage bindet nun das Designsystem ein. Das ersetzt keine 375-px-/Tastatur-/Screenreader-Abnahme des Admin-Dashboards und eines funktionsfähigen Mitgliederportals.

**Folge:** EV-003 bis EV-006 bleiben `In Arbeit` beziehungsweise blockiert; keine Freigabe für reale Nutzer. Die DDEV-MySQL-8.4-Migrationsstrecke ist qualifiziert, aber das ersetzt keine lokale MFA-Alternative, keinen allgemeinen Permission-/Voter-Nachweis, keine echte Auth0-/Back-Channel-Abnahme und keine EV-004-bis-EV-006-Abnahme. `EV-007` bis `EV-014` bleiben bis zur technischen Release-0-Abnahme unbegonnen. Die spätere Produktionsbereitstellung auf Plesk ist eine separate Freigabe.
