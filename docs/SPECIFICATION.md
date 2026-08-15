# Pomobo Produktspezifikation

## 1. Status und Produktdefinition

Dieses Dokument ist die verbindliche Source of Truth für Pomobo. Der Name Pomobo ist von „Pocket Money Book“ abgeleitet. Pomobo ist eine selbst hostbare Open-Source-Webanwendung zur Verwaltung virtueller Taschengeldkonten für Kinder und Familien.

Pomobo verwaltet kein echtes Geld, ist keine Banking-Software und führt keine Zahlungen oder Banktransaktionen durch. Eltern und andere Berechtigte führen ein nachvollziehbares virtuelles Buchungsjournal. Kinder können eigene Konten, Salden und Buchungen einsehen. Mehrere Benutzer dürfen je Konto unterschiedliche Rechte besitzen. Hauptgerät ist das Smartphone.

## 2. Technische Leitplanken

- PHP 8.5, Laravel 13, Blade und möglichst wenig JavaScript
- SQLite als Standarddatenbank über PDO; MariaDB/MySQL als getestete Alternative
- Mobile-first, barrierearm, deutschsprachige Version 1 und Laravel-Lokalisierung
- Docker Compose für Entwicklung und Tests, Playwright für E2E, OpenAPI 3.1
- Kein Node.js im Produktionsbetrieb
- Keine vorausgesetzten SaaS-Dienste, Redis-, Queue-Worker-, E-Mail-, externe Auth- oder Analytics-Abhängigkeiten
- MIT-Lizenz und klassischer PHP-Webserver als unterstütztes Produktionsziel

## 3. Benutzer und Authentifizierung

### Browserbasierte Erstinstallation

Ein produktionsfertiges Pomobo-Release ist nach reinem Datei-Upload ohne Composer,
Node.js, npm, SSH oder Artisan installierbar. Solange keine abgeschlossene
Installation vorliegt, leiten normale Browseraufrufe auf einen fuenfstufigen
Installer um: Systempruefung, Grundkonfiguration, Datenbank, Administrator und
Installation. SQLite ist vorausgewaehlt; MariaDB/MySQL kann nach erfolgreichem
Verbindungstest verwendet werden. Der Installer erzeugt einen kryptographisch
sicheren Anwendungsschluessel, fuehrt Migrationen aus, speichert die
Standardeinstellungen und legt genau den eingegebenen Administrator an.

Installationskonfiguration und Geheimnisse werden dauerhaft ausserhalb des
oeffentlichen Webroots in einer atomar geschriebenen PHP-Konfigurationsdatei
gespeichert; Remote-Eingaben werden nicht als frei formulierter `.env`-Text
uebernommen. Ein exklusiver Dateilock verhindert parallele Installationen. Eine
abgeschlossene Installation sperrt alle Installer-Schreiboperationen dauerhaft;
vorhandene SQLite-Dateien oder nicht leere MariaDB-Schemata werden niemals
ungefragt ueberschrieben. Fehler markieren die Installation nicht als erfolgreich
und zeigen weder Secrets noch Stacktraces.

Das bevorzugte Release-Layout verwendet `public/` als Document Root. Fuer
Apache-Shared-Hosting ohne konfigurierbaren Document Root gibt es zusaetzlich ein
reproduzierbares Archiv, das ausschliesslich oeffentliche Dateien im Hosting-Root
ablegt und saemtlichen Anwendungscode, `vendor/`, `storage/`, Konfiguration und
Datenbank in einem per `.htaccess` gesperrten internen Verzeichnis haelt.

Ein Benutzer besitzt ID, eindeutigen Benutzernamen, Anzeigenamen, optionale E-Mail-Adresse, sicheren Passwort-Hash, Administratorstatus, Aktivstatus, Erstellungs-/Änderungszeitpunkt und letzten Login. Anmeldung erfolgt mit Benutzername und Passwort. Kinder nutzen denselben Mechanismus.

Es gibt keine Selbstregistrierung, Passwort-vergessen-Funktion oder E-Mail-Resets. Nur Administratoren erstellen Benutzer, bearbeiten sie, setzen Passwörter, ändern Administratorrechte und deaktivieren Benutzer. Passwörter werden ausschließlich über sichere Laravel/PHP-Mechanismen verarbeitet.

