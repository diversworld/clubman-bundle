# Plesk-Staging `clubman.diversworld.eu` — EV-003

**Status:** Vorbereitungs- und Betreibercheckliste. Die Anwendung ist nach Angabe des Betreibers noch nicht auf Plesk installiert. Es wurden keine Plesk-Einstellungen, Datenbank oder Auth0-Konfiguration geändert. Eine externe Nur-Lese-TLS-Prüfung ergab DNS-Auflösung auf `91.203.111.14`, aber ein nicht zum Host passendes Zertifikat (siehe unten). Diese Checkliste ist keine Produktionsfreigabe.

## Erforderliche Aktionen im Plesk-Konto

1. **Domain, DNS und TLS prüfen**
   - `clubman.diversworld.eu` als Subdomain/Domain dem richtigen Plesk-Abonnement zuordnen und A-/AAAA-Einträge auf den tatsächlichen Hosting-Endpunkt zeigen lassen.
   - Ein gültiges öffentliches TLS-Zertifikat für genau `clubman.diversworld.eu` ausstellen/zuordnen. HTTPS-Aufruf, Zertifikatskette und automatische Erneuerung prüfen, bevor Auth0 auf den Host zeigt.
   - Beobachtung am 31.12.2026: `clubman.diversworld.eu` löste auf `91.203.111.14` auf. Der SNI-Aufruf lieferte ein Zertifikat mit SAN `*.configcenter.info`, `configcenter.info` und `www.configcenter.info`; verifiziertes HTTPS scheiterte mit curl-Fehler 60 (Hostname stimmt nicht überein). Vor jedem Auth0-Callback oder Staging-Login muss Plesk/der Hostingprovider die richtige Domainzuordnung und ein gültiges Zertifikat samt automatischer Erneuerung einrichten. Die IP muss der Betreiber mit dem tatsächlichen Plesk-Hosting-Endpunkt abgleichen; die Auflösung allein bestätigt keine Domainkontrolle.

2. **PHP und Webroot konfigurieren**
   - Für Web-FPM und CLI PHP 8.4 aktivieren und abgleichen (`php -v`, `php -m`). Mindestens die Composer-Plattformanforderungen `ctype`, `iconv`, `PDO` und `pdo_mysql` müssen vorhanden sein; anschließend auf dem Zielserver `composer check-platform-reqs --no-dev` ausführen.
   - Das Projekt in einem privaten Anwendungsverzeichnis außerhalb des öffentlichen Webroots installieren. In Plesk ausschließlich das Symfony-Verzeichnis `public/` als Dokumentenwurzel konfigurieren. `src/`, `config/`, `vendor/`, `.env.local`, Logs und private Dateien dürfen nicht direkt öffentlich erreichbar sein.
   - Apache-/Nginx-Plesk-Routing muss Anfragen an `public/index.php` weiterreichen; PHP-Dateien dürfen nicht als Download ausgeliefert werden. Verifizieren, dass direkte Zugriffe auf `.env.local`, `composer.json` und `vendor/` nicht öffentlich möglich sind.

3. **Separates Staging-Datenbankschema anlegen**
   - Für Staging eine eigene MariaDB-Datenbank und einen minimal berechtigten DB-Benutzer anlegen. Nicht die lokale DDEV-Datenbank und nicht ein bestehendes Produktivschema verwenden.
   - Auf Plesk die tatsächliche Version mit `SELECT VERSION(), DATABASE();` feststellen. `config/packages/doctrine.yaml` setzt derzeit `mariadb-11.8.9`; wenn der Hostingserver eine andere MariaDB-Version bereitstellt, vor Deployment die Doctrine-Version gezielt auf die bestätigte Version anpassen und in DDEV testen. PostgreSQL ist ausgeschlossen.
   - Vor der ersten Migration Datenbankname und leeres/isoliertes Schema bestätigen. Bei bereits vorhandenen Tabellen anhalten und erst Herkunft, Backup und Migrationsreview klären. Keine Fixtures oder Schema-Resets auf Nutzdaten anwenden.

4. **Quellen sicher bereitstellen und Umgebungswerte setzen**
   - Einen freigegebenen Commit/Release der Anwendung ins private Anwendungsverzeichnis deployen. Keine lokalen `.env.local`, Cache-, Log- oder Testdaten vom Entwicklungsrechner kopieren.
   - `APP_ENV=prod`, `APP_DEBUG=0`, ein eindeutiges zufälliges `APP_SECRET` und eine `DATABASE_URL` mit den vom Plesk-Provider mitgeteilten DB-Parametern als geschützte PHP-FPM-/CLI-Umgebungsvariablen oder in einer Datei außerhalb des Webroots setzen. Zugangsdaten URL-kodieren und nie in Git, Tickets oder Logs schreiben.
   - OIDC für diesen Auth0-Staging-Client erst nach abgeschlossener HTTPS-/Callback-Konfiguration aktivieren:

     ```dotenv
     OIDC_ENABLED=1
     OIDC_ISSUER=https://dev-2l38o6mibclo5mlw.us.auth0.com/
     OIDC_CLIENT_ID=<Auth0-Regular-Web-Application-Client-ID>
     OIDC_CLIENT_SECRET=<in-Plesk-Secret-Store>
     OIDC_REDIRECT_URI=https://clubman.diversworld.eu/login/oidc/callback
     OIDC_POST_LOGOUT_REDIRECT_URI=https://clubman.diversworld.eu/login
     OIDC_TOKEN_ENDPOINT_AUTH_METHOD=client_secret_basic
     ```

     Die Client-ID und das Secret müssen aus dem Auth0-Dashboard stammen. Das Secret ausschließlich im geschützten Plesk-Secret-/PHP-FPM-Environment setzen, nicht hier eintragen. `OIDC_ISSUER` muss bytegenau mit `issuer` aus Auth0 Discovery übereinstimmen.

