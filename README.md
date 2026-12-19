# QuietCount

[![Tests](https://github.com/chrishoppe/quietcount-analytics/actions/workflows/tests.yml/badge.svg)](https://github.com/chrishoppe/quietcount-analytics/actions/workflows/tests.yml)
[![Version](https://img.shields.io/github/v/release/chrishoppe/quietcount-analytics?label=Version)](https://github.com/chrishoppe/quietcount-analytics/releases/latest)
[![PHP 7.4 bis 8.5](https://img.shields.io/badge/PHP-7.4%20%E2%80%93%208.5-777bb4)](#voraussetzungen)
[![Downloads](https://img.shields.io/github/downloads/chrishoppe/quietcount-analytics/total?label=Downloads)](https://github.com/chrishoppe/quietcount-analytics/releases)
[![Lizenz: MIT](https://img.shields.io/github/license/chrishoppe/quietcount-analytics?label=Lizenz)](LICENSE)

**Web Analytics. Einfach. Lokal.** – zählt leise und datenschutzfreundlich.

Self-hosted Web Analytics für einfachen PHP-Webspace: Keine Cookies, keine Datenbank, keine Daten bei Dritten.

**Projektseite:** [dev.chrishoppe.de/quietcount](https://dev.chrishoppe.de/quietcount/)

![QuietCount-Dashboard mit Besuchern, Besuchen, Seitenaufrufen, Live-Besuchern und Traffic pro Tag](docs/screenshot-dashboard.png)

![Quellen, letzte Besuche und Aktivität nach Wochentag und Uhrzeit](docs/screenshot-details.png)

<sub>Screenshots mit Beispieldaten.</sub>

## Was QuietCount kann

- **Die wichtigsten Zahlen auf einen Blick:** Besucher, Besuche, Seitenaufrufe, Live-Besucher, Verweildauer, Bounce Rate und Vergleich mit dem Vorzeitraum.
- **Woher Besucher kommen:** Suchmaschinen, Social Media, Newsletter, andere Websites und eigene Kampagnen (UTM).
- **Was sie ansehen:** Top-, Einstiegs- und Ausstiegsseiten, Klicks, Formulare, Downloads, E-Mail- und Telefon-Links, kaputte Links (404) und wonach in der Suche der Website gesucht wird.
- **Ziele:** etwa Anfragen oder Anrufe zählen, mit Conversion-Rate und bester Quelle; Vorlagen für Danke-Seite, Formular, Newsletter und Bestellung.
- **Kampagnen-Links:** Links mit UTM-Parametern für Newsletter, Social Media oder Flyer direkt in QuietCount bauen und kopieren.
- **Notizen im Verlauf:** Tage beschriften, etwa „Newsletter verschickt“, damit später klar ist, woher eine Spitze kam.
- **Filter per Klick:** eine Seite, Quelle, ein Land oder Gerät anklicken, und das ganze Dashboard zeigt nur diese Besuche.
- **Ladezeiten:** Web-Vitals wie LCP, CLS und INP, gemessen in echten Browsern.
- **Teilen:** ein geheimer Link, über den Kunden oder Kollegen das Dashboard ohne Passwort ansehen.
- **Wochenbericht:** montags eine Mail mit den Zahlen der Vorwoche, ohne Mailkonto und ohne Cronjob.
- **Datenschutzfreundlich:** keine Cookies, keine Roh-IP, Länder werden lokal erkannt, alte Daten automatisch gelöscht.
- **Einfach zu betreiben:** eine PHP-Seite und Textdateien, ohne Datenbank; Updates per Klick, WordPress-Plugin, Hilfe-Seite mit allen Begriffen.

## Voraussetzungen

- PHP 7.4 oder neuer
- Schreibrechte in `analytics/data`
- Apache mit `.htaccess` (üblich bei Webspace); für nginx und andere Server siehe [Server ohne .htaccess](#server-ohne-htaccess)
- Keine Datenbank, keine Shell, kein Build-Prozess

## Installation

Es gibt zwei Wege, je nachdem, ob die Website mit WordPress läuft:

| | Download | So geht es |
|---|---|---|
| **Mit WordPress** | `QuietCount-WordPress-x.y.z.zip` | Plugin hochladen, Passwort vergeben, ein Klick. Das Plugin installiert QuietCount und bindet den Tracking-Code ein. Siehe [WordPress](#wordpress). |
| **Ohne WordPress** | `QuietCount-x.y.z.zip` | Ordner `analytics` per FTP hochladen, Setup aufrufen, Tracking-Code einfügen. Schritte folgen hier. |

Beide Dateien liegen unter [Releases](https://github.com/chrishoppe/quietcount-analytics/releases/latest). Es braucht jeweils nur eine davon.

### Ohne WordPress

1. Unter [Releases](https://github.com/chrishoppe/quietcount-analytics/releases/latest) die neueste `QuietCount-x.y.z.zip` herunterladen und entpacken (nicht „Code → Download ZIP“, das enthält auch Entwicklerwerkzeuge).
2. Den Ordner `analytics` auf den Webspace hochladen, inklusive der versteckten `.htaccess`-Dateien (in `analytics/`, `data/`, `backup/` und `geo/`; am Mac im Finder mit Cmd + Shift + Punkt einblenden, im FTP-Programm die Anzeige versteckter Dateien einschalten). Sie sperren die Daten nach außen und sorgen für die sauberen Adressen; fehlt eine, meldet das der Systemstatus. Das ZIP enthält bewusst keine `config.php`: Bei einer Neuinstallation legt das Setup sie automatisch aus `config.example.php` an. Ist der Ordner nicht beschreibbar, zeigt das Setup einen Hinweis; dann `config.example.php` von Hand in `config.php` umbenennen.
3. `https://example.com/analytics/setup` im Browser öffnen (ohne `mod_rewrite`: `setup.php`).
4. Domain, Dashboard-Passwort und Optionen speichern.
5. Den angezeigten Tracking-Code in die Website einfügen, am besten direkt vor `</body>`.
6. `setup.php` nach erfolgreicher Einrichtung löschen.
7. Dashboard öffnen: `https://example.com/analytics/dashboard` (ohne `mod_rewrite`: `dashboard.php`)

Tracking-Code:

```html
<script defer src="/analytics/tracker.js?v=2.9.2" data-site="website"></script>
```

Alternativ kann `analytics/config.php` manuell angepasst werden.

## Integration

Nach dem Login ist der Tracking-Code jederzeit unter `Integration` kopierbar. Die Seite zeigt außerdem Projekt-Domain, Konfiguration, Opt-out-/Opt-in-Links und Systemstatus.

Darunter erklärt die Seite `Hilfe` alle Begriffe und Möglichkeiten kurz, von Besuchern und Bounce Rate über Quellen, Ziele und Web-Vitals bis zu Teilen-Link, Opt-out und Tracker-Optionen. Ein Suchfeld findet einzelne Begriffe.

## WordPress

Für WordPress-Websites gibt es ein Plugin (`QuietCount-WordPress-x.y.z.zip` im Release, Quelle in `wordpress/quietcount/`). Es installiert QuietCount gleich mit; das große ZIP und ein Upload per FTP sind nicht nötig:

1. `QuietCount-WordPress-x.y.z.zip` unter [Releases](https://github.com/chrishoppe/quietcount-analytics/releases/latest) herunterladen (nicht entpacken) und unter "Plugins > Installieren > Plugin hochladen" einspielen und aktivieren.
2. Im Menüpunkt "QuietCount" ein Passwort für das Dashboard vergeben und auf "QuietCount installieren" klicken.

Das Plugin lädt dann das aktuelle QuietCount von GitHub, prüft es gegen die Prüfsumme des Releases und legt es als Ordner `analytics` neben `wp-admin` ab (ist der Name schon vergeben: `quietcount` oder `statistik`). Domain und Zeitzone übernimmt es aus WordPress; das Passwort wird nur als Prüfsumme in der `config.php` von QuietCount gespeichert, nicht in WordPress. Danach zählt QuietCount sofort.

Ist QuietCount schon installiert, erkennt das Plugin den Ordner auf demselben Server von selbst. Liegt es auf einer anderen Domain (z. B. eine zentrale Installation für mehrere Websites), lässt sich deren Adresse von Hand eintragen. Darf WordPress auf dem Server keine Ordner anlegen, bleibt der Weg von Hand: Den Ordner `analytics` wie oben hochladen und das Setup ausführen.

Die Seite "QuietCount" in WordPress zeigt den Status, einen Knopf zum Dashboard und bei einer Installation auf demselben Server Besucher, Besuche und Seitenaufrufe von heute. Dafür fragt WordPress QuietCount auf dem eigenen Server ab und weist sich mit einer kurzlebigen Signatur aus dem geheimen Schlüssel der `config.php` aus; sie gilt nur für diese drei Zahlen, nicht für das Dashboard.

Das Plugin bindet den Tracking-Code auf allen Seiten ein, zählt eingeloggte Benutzer standardmäßig nicht mit und übernimmt bei einer Installation auf demselben Server automatisch deren Version, sodass `tracker.js?v=` nach Updates nicht von Hand angepasst werden muss. Das Dashboard behält sein eigenes Passwort.

Neue Versionen des Plugins zeigt WordPress (ab 5.8) wie bei jedem anderen Plugin unter "Plugins" und "Dashboard > Aktualisierungen" an, mit Changelog unter "Details ansehen" und auf Wunsch als automatisches Update. Dafür fragt der Server etwa zweimal am Tag bei GitHub nach dem neuesten Release, Besucherdaten werden dabei nicht übertragen. Installiert wird das ZIP nur, wenn es mit der Prüfsumme des Releases übereinstimmt. QuietCount selbst wird weiterhin im eigenen Dashboard aktualisiert.

Wird das Plugin deaktiviert oder gelöscht, bleibt QuietCount selbst auf dem Server: Der Ordner `analytics` mit allen Daten und das Dashboard sind weiter da, es kommen nur keine neuen Besuche mehr dazu. Nach einer erneuten Installation erkennt das Plugin den Ordner und zählt weiter. Wer QuietCount ganz entfernen will, löscht zusätzlich den Ordner `analytics` per FTP.

## Saubere Adressen

Auf Apache-Webspace mit `mod_rewrite` sind die Seiten ohne Endung erreichbar: `/analytics/dashboard`, `/analytics/integration`, `/analytics/hilfe` und `/analytics/setup`. Die Regeln stehen in `analytics/.htaccess`; Die Adressen mit `.php` laden weiterhin direkt, etwa `/analytics/dashboard.php`. So bleibt das Dashboard erreichbar, falls ein Server die Adressen ohne Endung einmal nicht auflöst. `/analytics/` führt immer zum Dashboard, auch ohne die Regeln. Ohne `mod_rewrite` (oder auf nginx) erkennt QuietCount das und verlinkt weiter die `.php`-Adressen, es funktioniert also beides.

Die `.htaccess` schaltet außerdem `MultiViews` ab. Ist das beim Hoster an, endet `/analytics/dashboard` sonst mit „Not Found“. Erlaubt ein Hoster in der `.htaccess` keine `Options`, antwortet der Ordner `analytics` mit Fehler 500. Das Update per Klick prüft das vorher und lässt die Zeile dann weg. Wer von Hand installiert, löscht in diesem Fall die Zeile `Options -MultiViews`.

## Server ohne .htaccess

Die Ordner `analytics/data` (Statistiken), `analytics/backup` (Sicherungen) und `analytics/geo` sind über `.htaccess`-Dateien nach außen gesperrt. Das funktioniert auf Apache, wie ihn fast jeder Webspace nutzt. nginx, Caddy und ein Apache ohne `AllowOverride` beachten diese Dateien nicht; dort muss die Sperre in die Server-Konfiguration. Für nginx:

```nginx
location ~ ^/analytics/(data|backup|geo)/ {
    deny all;
}
```

QuietCount prüft das selbst: Sind die Daten von außen lesbar, zeigen Dashboard und Integrationsseite einen roten Warnhinweis. Alternativ lassen sich die Ordner aus dem Web-Verzeichnis herausnehmen, indem in `config.php` bei `DATA_DIR` und `BACKUP_DIR` ein Pfad außerhalb eingetragen wird.

## Opt-out für eigene Besuche

Links aus dem Dashboard (Top-Seiten, letzte Besuche usw.) tragen die Markierung `#qc-skip`. Der Tracker zählt solche Aufrufe nicht mit, ebenso alle weiteren Seiten in diesem Tab, und entfernt die Markierung sofort wieder aus der Adresse. So tauchen eigene Kontrollbesuche nicht in den Zahlen auf.

Die Markierung lässt sich auch selbst anhängen, auch an Adressen mit Anker: `https://example.com/#qc-skip`, `https://example.com/#kontakt#qc-skip` oder `https://example.com/#kontakt&qc-skip`. Der Anker bleibt erhalten, die Seite springt wie gewohnt dorthin.

Auf der Integrationsseite lässt sich mit "Dieses Gerät nicht zählen" der eigene Browser dauerhaft ausnehmen. Das funktioniert, wenn QuietCount unter derselben Adresse läuft wie die Website (z. B. `example.com/analytics`; `www.example.com` gilt als andere Adresse).

Alternativ, auch für andere Domains, Tracking im aktuellen Browser deaktivieren:

```text
https://example.com/?rum=disable
```

Tracking wieder aktivieren:

```text
https://example.com/?rum=enable
```

Der Zusatz verschwindet danach aus der Adresszeile. Das Opt-out gilt pro Browser und Gerät. `?rum=enable` hebt auch "Dieses Gerät nicht zählen" wieder auf.

## Pfad-Tracking

In `analytics/config.php` steuerbar:

```php
const TRACK_HASH = true;
const TRACK_QUERY_STRING = false;
const TREAT_SUBDOMAINS_AS_INTERNAL = false;
```

Mit `TRACK_HASH = true` werden Anker wie `/#section` in Top-Seiten, Einstiegsseiten, Ausstiegsseiten und Letzte Besuche sichtbar.

Mit `TRACK_QUERY_STRING = false` werden Query-Strings aus Datenschutzgründen nicht in den sichtbaren Pfad übernommen.

Mit `TREAT_SUBDOMAINS_AS_INTERNAL = false` werden Subdomains wie `koeln.example.com` als Referrer angezeigt.

Mit `TRACK_QUERY_STRING = false` werden Query-Strings auch nicht in der gespeicherten URL und im Referrer abgelegt. UTM-Parameter werden trotzdem ausgewertet.

Auch mit `TRACK_QUERY_STRING = true` werden Tracking-Parameter von Werbe- und Social-Plattformen nie gespeichert, zum Beispiel `fbclid`, `gclid`, `msclkid`, `igshid`, `sfnsn` und alle `utm_*`-Parameter. Eigene Parameter wie `?q=...` bleiben sichtbar. Klick-IDs werden vorher noch zur Quellen-Erkennung genutzt: Ein Besuch mit `fbclid`, aber ohne Referrer (typisch für die Instagram- und Facebook-App), zählt als Social Media statt als Direkt. Ältere Einträge werden in Dashboard und CSV-Export genauso bereinigt angezeigt. Fragmente (`#...`) werden in URL und Referrer nie gespeichert; im Pfad erscheinen nur einfache Anker, wenn `TRACK_HASH = true` ist.

## Proxy / CDN (z. B. Cloudflare)

Standardmäßig wird die IP aus `REMOTE_ADDR` verwendet. Header wie `X-Forwarded-For` oder `CF-Connecting-IP` werden nur ausgewertet, wenn die Anfrage von einem eingetragenen Proxy kommt:

```php
const TRUSTED_PROXIES = ['173.245.48.0/20', '2400:cb00::/32']; // Beispiel: Cloudflare-Bereiche
```

Läuft die Website hinter Cloudflare oder einem Reverse-Proxy, müssen dessen IP-Bereiche hier eingetragen werden, sonst zeigt die Geo-Auswertung den Standort des Proxys.

## Länder und Städte

Länder werden immer lokal erkannt, über die mitgelieferte Datenbank in `analytics/geo` ("IP to Country Lite" von [DB-IP](https://db-ip.com), Lizenz CC BY 4.0). Dabei verlässt keine IP-Adresse den Server.

Städte gibt es nur, wenn auf der Integrationsseite "Städte über externen Dienst" eingeschaltet ist (`ENABLE_GEO_LOOKUP = true`). Dann wird die IP-Adresse an `GEO_PROVIDER_URL` (standardmäßig ipwho.is) gesendet. Neue Installationen haben das ausgeschaltet; das sollte in der Datenschutzerklärung erwähnt werden, wenn es aktiv ist. Liefert der Dienst einen Ort, übernimmt QuietCount auch das Land aus seiner Antwort, damit Stadt und Land zusammenpassen. Manche Adressen, etwa von iCloud Private Relay oder aus Mobilfunknetzen, ordnen die beiden Quellen sonst unterschiedlichen Ländern zu.

Länder-Datenbank aktualisieren (DB-IP veröffentlicht monatlich eine neue Fassung):

```bash
php tools/build_geo_country.php dbip-country-lite-JJJJ-MM.csv.gz
```

## Login-Schutz

- Nach 5 Fehlversuchen wird der Login für diese IP 15 Minuten gesperrt (`analytics/data/login_attempts.json`).
- Ohne eigenes Passwort (Standardwert `bitte-aendern` oder weniger als 8 Zeichen) ist kein Login möglich. Bitte `setup.php` ausführen oder `DASHBOARD_PASSWORD_HASH` setzen.
- Nach dem Login bleibt das Gerät 30 Tage angemeldet, auch wenn Browser oder App geschlossen werden (signiertes Cookie `qc_remember`, HttpOnly). "Logout" meldet das Gerät sofort ab; ein Passwortwechsel meldet alle gemerkten Geräte ab.
- Das Passwort lässt sich im Dashboard unter Integration > "Passwort ändern" ändern. Dafür ist das aktuelle Passwort nötig; die Login-Sperre gilt auch hier. Gespeichert wird nur der Hash. Andere angemeldete Geräte werden danach abgemeldet.
- Unter Integration > "Gefahrenzone" lassen sich alle Statistiken löschen (Einstellungen bleiben) oder QuietCount komplett zurücksetzen (danach geht es mit dem Setup weiter). Nötig sind das Passwort und das Wort LÖSCHEN; vorher wird automatisch ein Backup in `analytics/backup` angelegt. Nach dem Zurücksetzen kann nur der Browser, der zurückgesetzt hat, das neue Setup ausführen (sonst `config.php` per FTP löschen).

## Filter

Ein Klick auf eine Seite, eine Quelle, ein Land, ein Gerät, einen Browser, ein Event oder ein Ziel filtert das ganze Dashboard nach den Besuchen, auf die das zutrifft. Mehrere Filter lassen sich kombinieren und stehen als Chips oben im Dashboard, ein Klick auf das ✕ entfernt sie wieder. Der CSV-Export übernimmt die gesetzten Filter.

## Links, Downloads, E-Mail und Telefon

Der Tracker zählt Klicks auf Links zu anderen Websites, auf Dateien (z. B. PDF, ZIP, Office-Dateien oder Links mit `download`-Attribut) sowie auf `mailto:`- und `tel:`-Links automatisch. Das Dashboard zeigt sie unter "Events, Links & Fehler" in den Karten "Ausgehende Links", "Downloads" und "E-Mail & Telefon". Von Links zu anderen Websites speichert QuietCount nur Adresse und Pfad, ohne Parameter. Ein Link mit `data-track-event="Name"` zählt stattdessen als eigenes Event; Bereiche mit `data-track-ignore` werden nicht erfasst.

## Nicht gefundene Seiten (404)

Die Karte "Nicht gefunden (404)" unter "Inhalte" zeigt, welche Adressen auf der Fehlerseite gelandet sind und woher die Besuche kamen (z. B. `Intern: /blog` für einen kaputten Link auf der eigenen Website). QuietCount erkennt eine Fehlerseite an ihrem Titel ("404", "Seite nicht gefunden", "Page not found"). Hat die Fehlerseite einen anderen Titel, das Attribut `data-not-found` am Tracker-Code der Fehlerseite ergänzen:

```html
<script defer src="/analytics/tracker.js" data-site="example.com" data-not-found></script>
```

Das WordPress-Plugin setzt das Attribut auf Fehlerseiten automatisch.

## Suche auf der Website

Die Karte "Suche auf der Website" unter "Inhalte" zeigt, wonach Besucher in der Suche der eigenen Website suchen. Gezählt werden Adressen mit `?s=` (WordPress), `?q=`, `?search=`, `?query=` oder `?suche=`. Jeder Begriff zählt je Besuch einmal, ein Klick darauf filtert das Dashboard. Gespeichert wird nur der Suchbegriff, klein geschrieben; E-Mail-Adressen und längere Zahlenfolgen werden vorher ersetzt, die übrigen Parameter der Adresse nicht gespeichert. Abschaltbar unter Integration > "Konfiguration" ("Suchbegriffe erfassen", `SITE_SEARCH` in `config.php`); dann fällt die Karte weg. Der Textvorschlag für die Datenschutzerklärung erwähnt die Suche, solange sie eingeschaltet ist.

## Notizen

Mit "Notiz hinzufügen" oben rechts in der Karte "Traffic pro Tag" lässt sich ein Tag beschriften, etwa "Newsletter verschickt". Ein Punkt im Diagramm markiert den Tag, der Text erscheint beim Darüberfahren und in der Liste unter dem Diagramm. Notizen liegen in `analytics/data/notes.json`, gehören zum Backup und sind nur angemeldet zu sehen, nicht über den Teilen-Link.

## Ziele

Unter Integration > "Ziele" lassen sich bis zu 20 Ziele anlegen (`GOALS` in `config.php`):

- **Seite aufgerufen**: Ein Pfad wie `/danke` (mit oder ohne `/` am Ende); mit `*` am Ende zählen alle Unterseiten, z. B. `/shop/*`.
- **Event ausgelöst**: Der Name eines Events, wie er unter "Events & Klicks" erscheint, oder ein Eintrag aus den Karten "Ausgehende Links", "Downloads" und "E-Mail & Telefon" (z. B. `Telefon: +49221123456` oder `preisliste.pdf`). Groß- und Kleinschreibung spielt keine Rolle.

Das Dashboard zeigt für jedes Ziel die Abschlüsse (Besuche, die das Ziel erreicht haben), die Conversion-Rate, die Veränderung zum Vorzeitraum und die beste Quelle. Liegen beide Zeiträume unter 5 Abschlüssen, steht die Veränderung als Differenz da („▼ 1“) statt in Prozent. Beste Quelle ist die mit den meisten Abschlüssen; bei Gleichstand entscheidet die Conversion-Rate, und „+N weitere“ nennt die übrigen gleichauf liegenden Quellen (beim Darüberfahren mit ihrer Rate).

## Teilen-Link

Unter Integration > "Teilen-Link" erzeugt QuietCount einen geheimen Link (`SHARE_TOKEN` in `config.php`). Wer ihn hat, sieht das Dashboard ohne Passwort und kann Zeitraum und Filter wählen. Export, Backup, Integration und Einstellungen bleiben gesperrt. "Neuer Link" macht den alten Link ungültig, "Ausschalten" sperrt ihn ganz. Gib den Link nur an Personen weiter, die die Zahlen sehen dürfen.

## Wochenbericht

Unter Integration > "Wochenbericht" eine oder bis zu fünf Adressen eintragen und einschalten. Jeden Montag ab 8 Uhr (Zeitzone des Dashboards) kommt dann eine Mail mit den Zahlen der Vorwoche von Montag bis Sonntag: Besucher, Besuche und Seitenaufrufe im Vergleich zur Woche davor, Besucher pro Tag, Top-Seiten, Herkunft und Ziele. Es sind nur zusammengefasste Zahlen, keine einzelnen Besuche. "Testmail senden" schickt sofort einen Bericht über die letzten sieben Tage.

Verschickt wird über den Mailversand des Servers, den praktisch jeder Webspace mitbringt; ein Mailkonto braucht es nicht. Absender ist `quietcount@` plus Projekt-Domain, änderbar unter "Erweitert". Einen Cronjob braucht es auch nicht: Der erste Tracker-Aufruf nach dem Termin verschickt den Bericht, nachdem der Besucher seine Antwort schon hat. Wer es pünktlich möchte, ruft die geheime Adresse unter "Erweitert" per Cronjob auf (`api.php?report=1&key=…`); sie sendet nur, wenn ein Bericht fällig ist. Jede Woche geht höchstens einmal raus, verpasste Wochen werden nicht nachgeschickt. Seitenpfade und Herkunft stehen in der Mail nur als Text, nie als Link.

Einstellungen in `config.php`: `REPORT_ENABLED`, `REPORT_RECIPIENTS`, `REPORT_FROM` und `REPORT_DASHBOARD_URL` (für den Knopf "Dashboard öffnen", wird beim Speichern eingetragen). Der Stand des Versands liegt in `data/report-state.json`.

## Länder ausblenden

Unter Integration > "Ausschlüsse" oder direkt in der Karte "Länder" (beim Überfahren einer Zeile das Auge rechts) lassen sich Länder ausblenden (`EXCLUDED_COUNTRIES` in `config.php`, Ländercodes wie `['CN', 'BR']`). Besuche aus diesen Ländern zählen dann in keiner Zahl mit, auch nicht im Teilen-Link und im CSV-Export. Gespeichert bleiben sie trotzdem: Wird ein Land wieder herausgenommen, ist alles wieder da, auch rückwirkend. Das hilft gegen Bots aus Ländern, aus denen sonst niemand die Website besucht; echte Besucher von dort verschwinden allerdings mit.

## Hell und dunkel

Dashboard, Integration und Setup folgen der Hell-/Dunkel-Einstellung des Geräts. Über „Darstellung“ in der Seitenleiste lässt sich das pro Browser fest auf „Hell“ oder „Dunkel“ stellen und wieder auf „Automatisch“ zurücksetzen. Die Wahl liegt nur im Browser, nicht auf dem Server.

## Zwischenspeicher

QuietCount merkt sich die Auswertung abgeschlossener Monate und, in angebrochenen Monaten wie dem laufenden, jedes abgeschlossenen Tages in `analytics/data/cache`. Bei jedem Aufruf wird deshalb nur der heutige Tag neu gerechnet, auch bei „7 Tage“ oder „30 Tage“ und bei Filtern ab dem zweiten Aufruf. Ändert sich eine abgeschlossene Monatsdatei oder eine Einstellung, die die Auswertung beeinflusst, rechnet QuietCount den betroffenen Abschnitt neu; Updates lassen die gemerkten Auswertungen in der Regel bestehen. Der Ordner darf jederzeit gelöscht werden; "Statistiken löschen" leert ihn automatisch.

## Größe und Grenzen

QuietCount liest seine Daten aus einfachen Dateien statt aus einer Datenbank. Das hält die Installation schlicht, setzt aber Grenzen. Erfahrungswerte aus einem Belastungstest (normaler Rechner, ein einfacher Webspace ist etwa 1,5- bis 3-mal langsamer):

| Seitenaufrufe im Jahr | Daten pro Jahr | Dashboard |
| --- | --- | --- |
| bis 100.000 | bis etwa 350 MB | schnell, auch beim ersten Aufruf eines Zeitraums |
| bis 500.000 | bis etwa 1,8 GB | ab dem zweiten Aufruf schnell; der erste Aufruf von „30 Tage“ oder länger kann 10 bis 60 Sekunden dauern |
| um 1 Million | etwa 3,6 GB | ab dem zweiten Aufruf in etwa einer Sekunde; der erste Aufruf langer Zeiträume kann länger dauern, als der Webspace erlaubt |

Ab dem zweiten Aufruf ist das Dashboard schnell, weil QuietCount schon ausgewertete Tage und Monate merkt (siehe Zwischenspeicher). Bricht ein erster Aufruf ab, bleibt das bis dahin Ausgewertete gespeichert: Nach einem erneuten Laden geht es dort weiter. Den Speicherplatz begrenzt die Aufbewahrungsfrist. Für deutlich größere Websites ist eine Lösung mit Datenbank die bessere Wahl.

## Datenrotation

Neue Events werden monatlich gespeichert:

```text
analytics/data/events-2026-05.ndjson
analytics/data/events-2026-06.ndjson
```

## Aufbewahrungsfrist

Auf der Integrationsseite lässt sich einstellen, wie lange Daten aufbewahrt werden: 6, 13 oder 25 Monate oder unbegrenzt (`DATA_RETENTION_MONTHS`, `0` = unbegrenzt). Neue Installationen starten mit 13 Monaten. Gelöscht werden ganze Monate und die Daten-Backups aus diesem Zeitraum. Die Prüfung läuft höchstens einmal am Tag beim Öffnen des Dashboards.

## Backup

Im Dashboard kann über `Backup` ein ZIP-Backup der Dateien aus `analytics/data` erstellt werden. Backups werden unter `analytics/backup` gespeichert. Der Ordner wird automatisch erstellt und per `.htaccess` vor direktem Zugriff geschützt. Dort liegen auch die Sicherungen der `config.php`, die vor jeder Änderung der Einstellungen entstehen (die zehn neuesten bleiben erhalten).

## Als App auf dem Home-Bildschirm

QuietCount lässt sich wie eine App ablegen und öffnet dann als eigenes Fenster ohne Browser-Leiste:

- iPhone/iPad (Safari): Dashboard öffnen, Teilen > "Zum Home-Bildschirm".
- Android (Chrome): Menü > "App installieren" bzw. "Zum Startbildschirm hinzufügen".
- Desktop (Chrome/Edge): Installations-Symbol in der Adressleiste.

Grundlage ist `analytics/manifest.php`. Es gibt bewusst keinen Service Worker, Statistiken werden also nicht offline zwischengespeichert. Das Dashboard-Passwort gilt weiterhin; nach dem Login bleibt die App 30 Tage angemeldet (siehe Login-Schutz).

## Bots und Website-Checks

Uptime-Monitore, Pings und einfache Crawler laden nur das HTML und führen kein JavaScript aus; sie erreichen QuietCount gar nicht. Bots, die JavaScript ausführen, sortiert `collect.php` am Browser-Kennzeichen aus (z. B. `bot`, `crawler`, `spider`, `preview`, `monitoring`, `uptime`, `headless`, `lighthouse`, `pagespeed`). Ferngesteuerte Browser (Puppeteer, Playwright, Selenium) meldet der Tracker über `navigator.webdriver`; auch sie werden nicht gezählt, selbst wenn sie sich als normaler Browser ausgeben. Beides gilt, solange in `config.php` `IGNORE_BOTS = true` steht (Standard).

Besser getarnte Bots laden eine Seite und werden dann hart beendet. Ein echter Besucher meldet sich danach noch einmal: Beim Verlassen der Seite (nach mindestens einer Sekunde), alle 30 Sekunden beim Lesen, mit einem Klick oder einer zweiten Seite. Kommt nichts davon, zählt der Besuch nach zwei Minuten nicht mehr mit, in keiner Zahl, auch nicht im Teilen-Link und im CSV-Export. Gespeichert bleibt er trotzdem. Abschalten lässt sich das unter Integration > "Konfiguration" (`IGNORE_SILENT_VISITS` in `config.php`, Standard `true`); dann ist alles wieder da, auch rückwirkend.

## Datenschutz

- Keine Cookies auf der Website. Besuche werden über eine zufällige Kennung im Sitzungsspeicher des Browsers (`sessionStorage`) zusammengehalten, die beim Schließen des Tabs verschwindet. Aufrufe aus mehreren Tabs fasst der Server über die täglich wechselnde Prüfsumme des Besuchers zu einem Besuch zusammen, solange höchstens 30 Minuten dazwischen liegen. Eine dauerhafte Kennung im `localStorage` gibt es nur mit `data-returning-visitors="1"`.
- Die IP-Adresse wird nicht gespeichert, auch nicht als dauerhafte Prüfsumme. Sie fließt nur in eine Besucher-Kennung ein, die jeden Tag wechselt.
- Do-Not-Track und Global Privacy Control werden respektiert: Solche Besuche werden weder gezählt noch bekommt der Browser eine Kennung. Abschaltbar mit `RESPECT_DO_NOT_TRACK = false` in `config.php`; der Tracking-Code auf der Integrationsseite enthält dann zusätzlich `data-respect-dnt="0"` und muss auf der Website ausgetauscht werden (das WordPress-Plugin übernimmt es bei einer Installation auf demselben Server automatisch).
- Query-Strings sind standardmäßig deaktiviert.
- Automatische Löschung nach einstellbarer Frist (Standard 13 Monate).
- Länder werden lokal erkannt, ohne externe Anfrage; Städte nur auf ausdrücklichen Wunsch.
- Daten bleiben lokal im Ordner `analytics/data`.

### Text für die Datenschutzerklärung

Auf der Integrationsseite steht unter „Datenschutzerklärung“ ein Formulierungsvorschlag zum Kopieren. Er beschreibt, was QuietCount mit den aktuellen Einstellungen erfasst (Städte-Dienst, Aufbewahrungsfrist, Do-Not-Track, Parameter in Adressen), enthält die Opt-out-Links der eigenen Domain und hat eine Variante für `data-returning-visitors="1"`. Ändern sich die Einstellungen, ändert sich der Vorschlag mit; der Text auf der Website muss dann von Hand nachgezogen werden. Er ist ein Vorschlag, keine Rechtsberatung.

**Cookie-Banner:** Auch ohne Cookies legt der Tracker eine Kennung im Browser ab (`sessionStorage`). Nach § 25 TDDDG kann für den Zugriff auf das Endgerät eine Einwilligung nötig sein, und die deutschen Datenschutzbehörden sehen Reichweitenmessung meist nicht als „unbedingt erforderlich“ an. Ob ein Banner nötig ist, sollte jede Website für sich klären. Wer eine Einwilligung einholt, bindet den Tracking-Code erst danach ein.

## Updates

QuietCount fragt einmal am Tag bei GitHub nach, ob es eine neue Version gibt (nur wenn jemand eingeloggt ist). Gibt es eine, zeigt die Seitenleiste am Menüpunkt "Integration" ein Abzeichen "Update", und oben auf der Integrationsseite erscheint ein Hinweis mit "Jetzt aktualisieren", Download und "Was ist neu?". Sofort prüfen lässt sich mit "Jetzt nach Updates suchen" in der Karte Systemstatus. Abschalten lässt sich das auf der Integrationsseite mit "Nach Updates suchen" (`UPDATE_CHECK = false`).

Update per Klick: Im Hinweis auf der Integrationsseite steht dann "Jetzt aktualisieren". Nach Eingabe des Dashboard-Passworts lädt QuietCount das Release-ZIP von GitHub, vergleicht die Prüfsumme (SHA-256), sichert die bisherigen Programmdateien als `analytics/backup/rollback-<version>-<datum>.zip` und ersetzt sie. `config.php`, `data/` und `backup/` bleiben unangetastet; geht unterwegs etwas schief, wird die bisherige Version wiederhergestellt. Die drei neuesten Sicherungen bleiben erhalten. Voraussetzung: PHP darf die Dateien in `analytics/` überschreiben, und die Erweiterung ZipArchive ist vorhanden. Geht das auf dem Webspace nicht, zeigt der Systemstatus eine Zeile "Update per Klick" mit dem Grund. Sonst bleibt der Weg von Hand:

Beim Update die Ordner `analytics/data` und `analytics/backup` nicht löschen oder überschreiben. Eine vorhandene `analytics/config.php` nur ersetzen, wenn die Konfiguration bewusst neu gesetzt werden soll.

Die Programmversion steht in `analytics/version.php` und wird beim Update mit ausgetauscht. `ANALYTICS_VERSION` in `config.php` ist nur informativ.

## Projektstruktur

```text
analytics/          Die Anwendung; dieser Ordner wird auf den Webspace hochgeladen
analytics/assets/   Dashboard-CSS/-JS und Icons (Quelle: app-icon.svg)
analytics/assets/fonts/  Lokale Schrift und Icons mit ihren Lizenzen (Inter und Varela Round: OFL 1.1, Bootstrap Icons: MIT)
analytics/geo/       Länder-Datenbank (IP to Country Lite von DB-IP, CC BY 4.0), erzeugt mit tools/build_geo_country.php
wordpress/quietcount/  WordPress-Plugin (wird als eigenes ZIP ausgeliefert)
tools/              Hilfsskripte für die Entwicklung, nicht hochladen
releases/           Fertige Update-ZIPs (nicht im Git-Repository)
```

Lokal testen (PHP-Server mit denselben Regeln wie die `.htaccess`, danach `http://localhost:8010/analytics/dashboard` öffnen):

```bash
php -S localhost:8010 -t . tools/dev-router.php
```

Automatische Tests vor jedem Release (auf PHP 7.4 und der neuesten Version ausführen; auf GitHub laufen sie bei jedem Push auf PHP 7.4 bis 8.5):

```bash
php tools/test.php
```

Der Testlauf arbeitet auf einer Kopie von `analytics/` in einem temporären Ordner, mit eigener Test-Konfiguration und festen Beispieldaten; `config.php` und die eigenen Statistiken bleiben unberührt. Geprüft werden unter anderem:

- Zahlen, Ziele und Filter an Besuchen mit bekanntem Ergebnis, auch über ein Monatsende hinweg;
- dass der Zwischenspeicher dieselben Zahlen liefert wie eine Rechnung ohne;
- Anmeldung, Teilen-Link, Export und Sicherheitsprüfung über einen lokalen PHP-Server;
- mit Google Chrome oder Chromium auch der Tracker: Links, Downloads, Formulare, 404-Seiten und `#qc-skip`.

Ohne Browser: `--ohne-browser`. Der Befehl endet mit Fehlercode 1, wenn ein Test fehlschlägt.

Icons neu erzeugen (PHP mit GD, z. B. aus MAMP):

```bash
php tools/render_icons.php analytics/assets
```

## Änderungen

Siehe [CHANGELOG.md](CHANGELOG.md).

## Sicherheit

Sicherheitslücken bitte nicht als öffentliches Issue, sondern vertraulich melden, siehe [SECURITY.md](SECURITY.md).

## Lizenz

MIT, siehe [LICENSE](LICENSE).

Mitgelieferte Schriften behalten ihre eigenen Lizenzen: Inter und Varela Round unter der SIL Open Font License 1.1 (`analytics/assets/fonts/inter/OFL.txt`, `analytics/assets/fonts/varela-round/OFL.txt`), Bootstrap Icons unter MIT (`analytics/assets/fonts/bootstrap-icons/LICENSE`).