Login wird begrenzt, die Session nach erfolgreichem Login regeneriert und erfolgreicher Login, Fehlversuch sowie Logout werden auditiert.

### Produktfortschreibung aus dem Shared-Hosting-Realbetrieb

Regelmäßige Buchungen besitzen drei gleichwertige, gleichzeitig nutzbare Trigger:
den bestehenden Artisan-Befehl, eine öffentliche `cron.php` mit einem langen,
installationsspezifischen und regenerierbaren Geheimnis sowie einen
opportunistischen Trigger nach normalen Web- und API-Antworten. Alle Trigger
verwenden ausschließlich den zentralen `RecurringTransactionService` und dessen
Datenbank-Idempotenz. Der opportunistische Fast Path verwendet einen lokalen
Minutentimestamp und einen nicht blockierenden Dateilock, sodass gewöhnliche
Requests weder auf Locks warten noch eine Scheduler-Datenbankabfrage auslösen.
Fehlende oder falsche Web-Cron-Schlüssel liefern eine unauffällige Antwort und
lösen keine Fachaktion aus. Automatisch erzeugte Buchungen werden in UI und CSV
als `Automatisch` dargestellt.

Transaktionen behalten ihren ursprünglichen Datensatz. Benutzer mit Schreibrecht
können Betrag und Notiz revisionssicher korrigieren oder eine Löschrevision mit
effektiver Wirkung null erzeugen; Typ und Original bleiben unverändert
rekonstruierbar. Das Journal zeigt nur den aktuellen effektiven Zustand und einen
Hinweis `korrigiert` beziehungsweise `gelöschte Buchung`. Revisionen speichern
Vorher/Nachher, Akteur, Zeitpunkt, Art und Version. Atomare Compare-and-swap-
Versionierung verhindert verlorene parallele Änderungen auf SQLite und MariaDB.
Administratoren dürfen die Buchung als gekennzeichnete Expertenaktion direkt auf
einen neuen fachlichen Basiszustand setzen. Dabei werden Basis- und Effektivwerte
angeglichen und alle vorhandenen normalen Buchungsrevisionen entfernt, sodass die
Buchung anschließend wie ursprünglich in diesem Zustand erstellt erscheint. Die
bereits vorhandenen Audit-Einträge bleiben unverändert erhalten; ein zusätzliches
Audit-Ereignis hält Administrator, Zeitpunkt, Transaktion, Grund, effektives
Vorher/Nachher und die Anzahl der entfernten Revisionen fest.

Eine getrennte, bestätigungspflichtige Expertenaktion erlaubt Administratoren,
eine Buchung mit verpflichtendem Grund direkt zu löschen. Sie setzt den vorhandenen
Soft-Delete-Tombstone atomar und erzeugt keine normale Buchungsrevision. Die Buchung
verschwindet dadurch aus Journal, kontoübergreifender Aktivität, Detailansicht,
API-Listen, CSV und allen Saldo-/Statistikberechnungen; ihre bisherigen Revisionen
und Audit-Einträge bleiben erhalten, werden aber in normalen Ansichten nicht mehr
angezeigt. Ein neutrales Audit-Ereignis `transaction.direct_deleted` hält Aktion,
Administrator, Zeitpunkt, Buchungs- und Kontokennung samt Kontoname, Typ,
ursprünglichen und effektiven Betrag samt Notiz, Quelle, vorherigen Sperrzustand,
Revisionsanzahl und Grund fest. Wiederholte Löschversuche erzeugen kein zweites
Audit-Ereignis. Auch gesperrte oder automatisch erzeugte Buchungen dürfen direkt
gelöscht werden; eine zugehörige automatische Regel bleibt unverändert bestehen.

