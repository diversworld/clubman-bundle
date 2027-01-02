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
   - In **Applications → Applications** eine `Regular Web Application` für die serverseitige Symfony-Anwendung verwenden. Unter **Settings** exakt `https://clubman.diversworld.eu/login/oidc/callback` bei **Allowed Callback URLs** und exakt `https://clubman.diversworld.eu/login` bei **Allowed Logout URLs** eintragen. Keine Wildcards und kein HTTP verwenden. **Allowed Web Origins** nicht pauschal öffnen: die Twig-Anwendung verwendet keinen Browser-OIDC-Client und benötigt dafür normalerweise keinen CORS-Origin.
   - Unter **Advanced Settings → OAuth** nur **Authorization Code** als benötigten Grant aktivieren; Implicit, Password/ROPG und Client Credentials nicht für den Browser-Login einschalten. **Token Endpoint Authentication Method** muss zu `OIDC_TOKEN_ENDPOINT_AUTH_METHOD=client_secret_basic` passen und in Auth0 Discovery für den Token-Endpunkt angeboten werden. Falls das Dashboard/Discovery die Methode nicht unterstützt, nicht stillschweigend den Codewert ändern, sondern Integration und dokumentierte Auth0-Methode gemeinsam prüfen.
   - Den Issuer aus `https://dev-2l38o6mibclo5mlw.us.auth0.com/.well-known/openid-configuration` exakt übernehmen. Issuer, Auth0-Domain, Client und Callback müssen derselben Auth0-Anwendung entsprechen; nicht Login mit einer Custom Domain starten und gleichzeitig einen anderen Issuer validieren. Die App fordert momentan ausschließlich `openid` an und verknüpft Konten über das exakte Paar `iss` + `sub`.
   - In **Applications → Applications → Clubman → Settings → OpenID Connect Back-Channel Logout** die **Back-Channel Logout URI** exakt auf `https://clubman.diversworld.eu/login/oidc/backchannel-logout` setzen und speichern. Auth0 stellt diese Funktion laut [Dokumentation](https://auth0.com/docs/authenticate/login/logout/back-channel-logout) nur Enterprise-Tenants bereit; Discovery muss `backchannel_logout_supported=true`, `backchannel_logout_session_supported=true` und einen `end_session_endpoint` ausweisen. Der Endpoint muss öffentlich per HTTPS erreichbar sein und serverseitig Auth0-Logout-Tokens prüfen. Falls Plesk-Passwortschutz oder WAF davorliegt, diese konkrete URL gezielt für die signierte Auth0-Zustellung freigeben; die ganze Anwendung nicht ungeschützt öffnen. Die erfolgreiche Zustellung und der lokale Sessionwiderruf müssen im synthetischen Staging-Test nachgewiesen werden.
   - In **Back-Channel Logout Initiators** mindestens `rp-logout` und `idp-logout` einschalten; Auth0 dokumentiert diese als standardmäßig erforderliche Initiatoren. Wenn ein anderes Auth0-Ereignis (z. B. Administrator widerruft eine Sitzung) zwingend lokalen Logout auslösen soll, dieses separat auswählen und testen. Die Initiatoren lösen keine Sitzung selbst aus, sondern senden nur Logout-Tokens, wenn ein entsprechendes Session-Ende-Ereignis tatsächlich eintritt. Falls die Dashboard-Option fehlt, beim Management-API-Update der Clientkonfiguration `backchannel_logout_initiators` verwenden; keinen Management-API-Token in die Anwendung oder dieses Repository übernehmen. Siehe [Initiatoren konfigurieren](https://auth0.com/docs/authenticate/login/logout/back-channel-logout/oidc-back-channel-logout-initiators).
    - Unter **Security → Multi-factor Auth** mindestens einen geeigneten Faktor aktivieren. Wenn dieser Auth0-Tenant ausschließlich Clubman bedient, **Require Multi-factor Auth → Always** wählen. Bei gemeinsam genutztem Tenant in **Actions → Flows → Login** eine `Post Login`-Action anlegen, die nur für die exakte Clubman-Client-ID `api.multifactor.enable('any')` aufruft, und die Action in den Login-Flow einhängen; keinen Ausnahmepfad für Vereinsadmins anlegen. Action und Policy dürfen nicht bloß erstellt, sondern müssen aktiviert und mit einem synthetischen Konto ausgeführt werden. Nach erfolgreichem Challenge muss Auth0 ein ID-Token mit `amr` als String-Array mit Eintrag `mfa`, `sid` und `sub` liefern. Die Anwendung weist das Callback andernfalls zurück. `amr` nicht selbst als vermeintlichen MFA-Nachweis in einem Action-Claim erzeugen. Siehe [Auth0 MFA- und Step-up-Konfiguration](https://auth0.com/docs/secure/multi-factor-authentication/step-up-authentication/configure-step-up-authentication-for-web-apps) und [MFA-Auswahl mit Actions](https://auth0.com/docs/secure/multi-factor-authentication/customize-mfa/customize-mfa-selection-universal-login).
   - Recovery Codes beziehungsweise den freigegebenen Auth0-Recovery-Weg aktivieren und einmal mit dem synthetischen Konto praktisch testen. Danach einen **IdP-initiierten** und einen **RP-initiierten** Logout auslösen, die Back-Channel-Zustellung sowie Replay-Ablehnung prüfen und mit zwei parallelen Anwendungssitzungen bestätigen, dass nur die passende Provider-`sid` widerrufen wird. Betreiberangaben zum Enterprise-Plan, MFA und Recovery sind noch keine Laufzeitabnahme.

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

## Konkrete Auth0-Werte und Abnahmebelege

Für die konfigurierte Auth0-Domain sind die Werte derzeit:

| Auth0-Einstellung | Exakter Wert / Aktion |
| --- | --- |
| Application Type | `Regular Web Application` |
| Allowed Callback URLs | `https://clubman.diversworld.eu/login/oidc/callback` |
| Allowed Logout URLs | `https://clubman.diversworld.eu/login` |
| Back Channel Logout URI | `https://clubman.diversworld.eu/login/oidc/backchannel-logout` |
| Logout initiators | Mindestens `rp-logout` und `idp-logout`; zusätzliche Ereignisse nur nach ausdrücklicher Auswahl und Test |
| OIDC Issuer | `https://dev-2l38o6mibclo5mlw.us.auth0.com/` (muss bytegenau Discovery-`issuer` entsprechen) |
| Client authentication | `client_secret_basic`, sofern Auth0 Discovery diese Methode am Token-Endpunkt anbietet |
| MFA | für die Clubman-Anwendung erzwungen; ID-Token enthält `amr` mit `mfa` |
| Claims | gültig signiertes `iss`, `aud`, `exp`, `nonce`, `sub`, `sid`; keine Rollen aus Claims übernehmen |
| PKCE | Authorization Code mit `S256`; Symfony speichert `state`, `nonce` und Verifier serverseitig in der Session |
| Scope | derzeit ausschließlich `openid`; es werden weder Profil-/E-Mail-Claims noch ein Auth0-API-Audience angefordert |

Die Auth0-Anwendung muss außerdem die passende Back-Channel-Logout-Funktion für den Tenant ausweisen. Auth0 erwartet für eine gültige Back-Channel-Anfrage einen erfolgreichen `HTTP 200`; bei fehlgeschlagenem `HTTP 400` wird derselbe Logout nicht automatisch erneut zugestellt. `clubman.diversworld.eu` darf für den Browser-Callback und Auth0s Server-zu-Server-Backchannel nicht an einer unerfüllbaren Basic-Auth-Challenge hängen. Falls der gesamte Webauftritt weiter passwortgeschützt werden muss, ist mindestens der Back-Channel-Pfad gezielt von diesem vorgeschalteten Schutz auszunehmen und gegen WAF-/Rate-Limit-Blockaden zu testen. Das ist keine Aufforderung, den Schutz für die restliche Staging-Seite abzuschalten. Details: [Auth0 Back-Channel Logout konfigurieren](https://auth0.com/docs/authenticate/login/logout/back-channel-logout/configure-back-channel-logout).

**Wichtige Einschränkung:** Back-Channel Logout ist ein Zustellmechanismus, kein Beweis, dass jede Auth0-Kontosperre oder jeder Widerruf sofort an jede Anwendung gelangt. Auth0-Initiatoren müssen zur tatsächlichen Logout-Aktion passen, die Anwendung muss Events korrekt verarbeiten, und die Zustellung muss beobachtet werden. Die App-Sitzungswiderrufung ist erst abgenommen, wenn genau die betroffene Session beim nächsten Request abgelehnt und ein Replay ebenfalls abgewiesen wird.

Nach dem Deployment des OIDC-fähigen Quellstands und dem Setzen der oben genannten geschützten Plesk-Umgebungswerte bitte ausschließlich folgende **nicht geheimen** Belege für die Abnahme sichern: Discovery-Metadaten ohne Tokens, Callback-/Logout-Statuscodes, `amr`/`sid`-Vorhandensein ohne vollständiges ID-Token, erfolgreiche MFA-Recovery, zwei Sitzungs-IDs mit gezieltem Widerruf sowie Replay-/Fehlerszenarien. Client-Secret, Authorization Codes, Cookies, vollständige Tokens und personenbezogene Logs nie in Tickets oder Chat kopieren.

## Was für EV-003 noch offen ist

- Es besteht kein direkter Plesk-Zugriff. Betreiberangaben bestätigen ein gültiges Zertifikat, den älteren Checkout `62e9a3c`, ein Auth0-Konto und das ausschließlich für Tests vorgesehene Percona-Schema `h20292_clubman_test`; die manuelle Anmeldung über den Tunnel wurde lesend bestätigt. Bei einem späteren Migrationstestversuch auf diesem entfernten Schema trat Fehler `3780` auf; anschließend meldete die Plesk-Diagnose für `doctrine_migration_versions` Fehler `1932`. Der daraus entstandene Schemastand ist ungeklärt und wurde nicht bereinigt oder erneut migriert. Nach der Klarstellung, dass lokal entwickelt/getestet und Plesk später produktiv genutzt werden soll, wurden weitere Remote-Tests eingestellt. Die lokale DDEV-Testverbindung hat derzeit keinen Zugriff auf Schema `test`; deshalb wurden in diesem Arbeitslauf keine Datenbankmigrationen ausgeführt. Plesk-PHP-FPM-Konfiguration, Produktionsschema und öffentliche End-to-End-Abnahme sind nicht unabhängig verifiziert.
- Der aktuelle Code unterstützt OIDC, aber keine produktive lokale Passwort-/TOTP-Anmeldung samt sicherer MFA-Ersteinrichtung und Recovery. Eine installationsweite Auswahl zwischen lokalem MFA und OIDC ist daher noch keine fertige Funktion.
- Ein gemeinsamer Tenant-Voter schützt lokale Club-Admin- und Trainer-Scopes. Die Trainer-HTML-Route `/app/v/{clubId}/organization-units` ist ergänzt und in der Vereinsauswahl erscheinen Trainervereine nur nach erfolgreicher Voter-Prüfung; die tatsächliche DB-/Staging-/Browser-Abnahme fehlt. Die Implementierung deckt nicht die gesamte Rollenmatrix aus dem Pflichtenheft ab.
- Das vorliegende Plesk-Checkout ist laut letzter SSH-Ausgabe weiterhin der ältere Commit `62e9a3c`; der aktuelle OIDC-Code und die neuen UI-/Voter-Änderungen sind dort nicht nachgewiesen. Es gibt keinen direkten Plesk-Zugriff aus dieser Entwicklungsumgebung.
- EV-004: `AuditEventRecorder` protokolliert jetzt den bestehenden Provisionierungs-Admin-Grant strukturiert innerhalb der Tenant-Transaktion; Migration `Version20270102103000` ist nicht angewendet oder DB-getestet. Runtime-DB-Rechte ohne `UPDATE`/`DELETE`, vollständige Rollengrant-/Widerrufs-Auditierung und private Dateiablage mit Quarantäne/Scan, S3-Adapter und tenantgebundenem Download-Voter fehlen. EV-005 benötigt weiter produktive fachliche idempotente Handler, echte Metrik-/Alarmierung sowie Restore-Übung mit bestätigten RPO/RTO. EV-006 benötigt vollständige Portalnavigation und 375-px-/Tastatur-Browserprüfung.
- Die vom Betreiber bestätigte Auth0-Policy, das Testkonto und Recovery wurden nicht unabhängig verifiziert. Back-Channel-Zustellung, sofortige Anbieterwiderrufswirkung und die Plesk-MySQL-/Percona-Migrationskompatibilität sind nicht nachgewiesen.
- Die Admin-Shell zeigt nur bereits umgesetzte Bereiche; eine freigegebene Mitgliederportal-Navigation und Portal-Anwendungsfälle fehlen. Login-/Startlayout und fokussierbare Eingaben wurden für 375 CSS-Pixel verbessert, das ist keine vollständige Browser-/Tastatur- oder WCAG-Abnahme.

**Folge:** EV-003 bis EV-006 bleiben `In Arbeit` beziehungsweise blockiert; keine Freigabe für reale Nutzer. Nach den Plesk-/Auth0-Aktionen, echter Staging-Abnahme und den übrigen Ticketkriterien ist eine erneute fachliche und sicherheitstechnische Review erforderlich.