5. **Auth0-Client konfigurieren**
   - In der Regular Web Application als erlaubte Callback-URL exakt `https://clubman.diversworld.eu/login/oidc/callback` und als Allowed Logout URL exakt `https://clubman.diversworld.eu/login` eintragen.
   - Back-Channel Logout nur aktivieren, wenn die Funktion für diesen Tenant freigeschaltet ist. Den Back-Channel-Endpunkt exakt auf `https://clubman.diversworld.eu/login/oidc/backchannel-logout` setzen und die Discovery-Metadaten auf `backchannel_logout_supported=true`, `backchannel_logout_session_supported=true` sowie `end_session_endpoint` prüfen.
   - Eine Auth0-Policy für verpflichtende MFA privilegierter Konten konfigurieren. Mit einem synthetischen Testkonto nachweisen, dass das ID-Token `amr` mit `mfa`, `sid` und `sub` liefert. MFA-Recovery und die tatsächliche Back-Channel-Zustellung ebenfalls im Testtenant ausführen; Betreiberangaben zum Enterprise-Plan, MFA und Recovery ersetzen diese Laufzeitabnahme nicht.

6. **Abhängigkeiten, Migration und erstmaliges Konto**
   - Im privaten Projektverzeichnis, mit exakt den gesetzten Produktions-/Staging-Environment-Werten und ohne Secrets im Output:

     ```sh
     composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader
     composer check-platform-reqs --no-dev
     php bin/console about --env=prod
     php bin/console doctrine:query:sql 'SELECT VERSION(), DATABASE()' --env=prod
     php bin/console doctrine:migrations:status --env=prod
     ```

   - Vor `doctrine:migrations:migrate --env=prod --no-interaction` das Ziel nochmals prüfen und ein Backup erstellen. Migration nur auf der bestätigten, dedizierten Staging-Datenbank nach Review anwenden. Danach `php bin/console lint:container --env=prod`, `php bin/console asset-map:compile --env=prod` und `php bin/console cache:warmup --env=prod` ausführen.
   - Erst nach der Migration einen Vereinsadmin mit dem tatsächlichen Auth0-`sub` und exakten Issuer provisionieren (`php bin/console app:user:create-admin ...`). Issuer/Subject nicht aus einer Client-ID ableiten; keine Rollen aus Auth0-Claims übernehmen.

7. **Staging-Abnahme**
   - `https://clubman.diversworld.eu/health/live` und `/health/ready` prüfen; Readiness muss Datenbankverbindung und korrektes Schema bestätigen. Anmeldung, Logout, Rückleitung nach Login sowie fehlende/falsche `state`, abgelaufene Anmeldung und nicht provisionierte Identität mit synthetischen Konten testen.
   - Back-Channel Logout mit einer echten Test-Provider-Sitzung auslösen und im selben Konto die Ablehnung der bestehenden Anwendungssitzung bei deren nächster Anfrage bestätigen. Ebenso Replay und eine zweite, nicht abgemeldete Sitzung prüfen. Keine echten Mitgliederdaten verwenden.
   - Webserver-/PHP-Logs auf Secrets, Tokens und personenbezogene Inhalte prüfen. Fehlerhafte Callback-Zustellung muss sichtbar alarmiert werden; Back-Channel-Zustellung ist kein Ersatz für lokale Identitätssperre.

## Was für EV-003 noch offen ist

- Kein Plesk-Zugriff wurde bereitgestellt; Quellen sind dort noch nicht vorhanden. DNS löst auf `91.203.111.14`, aber das aktuell präsentierte Zertifikat passt nicht zum Host und verhindert verifiziertes HTTPS. Installation, tatsächliche Plesk-Domainzuordnung, Datenbankversion/-schema, PHP-FPM/CLI, Auth0-Client und öffentlicher End-to-End-Login sind nicht verifiziert.
- Der aktuelle Code unterstützt OIDC, aber keine produktive lokale Passwort-/TOTP-Anmeldung samt sicherer MFA-Ersteinrichtung und Recovery. Eine installationsweite Auswahl zwischen lokalem MFA und OIDC ist daher noch keine fertige Funktion.
- Allgemeine rollen-/scopebasierte Voter, Widerruf/Reaktivierung über einen autorisierten Betriebsprozess und Security-/Browser-Abnahme stehen ebenfalls aus. Die lokale Symfony-/DDEV-Testsuite belegt diese produktiven Freigaben nicht.

**Folge:** EV-003 bleibt `In Arbeit`; keine Freigabe für reale Nutzer. Erst nach den Plesk-/Auth0-Aktionen und bestandener Staging-Abnahme kann eine erneute fachliche und sicherheitstechnische Review erfolgen.