Das offizielle Logo und App-Icon stammen ausschließlich aus `design-input/`.
Pomobo stellt statische optimierte Bildgrößen und ein dynamisches, nicht veraltet
gecachetes PWA-Manifest mit dem konfigurierten Anwendungsnamen bereit. Der
konfigurierte Name erscheint konsistent in Header, HTML-Titel, Login, About und
PWA-Metadaten. Neue und nicht angemeldete Benutzer verwenden `Pomobo Türkis`;
angemeldete Benutzer können dauerhaft zwischen `Klassisch`, `Blau`,
`Pomobo Türkis` und `Lila` wählen. Die Themes verwenden gemeinsame CSS-Tokens und
müssen ausreichenden Kontrast sowie sichtbare Fokuszustände bewahren.

Die Navigation verwendet ein barrierefreies Burger-Panel mit berechtigungsabhängigen
Links, Escape-/Fokussteuerung und deterministischen Rücklinks. Konto- und
Journal-Karten sind vollständige semantische Links. Schreibberechtigte und
Administratoren erreichen eine neue Buchung zusätzlich über eine semantisch vom
Kartenlink getrennte Quick-Action. Neue Buchungen entstehen auf einer eigenen
Seite und wählen standardmäßig `withdrawal` über eine zugängliche Minus/Plus-
Auswahl. Die stets sichtbare, höhenstabile Saldovorschau zeigt vor einer gültigen
Eingabe einen Gedankenstrich und danach den centgenauen erwarteten Saldo. Mobile
Journalfilter sind zunächst eingeklappt, Desktopfilter sichtbar und bündig.
Benutzersichtbar heißt die Funktion ausschließlich `Automatische Buchungen`.
Die Mindestpasswortlänge beträgt acht Zeichen; Rate Limits, Hashing und alle
übrigen Authentifizierungsschutzmaßnahmen bleiben unverändert.

Administratoren können über eine CSRF-geschützte POST-Aktion ein temporär erzeugtes,
konsistentes ZIP-Datenbankbackup mit Manifest herunterladen. SQLite verwendet
einen Datenbank-Snapshot; MariaDB/MySQL einen portablen PHP/PDO-Schema- und
Datenexport ohne Shelltool. Temporärdateien werden entfernt und nie öffentlich
abgelegt. Ein bestätigter Buchungsreset entfernt Transaktionen, Revisionen,
Runs und referenzierende Idempotenzdaten, erhält Stammdaten und setzt Regeln auf
den nächsten zukünftigen Termin. Ein zusätzlich passwort- und textbestätigter
Factory Reset entfernt alle Fachdaten und erst danach den Installationsmarker,
sodass der nächste Request wieder den Installer öffnet. Restore ist nicht Teil
dieser Produktstufe.

Pomobo enthält keine KI-Funktion und trifft keine KI-basierten Entscheidungen.
Die Projektdokumentation und About-Seite weisen transparent darauf hin, dass die
Software maßgeblich mit Unterstützung generativer KI entwickelt wurde und dass
Tests und Reviews keine eigenverantwortliche Produktionsprüfung ersetzen.

### Produktfortschreibung aus dem zweiten UX-Feedback

Die Benutzeroberfläche formatiert Eurobeträge zentral als `€ 50,00`, `-€ 2,99`
beziehungsweise `€ 0,00`. Konten werden je Benutzer in einer dauerhaft
gespeicherten persönlichen Reihenfolge angezeigt. Neue Berechtigungen erscheinen
am Ende dieser Reihenfolge.

Farbprofile werden administrativ verwaltet. Das barrierefreie Systemprofil
`Blau` ist unveränderbar, Standard für neue Benutzer und Fallback für fehlende
oder gelöschte Profile. Bestehende Theme-Schlüssel werden beim Upgrade auf die
entsprechenden Farbprofile migriert.

## 4. Persistente Geräteanmeldung

Auf persönlichen Geräten kann die Anmeldung standardmäßig 180 Tage bestehen; die Dauer ist konfigurierbar. Ein kryptographisch sicherer Device-Token wird einmalig erzeugt. In der Datenbank liegt ausschließlich sein sicherer Hash, niemals der vollständige Token.

