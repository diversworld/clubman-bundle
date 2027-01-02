# Plesk-Staging `clubman.diversworld.eu` — EV-003

**Status:** Betreibercheckliste, keine Produktionsfreigabe. Die bereitgestellte Plesk-CLI-Ausgabe zeigt Commit `62e9a3c` mit lokalen Änderungen an `.env`, `composer.lock` und `config/reference.php`. Der spätere OIDC-Flow ist in diesem Checkout nicht nachgewiesen. Keine Plesk-Einstellungen oder Datenbanken wurden durch diese Arbeit geändert.

## Erforderliche Aktionen im Plesk-Konto

1. **Domain, DNS und TLS prüfen**
   - `clubman.diversworld.eu` als Subdomain/Domain dem richtigen Plesk-Abonnement zuordnen und A-/AAAA-Einträge auf den tatsächlichen Hosting-Endpunkt zeigen lassen.
   - Ein gültiges öffentliches TLS-Zertifikat für genau `clubman.diversworld.eu` ausstellen/zuordnen. HTTPS-Aufruf, Zertifikatskette und automatische Erneuerung prüfen, bevor Auth0 auf den Host zeigt.
   - Die vom Auftraggeber später geteilte `curl`-Ausgabe bestätigt ein gültiges Zertifikat mit passendem SAN `*.diversworld.eu`, Ablauf am 06.02.2027. Die automatische Erneuerung ist noch nicht nachgewiesen. Ein früherer Fehler wegen falschen Zertifikats ist damit überholt.

2. **PHP und Webroot konfigurieren**
   - Für Web-FPM und CLI PHP 8.4 aktivieren und abgleichen (`php -v`, `php -m`). Mindestens die Composer-Plattformanforderungen `ctype`, `iconv`, `PDO` und `pdo_mysql` müssen vorhanden sein; anschließend auf dem Zielserver `composer check-platform-reqs --no-dev` ausführen.
   - Das Projekt in einem privaten Anwendungsverzeichnis außerhalb des öffentlichen Webroots installieren. In Plesk ausschließlich das Symfony-Verzeichnis `public/` als Dokumentenwurzel konfigurieren. `src/`, `config/`, `vendor/`, `.env.local`, Logs und private Dateien dürfen nicht direkt öffentlich erreichbar sein.
   - Apache-/Nginx-Plesk-Routing muss Anfragen an `public/index.php` weiterreichen; PHP-Dateien dürfen nicht als Download ausgeliefert werden. Verifizieren, dass direkte Zugriffe auf `.env.local`, `composer.json` und `vendor/` nicht öffentlich möglich sind.

3. **Separates Staging-Datenbankschema anlegen**
   - Der Auftraggeber wählt für dieses Hosting MySQL/Percona. Die eingereichte Diagnose nennt Percona Server `8.0.26-16` bei `DATABASE() = information_schema`; dies ist ein Systemkatalog und kein Anwendungsschema. Die vorherige MySQL-`5.7.44`-Verbindung meldete sieben Tabellen und bleibt unverändert.
   - Der Auftraggeber bestätigte `h20292_clubman_test` ausschließlich für synthetische Tests; die bereitgestellte Katalogabfrage meldete null sichtbare Tabellen. Der vom Auftraggeber geöffnete SSH-Tunnel ist im DDEV-Webcontainer unter `127.0.0.1:13307` erreichbar; eine Datenbankanmeldung über diesen Tunnel wurde ebenfalls bestätigt. Der neue `bin/ci-test-percona` prüft zusätzlich mit der lokalen, gitignorierten `PERCONA_TEST_DATABASE_URL` das exakte Ziel, Percona-Serverkennung und null Tabellen, bevor Migrationen laufen. Migrationen und PHPUnit gegen Percona sind noch nicht ausgeführt. Ein weiteres getrenntes Schema ist für Staging nötig; das bisherige Schema nicht umstellen, migrieren oder löschen.
   - Die Installation wählt den Server über die geschützte `DATABASE_URL`; Doctrine erkennt die Serverversion automatisch oder verwendet einen explizit in der URL angegebenen Wert. Die flexible Konfiguration belegt keine Kompatibilität der Migrationen und SQL-Abfragen. MySQL-/Percona-Migrationen, Constraint- und Integrationstests müssen vor einer Staging-Freigabe in der isolierten Testdatenbank bestehen. Der MariaDB-DDEV-Testguard ist hierfür nicht geeignet und darf nicht auf ein unbekanntes Remoteziel umgebogen werden.
   - Bei vorhandenen Tabellen anhalten und erst Herkunft, Backup und Migrationsreview klären. Keine Fixtures oder Schema-Resets auf Nutzdaten anwenden; `information_schema` nie als Ziel verwenden.