Das Cookie ist HttpOnly, unter HTTPS Secure und SameSite=Lax. Tokens werden bei Verwendung rotiert. Logout widerruft das aktuelle Gerät. Deaktivierung, Passwortänderung/-reset und eine administrative „alle Geräte abmelden“-Aktion widerrufen alle Tokens. Es gibt keine feste IP-Bindung.

## 5. Administratoren

Administratoren dürfen systemweit Benutzer, Konten, Kontoberechtigungen, wiederkehrende Transaktionen, API-Tokens und Systemeinstellungen verwalten, Konten archivieren, Audit-Logs lesen, administrative Transaktionskorrekturen durchführen und CSV exportieren. Es gibt keine öffentliche Benutzerverwaltung.

## 6. Konten und Berechtigungen

Konten sind beliebig, besitzen ID, Name, optionale Beschreibung, Währung, Archivstatus und Zeitstempel. Standardwährung ist EUR; es gibt keine Währungsumrechnung. Konten mit Buchungen werden archiviert, nicht physisch gelöscht.

Berechtigungen werden explizit je Benutzer und Konto vergeben:

- Kein Zugriff: Konto weder sichtbar noch direkt aufrufbar.
- Lesen: Konto, Saldo und Journal sehen.
- Schreiben: enthält Lesen und erlaubt Einzahlungen sowie Ausgaben.

Nur Administratoren verwalten Rechte. Jede Prüfung erfolgt serverseitig über Policies/Gates; ausgeblendete UI ist kein Autorisierungsschutz.

## 7. Geld, Saldo und Journal

Beträge werden ausschließlich als Integer in der kleinsten Währungseinheit gespeichert und über die API übertragen. Float ist verboten. Negative Salden sind erlaubt.

Das Journal ist die Source of Truth. Saldo = Summe aktiver Einzahlungen minus Summe aktiver Ausgaben. Ein Cache darf nie die Rekonstruktion aus dem Journal verhindern.

Transaktionen besitzen ID, Konto, Typ `deposit` oder `withdrawal`, positiven Betrag, optionale Notiz, fachlichen Zeitpunkt, Erstellungszeitpunkt, erzeugenden Benutzer oder API-Token, Quelle `web`, `api`, `recurring` oder `admin`, optionale externe Referenz und Soft-Delete-Daten.

Jedes Konto kann optional eine automatische Sperrfrist in Tagen festlegen. Ohne
Frist bleibt das bisherige Verhalten erhalten. Die Frist einer Buchung beginnt
ausschließlich mit deren unverändertem `created_at`; Korrekturen verlängern sie
nicht. Fällige automatische Sperren werden persistent gespeichert und sowohl über
die vorhandenen Scheduler-Trigger als auch unmittelbar vor einer normalen
Änderung atomar festgestellt. Eine gesperrte Buchung kann von normalen
Schreibberechtigten weder korrigiert noch gelöscht werden. Administratoren dürfen
sie weiterhin direkt administrativ bearbeiten oder löschen.

Der interne Sperrzustand unterscheidet automatisch gesperrt, administrativ
gesperrt und eine dauerhafte administrative Entsperrausnahme. Eine manuell
entsperrte Buchung wird nicht erneut automatisch gesperrt, bis ein Administrator
sie wieder manuell sperrt. Automatische Sperren sowie manuelles Sperren und
Entsperren werden unveränderlich auditiert; die Sperraktionen selbst sind keine
Journalbuchungen.

Benutzer mit Schreibrecht korrigieren Betrag und Notiz oder löschen die effektive Wirkung revisionssicher; Typ und ursprünglicher Basiszustand bleiben dabei rekonstruierbar. Administratoren dürfen mit Änderungsgrund direkt einen neuen Basiszustand setzen oder eine Buchung direkt soft-löschen. Eine Direktbearbeitung entfernt ausschließlich die zugehörigen normalen Buchungsrevisionen, nicht deren bereits geschriebene Audit-Einträge. Die administrative Direktlöschung bewahrt Revisionen und Audit-Einträge. Audit speichert Administrator, Zeitpunkt, Transaktion, Aktion, Grund und den fachlich erforderlichen Vorher-Zustand. Direkt soft-gelöschte Buchungen erscheinen in keiner normalen Buchungsansicht und zählen nicht zu Saldo oder Statistiken.

## 8. Dashboard, Buchung und Historie

Nach Login begrüßt eine kompakte Zeile mit `Hallo <Name>`. Nur Konten mit mindestens Leserecht erscheinen als kompakte, vollständig klickbare Karten mit Name und Saldo; Beschreibungen bleiben der Konto-/Administrationsbearbeitung vorbehalten. Schreibberechtigte und Administratoren sehen je Karte eine getrennte kompakte Quick-Action `Neue Buchung`, Read-only-Benutzer nicht.

Die normale Kontoansicht zeigt ausschließlich den kompakten Namen-/Saldo-Kopf und unmittelbar danach die Buchungsliste. Schreibberechtigte und Administratoren erhalten am unteren Viewportrand eine dauerhafte Aktion `Neue Buchung`; sie führt auf eine eigene Seite mit Rücklink, Typ, Betrag, stabiler Saldovorschau, einzeiliger optionaler Notiz und Speichern. Read-only-Benutzer sehen die Aktion nicht und dürfen die Route serverseitig nicht aufrufen. Serverseitige Formularvalidierung ist verpflichtend und in der deutschen Oberfläche vollständig deutsch.

Die paginierte Historie ist chronologisch und filterbar nach Zeitraum, Typ und Notiztext. Betrag, Typ, Notiz, Zeitpunkt und sinnvolle Quelle/Erstellerangabe werden angezeigt. Typen unterscheiden sich nicht ausschließlich durch Farbe.

Paginierte Ansichten verwenden eine gemeinsame kompakte Navigation mit kleinen
Pfeilsymbolen, mindestens 44 Pixel großen Bedienflächen, sichtbarem Fokus und
lokalisierten Beschriftungen. Beim Öffnen einer Buchung aus einer internen Liste
führt deren Rückaktion über die native Browserhistorie zur vorherigen Seite
einschließlich Query-Parametern und Scrollposition. Die Entscheidung beruht nicht
auf Referrer, URL-Pfaden oder gespeicherten Routen. Ist keine verwendbare
Browserhistorie vorhanden, dient das zugehörige Konto als normaler Link-Fallback.
Die administrative Kontobearbeitung verwendet weiterhin kontrolliert die
Kontenliste als festen Rücklink.

Ein kleines geschlossenes Schloss kennzeichnet in Journal, kontoübergreifender
Aktivitätsliste und Buchungsdetail ausschließlich einen fachlich effektiv
gesperrten Zustand. Entsperrte, noch nicht fällige und dauerhaft administrativ
entsperrte Buchungen zeigen weder Schloss noch Platzhalter. Eine lokalisierte
Screenreader-Beschriftung vermittelt den Sperrstatus zusätzlich zum Symbol.

Eine zusätzliche paginierte Seite „Recent transactions“ zeigt kontoübergreifend
Originalbuchungen, automatische Buchungen, normale Korrekturen und normale
Löschrevisionen für alle lesbaren Konten. Maßgeblich ist der jeweilige
Ereigniszeitpunkt; dadurch steht eine neue Korrektur einer alten Buchung oben.
Admin-Direktbearbeitungen und Sperr-/Entsperraktionen erscheinen dort nicht.
Direkt gelöschte Buchungen verschwinden einschließlich ihrer bisherigen
Aktivitätsereignisse aus dieser Ansicht; die administrativen Aktionen bleiben
ausschließlich im Audit nachvollziehbar.

## 9. Wiederkehrende Transaktionen

Nur Administratoren verwalten aktive/inaktive tägliche, wöchentliche und monatliche Regeln für Einzahlung oder Ausgabe. Jede Regel besitzt Konto, Typ, Betrag, Notiz, Intervall, Start, optionales Ende und deterministischen Next-Run-Zustand.

Täglich und wöchentlich sind beliebige positive Intervalle möglich. Wöchentlich wird ein Wochentag gespeichert. Monatlich werden Monatstag und Intervall gespeichert. Fehlt etwa der 31., erfolgt die Ausführung am letzten Kalendertag des Monats.