4. **Quellen sicher bereitstellen und Umgebungswerte setzen**
   - Einen geprüften und freigegebenen Commit/Release der Anwendung ins private Anwendungsverzeichnis deployen. Der diagnostizierte Checkout `62e9a3c` enthält den späteren OIDC-Code nicht; lokale Änderungen müssen zuvor gesichert und einzeln überprüft werden. Kein blindes `git pull` oder Überschreiben. Keine lokalen `.env.local`, Cache-, Log- oder Testdaten vom Entwicklungsrechner kopieren.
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

   - Keine Migration auf MySQL ausführen, bevor die gesonderte Kompatibilitätsprüfung bestanden ist. Anschließend vor einer Staging-Migration das Ziel nochmals prüfen, den Bestand sichern und DDL/Backup/Restore prüfen; nur auf der ausdrücklich zugeordneten Datenbank nach Freigabe ausführen. Danach `php bin/console lint:container --env=prod`, `php bin/console asset-map:compile --env=prod` und `php bin/console cache:warmup --env=prod` ausführen.
   - Der Auftraggeber meldet einen bereits angelegten Auth0-Tenant-Admin. Das Schema, in dem der Befehl ausgeführt wurde, ist nicht nachgewiesen; keine erneute Provisionierung ohne vorherige Prüfung. Issuer/Subject nicht aus einer Client-ID ableiten; keine Rollen aus Auth0-Claims übernehmen.

7. **Staging-Abnahme**
   - `https://clubman.diversworld.eu/health/live` und `/health/ready` prüfen; Readiness bestätigt die Verbindung, nicht das korrekte Schema oder den Migrationsstand. Diese separat lesend prüfen. Anmeldung, Logout, Rückleitung nach Login sowie fehlende/falsche `state`, abgelaufene Anmeldung und nicht provisionierte Identität mit synthetischen Konten testen.
   - Back-Channel Logout mit einer echten Test-Provider-Sitzung auslösen und im selben Konto die Ablehnung der bestehenden Anwendungssitzung bei deren nächster Anfrage bestätigen. Ebenso Replay und eine zweite, nicht abgemeldete Sitzung prüfen. Keine echten Mitgliederdaten verwenden.
   - Webserver-/PHP-Logs auf Secrets, Tokens und personenbezogene Inhalte prüfen. Fehlerhafte Callback-Zustellung muss sichtbar alarmiert werden; Back-Channel-Zustellung ist kein Ersatz für lokale Identitätssperre.

## Was für EV-003 noch offen ist

- Es besteht kein direkter Plesk-Zugriff. Betreiberangaben bestätigen ein passendes Zertifikat, den älteren Checkout, ein Auth0-Konto und das Percona-Testschema `h20292_clubman_test`; die Testanmeldung über den Tunnel wurde erfolgreich ausgeführt. `bin/ci-test-percona` verlangt vor einer einmaligen Migration ein leeres Schema und bestätigt Tunnel, Benutzer, Datenbank sowie Percona 8.0. Am 01.01.2027 brach die URL-Vorprüfung zweimal vor Netzwerkzugriff ab; dadurch wurden keine Migrationen oder Tests gegen Percona ausgeführt. Ein separat zugeordnetes Staging-Schema, PHP-FPM-Konfiguration, geschützter Staging-Zugriff und öffentlicher End-to-End-Login sind nicht unabhängig verifiziert.
- Der aktuelle Code unterstützt OIDC, aber keine produktive lokale Passwort-/TOTP-Anmeldung samt sicherer MFA-Ersteinrichtung und Recovery. Eine installationsweite Auswahl zwischen lokalem MFA und OIDC ist daher noch keine fertige Funktion.
- Allgemeine rollen-/scopebasierte Voter, Widerruf/Reaktivierung über einen autorisierten Betriebsprozess und Security-/Browser-Abnahme stehen ebenfalls aus. Die lokale Symfony-/DDEV-Testsuite belegt diese produktiven Freigaben nicht.

**Folge:** EV-003 bleibt `In Arbeit`; keine Freigabe für reale Nutzer. Erst nach den Plesk-/Auth0-Aktionen und bestandener Staging-Abnahme kann eine erneute fachliche und sicherheitstechnische Review erfolgen.