`php artisan pomobo:run-recurring` wird empfohlen alle fünf Minuten per Cron gestartet. Fälligkeit hängt nicht vom exakten Intervall ab. Verpasste Instanzen werden vollständig und deterministisch nachgeholt. Ein Unique Constraint über Regel und `scheduled_for`, Datenbanktransaktionen und zentrale Buchungslogik verhindern Doppelbuchungen bei wiederholter oder paralleler Ausführung auf SQLite und MariaDB.

Zeitstempel werden soweit sinnvoll UTC gespeichert; Terminregeln und Anzeige verwenden die Systemeinstellung, standardmäßig Europe/Vienna, einschließlich Sommer-/Winterzeit.

## 10. REST-API und API-Tokens

Die JSON-API liegt unter `/api/v1/` und akzeptiert Bearer-Tokens ausschließlich im Authorization-Header. Administratoren erzeugen und widerrufen Tokens. Gespeichert werden ID, Name, sicherer Hash, sichtbares unsensitives Präfix, Ersteller, Zeitstempel, optionales Ablaufdatum, letzte Verwendung und Widerruf. Der vollständige Token wird einmal angezeigt und ist danach nicht rekonstruierbar oder zu loggen.

Tokenrechte sind explizit je Konto `read` oder `write`; Write enthält Read. Es gibt niemals impliziten Zugriff auf bestehende oder zukünftige Konten.

Mindestendpunkte:

- `GET /api/v1/accounts`
- `GET /api/v1/accounts/{id}`
- `GET /api/v1/accounts/{id}/balance`
- `GET /api/v1/accounts/{id}/transactions`
- `POST /api/v1/accounts/{id}/transactions`

Nicht berechtigte IDs dürfen keine Enumeration erlauben. Geldwerte sind Integer. Eine Buchungsantwort enthält ID, Account-ID, Typ, Betrag, Notiz, neuen Saldo und Zeitstempel.

Schreibzugriffe unterstützen `Idempotency-Key` im Tokenkontext. Gleicher Key und Payload liefert die ursprüngliche Response ohne zweite Buchung; anderer Payload führt zu 409. Parallele Requests erzeugen durch Unique Constraint und Transaktion nur eine Buchung.

Fehler sind konsistentes JSON mit sinnvollen Codes, insbesondere 200, 201, 400, 401, 403, 404, 409, 422, 429 und 500. Produktion zeigt keine Stacktraces. `docs/openapi.yaml` entspricht den Routen und README enthält curl-Beispiele.

## 11. PWA, Sprache und Einstellungen

Pomobo besitzt Manifest, lokale Icons/Assets, mobile Meta-Tags, Standalone-Modus und Homescreen-Installation. Es gibt keine Offline-Buchung und bei Verbindungsfehler nie eine vorgetäuschte erfolgreiche Buchung.

Englisch ist die Standardsprache für neue oder noch nicht konfigurierte
Installationen; Deutsch bleibt vollständig unterstützt. Explizit gespeicherte
System- und Benutzer-Sprachen werden bei Updates niemals überschrieben. Texte
werden über Laravel-Lokalisierung zentralisiert. Systemeinstellungen umfassen
mindestens:

- `application_name=Pomobo`
- `default_currency=EUR`
- `timezone=Europe/Vienna`
- `persistent_login_days=180`
- `transactions_per_page`
- `language=en`

## 12. CSV und Audit

Administratoren exportieren Kontotransaktionen als tabellenkompatible CSV mit Datum, Typ, Betrag, Währung, Notiz, Ersteller und Quelle.

Audit protokolliert Login erfolgreich/fehlgeschlagen, Logout, Benutzererstellung/-änderung/-deaktivierung, Passwort- und Adminstatusänderung, Kontoerstellung/-änderung/-archivierung, Rechteänderung, normale und administrative Buchungsaktionen, wiederkehrende Regeln, API-Token-Lebenszyklus und relevante Einstellungen.

Audit enthält niemals Passwörter, Cookies, vollständige Device-/API-Tokens oder Authorization-Header.

## 13. Security und Datenschutz

Pflicht sind Eloquent/Prepared Statements, serverseitige Policies/Gates, CSRF, Blade-Escaping, Validierung, Mass-Assignment-Schutz, sichere Sessions/Cookies/Passwort-Hashes, Session-Regeneration, Rate Limits, sichere Token-Hashes, Idempotenz, Audit, sichere Fehler und relevante Security-Header. Keine Fachaktion wird nur im Frontend geschützt.

Pomobo verwendet standardmäßig keine Tracker, Werbung, externe Telemetrie oder extern vorausgesetzte Schriftarten und bleibt vollständig lokal betreibbar.

## 14. Relationales Datenmodell

Mindestens: `users`, `device_tokens`, `accounts`, `account_permissions`, `transactions`, `recurring_transactions`, `recurring_transaction_runs`, `api_tokens`, `api_token_permissions`, `api_idempotency`, `audit_logs`, `settings`.

Foreign Keys, Unique Constraints, Indizes und ON-DELETE-Regeln sichern Integrität und funktionieren auf SQLite sowie MariaDB.

## 15. Business-Services

Controller bleiben dünn. Fachlogik wird mindestens in TransactionService, Balance/AccountService, Berechtigungslogik/Policies, RecurringTransactionService, ApiTokenService, DeviceTokenService und AuditService getrennt.

Web, API, Recurring und Administration verwenden dieselbe zentrale Buchungs- und Saldologik.

## 16. Mobile und Barrierefreiheit

Die Oberfläche ist responsive, touch-freundlich, ohne Hover-only-Aktionen, mit großen Zielen, gut lesbarer Betragseingabe, klaren Fokuszuständen, semantischem HTML, Labels, Tastaturbedienung und Screenreader-Bezeichnungen. Informationen werden nie ausschließlich farblich vermittelt. Desktop bleibt vollständig nutzbar. Playwright testet Desktop- und Mobile-Chromium.

## 17. Nicht Bestandteil des MVP

Keine echten Bankkonten, Zahlungen, Überweisungen, Karten, Open Banking, Kryptowährungen, Wechselkurse, Push-Nachrichten, E-Mail-Systeme, Selbstregistrierung, E-Mail-Passwortreset, Aufgaben/Chores, Sparziele, Zinsen, native Apps oder echte Offline-Transaktionen.

## 18. Testpflichten

Automatisierte Tests decken mindestens ab:

- Auth: Login, Fehlpasswort, inaktiv, Device-Login, ungültiger Token, Logout, Tokenwiderruf bei Passwort/Deaktivierung
- Autorisierung: kein Zugriff, Read, Write, manipulierte IDs, Admin, archivierte Konten
- Journal: Ein-/Auszahlung, negativer und centgenauer Saldo, Parallelität, Gegenbuchung, Soft Delete, Adminänderung
- Recurring: täglich/wöchentlich/monatlich und Intervalle, Monatsende, Ende/inaktiv, Missed Runs, Unique Constraints auf SQLite sowie echte parallele Runner auf MariaDB
- API: gültig/ungültig/abgelaufen/widerrufen, Konto-Rechte, Enumeration, Buchung, Idempotenz einschließlich Konflikt, Unique Constraints auf SQLite und echte Parallelität auf MariaDB, Rate Limit
- Audit: relevante Events vorhanden, sensible Werte abwesend
- Installer: uninstalled redirect/system checks, SQLite setup, APP_KEY, migrations, first admin, permanent lock, existing data refusal, invalid MariaDB, parallel attempts, and secret-free errors

Ein separater Clean-Release-E2E-Test installiert das fertig gepackte Shared-Hosting-Archiv ausschließlich im Browser, meldet den erzeugten Administrator neu an, erstellt Konto und Buchung, startet PHP neu und weist persistente Daten nach.

Ein vollständiger deterministischer E2E-Haupttest bildet Admin, Mama, Papa, Anna, Konto/Rechte, Webbuchungen, Read-only-Sicht, doppelt gestartete wiederkehrende Buchung, Read-/Write-API-Tokens, API-Buchung, korrekten Endsaldo und einen nicht berechtigten Benutzer ab.

## 19. Implementierungsphasen

A. Authentifizierung, Benutzer, Admin, Device-Tokens und Rate Limits.
B. Konten, Rechte, Policies und Dashboard.
C. TransactionService, Saldo, Journal, Filter, Admin-Korrekturen, Soft Delete und Audit.
D. Wiederkehrende Regeln, Admin-UI, Scheduling, Cron, Missed Runs, Idempotenz und Concurrency.
E. API-Tokens, Rechte, Endpunkte, API-Idempotenz, Rate Limits und OpenAPI.
F. Einstellungen, CSV, PWA, Lokalisierung, Accessibility/Mobile Review sowie Betriebsdokumentation.

Nach jeder Phase: Git-Status und Diff prüfen, `composer verify`, relevante zusätzliche Tests und Playwright ausführen, SQLite und MariaDB berücksichtigen und erst bei Grün lokal committen. Kein Push oder destruktiver Git-Befehl.

## 20. Definition of Done

Fertig bedeutet: Installation, Login und sicherer Persistenz-Login; Benutzer-, Konto- und Rechteverwaltung; Ein-/Auszahlungen, negative Salden und unveränderbares Journal; auditierbare Admin-Korrektur; wiederkehrende und nachgeholte idempotente Buchungen; berechtigte idempotente API; Audit, CSV, Einstellungen, PWA, mobile/barrierearme Bedienung, aktuelle OpenAPI-/Betriebsdokumentation; ein vollständig browsergesteuertes grünes Familien-Hauptszenario auf Desktop und Mobile; grüne SQLite-, MariaDB-, Playwright- und `composer verify`-Ergebnisse.

Zur Definition of Done gehören außerdem byte-reproduzierbare Release-ZIPs mit Produktions-Dependencies und Assets sowie ein grüner Browser-Installer-/Neustart-Test ohne Composer oder npm im entpackten Artefakt.


## 21. Produktstand für v1.0.0

Die Administrationsliste automatischer Buchungen zeigt unabhängig vom internen
Catch-up-Zustand ausschließlich den ersten geplanten Termin nach dem aktuellen
Datum in der konfigurierten Zeitzone. Wöchentliche Regeln richten ihre Termine
am gewählten ISO-Wochentag aus. Ein möglicherweise überfälliges `next_run_on`
bleibt davon getrennt und wird vom Scheduler weiterhin vollständig nachgeholt.
Administratoren können automatische Regeln nach eindeutiger Bestätigung löschen;
bereits erzeugte Journalbuchungen und Auditdaten bleiben dabei unverändert.

Pomobo unterstützt Deutsch und Englisch über eine zentrale Locale-Registry.
Die Installation beginnt mit der Sprachauswahl, speichert die Systemsprache und
ermöglicht jedem Benutzer eine eigene Sprache. Öffentliche Seiten verwenden die
Systemsprache, angemeldete Seiten vorrangig die Benutzersprache. Geld-, Datums-,
Validierungs- und Systemakteur-Darstellungen werden erst beim Rendern lokalisiert.

Release-Archive enthalten ein maschinenlesbares `pomobo-release.json` mit
Paketversion, Pakettyp und Quellcommit. Diese Metadaten sind die Runtime-Quelle
für die Versionsanzeige und die Paketprüfung. Pomobo `1.0.0` enthält den
integrierten Web-Updater. Für zukünftige Versionen können
Shared-Hosting-Installationen ein geprüftes Shared-Root-Paket bevorzugt über die
Administration einspielen. Der Updater erstellt vorher ein geschütztes Backup,
validiert und staged das Paket, schützt persistente Pfade, sperrt parallele
Updates und führt ausschließlich vorwärts gerichtete Laravel-Migrationen aus.
Für ältere Prerelease- oder Testinstallationen wird eine saubere Neuinstallation
von `1.0.0` empfohlen, sofern deren persistente Daten nicht erhalten werden müssen;
ein spezieller Prerelease-zu-`1.0.0`-Migrationspfad ist nicht vorgeschrieben. Der
dokumentierte manuelle Shared-Hosting-/FTP-Weg bleibt als allgemeiner Fallback
verfügbar.
