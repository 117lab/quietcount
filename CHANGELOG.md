# Änderungen

## 2.5.0

- Dashboard: Neuer Umschalter „Darstellung“ in der Seitenleiste. Standard bleibt „Automatisch“, also hell oder dunkel wie das Gerät. Wer möchte, stellt fest auf „Hell“ oder „Dunkel“; ein weiterer Klick führt zurück zu „Automatisch“. Die Wahl merkt sich der Browser auf diesem Gerät und gilt für Dashboard, Integration, Hilfe, Anmeldung und Setup, auch in der Nur-Lese-Ansicht über einen Teilen-Link.
- Dashboard: „Manuell“ beginnt jetzt mit dem heutigen Tag (von heute bis heute), statt den vorherigen Zeitraum zu übernehmen. Start und Ende lassen sich danach wie gewohnt ändern. Ist nur der heutige Tag gewählt, zeigt das Dashboard auch an den folgenden Tagen jeweils den heutigen Tag.
- Dashboard: Die Erklärungen unter den drei großen Zahlen sind klarer: „unterschiedliche Personen“, „ohne Pause über 30 Minuten“ und „insgesamt geöffnete Seiten“.
- Dashboard: Uhrzeiten und Zahlen in den kleinen Chips, etwa bei „Letzte Besuche“, haben gleich breite Ziffern. Die Chips springen dadurch nicht mehr minimal in der Breite.

## 2.4.0

- WordPress-Plugin: QuietCount lässt sich jetzt direkt aus dem Plugin installieren. Auf der Seite „QuietCount“ ein Passwort für das Dashboard vergeben und auf „QuietCount installieren“ klicken, mehr braucht es nicht; der Upload per FTP und das Setup entfallen. Das Plugin lädt das aktuelle QuietCount von GitHub, prüft es gegen die Prüfsumme des Releases und legt es als Ordner `analytics` neben WordPress ab (ist der Name vergeben: `quietcount` oder `statistik`). Domain und Zeitzone kommen aus WordPress. Das Passwort wird nur als Prüfsumme in der `config.php` von QuietCount gespeichert, nicht in WordPress.
- WordPress-Plugin: Die Seite „QuietCount“ ist neu gestaltet. Sie zeigt auf einen Blick, ob QuietCount installiert ist, ob der Tracking-Code eingebunden ist und wann der letzte Besuch war, dazu einen Knopf zum Dashboard. Adresse und Site-ID stehen jetzt unter „Erweitert“.
- WordPress-Plugin: Liegt QuietCount auf demselben Server, zeigt die Seite Besucher, Besuche und Seitenaufrufe von heute. WordPress fragt dafür QuietCount auf dem eigenen Server ab und weist sich mit einer Signatur aus, die fünf Minuten und nur für diese Zahlen gilt. Dafür muss auch QuietCount selbst auf 2.4.0 sein.
- Wer QuietCount schon installiert hat, muss nichts tun: Das Plugin erkennt die Installation wie bisher, alle Einstellungen bleiben.

## 2.3.1

- Dauer: Zur Dauer eines Besuchs zählt nur noch die Zeit, in der die Seite zu sehen war. Lag der Tab zwischendurch im Hintergrund und wurde innerhalb von 30 Minuten wieder hervorgeholt, zählte diese Pause bisher mit; ein Besuch mit 40 Sekunden Lesezeit konnte so als 20 Minuten erscheinen. Das gilt auch rückwirkend, die Ø Dauer fällt dadurch etwas niedriger aus. Der Zwischenspeicher wird nach dem Update einmal neu aufgebaut.
- Dauer: Langes Lesen zählt jetzt ganz. Bisher endete die Messung 30 Minuten nach dem Aufruf einer Seite, auch wenn weiter gescrollt, getippt oder geklickt wurde; wer länger als eine Stunde auf einer Seite blieb, verlor den Rest. Jetzt läuft sie weiter, solange die Seite zu sehen ist und in den letzten 30 Minuten bedient wurde. Wird eine offen gelassene Seite nach längerer Zeit wieder bedient, beginnt ein neuer Besuch. Dafür ändert sich der Tracker: Wer den Tracking-Code von Hand eingebaut hat, passt die Versionsnummer in der Adresse an (`tracker.js?v=2.3.1`), damit Browser die neue Datei laden.
- Besucher: Die tägliche Kennung, an der QuietCount Besucher ohne Cookies erkennt, wechselt jetzt um Mitternacht der eingestellten Zeitzone. Bisher wechselte sie um Mitternacht Weltzeit, in Deutschland also um 1 oder 2 Uhr nachts; wer kurz davor und kurz danach kam, zählte am selben Tag als zwei Besucher. Das gilt für neue Aufrufe ab dem Update.
- Dashboard: „Letzte Besuche“ zeigt mit „Weitere anzeigen“ oben rechts in der Karte bis zu 25 Besuche statt fünf. Die Liste behält dabei ihre Höhe und lässt sich scrollen; auf schmalen Bildschirmen wächst sie nach unten.
- Dashboard und Hilfe: Es heißt jetzt überall „Besuche“ statt „Sessions“, zum Beispiel „Seiten / Besuch“ und „Herkunft der Besuche“. An den Zahlen ändert das nichts.

## 2.3.0

- Besuche: Ein Besuch ist jetzt alles, was ein Besucher ohne mehr als 30 Minuten Pause macht, auch über mehrere Tabs hinweg. Bisher begann mit jedem neuen Tab ein eigener Besuch, zum Beispiel wenn jemand einen Treffer aus der Suche zweimal öffnete oder eine Web-App schloss und gleich wieder startete. Besucher erkennt QuietCount dafür wie bisher an der täglich wechselnden Prüfsumme; am Tracker und an dem, was im Browser gespeichert wird, ändert sich nichts.
- Besuche: Nach mehr als 30 Minuten Pause beginnt immer ein neuer Besuch. Das gilt jetzt auch für Aufrufe, die ohne Sitzungskennung gespeichert wurden; sie wurden bisher für den ganzen Tag zu einem Besuch zusammengefasst.
- Die neue Zählweise gilt auch rückwirkend, weil das Dashboard aus den gespeicherten Aufrufen rechnet. Besuche werden dadurch etwas weniger, Seiten pro Session und Ø Dauer etwas höher, die Bounce Rate etwas niedriger. Besucher und Seitenaufrufe bleiben gleich. Der Zwischenspeicher wird nach dem Update einmal neu aufgebaut; der erste Aufruf des Dashboards dauert deshalb länger.
- Dashboard: Der gewählte Zeitraum bleibt gemerkt, auch in einem neuen Tab und nach einem Neustart des Browsers. Bisher galt er nur, solange der Tab offen war. Endet ein eigener Zeitraum am heutigen Tag, rückt das Ende an den folgenden Tagen mit. Der Standardfilter aus der Integration gilt beim ersten Öffnen und wieder, sobald er geändert wird.

## 2.2.0

- Besuche ohne Lebenszeichen zählen nicht mehr mit: Lädt jemand nur eine Seite und meldet sich danach nie wieder (kein Verlassen der Seite, kein Herzschlag beim Lesen, kein Klick, keine zweite Seite), ist das fast immer ein getarnter Bot, etwa ein ferngesteuerter Browser aus einem Rechenzentrum. Solche Besuche fallen nach zwei Minuten aus allen Zahlen heraus, auch aus „Letzte Besuche“, dem Teilen-Link und dem CSV-Export. Gespeichert bleiben sie trotzdem. Abschaltbar unter Integration → Konfiguration („Besuche ohne Lebenszeichen nicht zählen“), dann ist alles wieder da, auch rückwirkend.
- Integration: „Nach Updates suchen“ steht jetzt oben neben „Dashboard“, die Rückmeldung erscheint direkt darunter.

## 2.1.2

- Filter per Klick: Zeilen, nach denen gerade gefiltert wird, sind jetzt deutlich gelb hinterlegt, in Balkenlisten wie Städte und Länder samt Balken, in den Legenden der Ringdiagramme und in Tabellen. Bisher verdeckte der graue Balken die Markierung, sichtbar war nur die gelbe Zahl. Beim Überfahren mit der Maus bleibt die Zeile gelb.

## 2.1.1

- Ausgeblendete Länder: Der Hinweis oben im Dashboard („… Länder ausgeblendet“) entfällt. Welche Länder ausgeblendet sind, steht unter Integration → Ausschlüsse.
- Integration: Die Opt-out-Links zeigen die ganze Adresse samt Domain, z. B. `https://example.com/?rum=disable`. Unter dem Tracker-Code steht ein Hinweis auf das WordPress-Plugin, die Projektkarte zeigt, wie lange Daten aufbewahrt werden. Die Erklärungen bei Zielen und Ausschlüssen sind kürzer.
- WordPress-Plugin: Beim Update zeigt WordPress „Kompatibilität mit WordPress 7.2: Getestet“ statt „Nicht getestet“.

## 2.1.0

- „Letzte Besuche“ zeigt jetzt wirklich Besuche statt einzelner Seitenaufrufe: Je Besuch eine Zeile mit Einstiegsseite → letzter Seite, Zahl der Seiten, Dauer, Ort, Quelle und Browser. Ein Klick zeigt den Weg durch die Seiten mit Uhrzeit, samt gesendeten Formularen, Downloads, E-Mail- und Telefon-Links und Links zu anderen Websites. Laufende Besuche tragen „live“, erreichte Ziele ein Fähnchen. Ein einzelner langer Besuch füllt die Karte nicht mehr allein.
- Länder ausblenden: Unter Integration → Ausschlüsse oder direkt in der Länder-Karte (Auge beim Überfahren einer Zeile) lassen sich Länder ausblenden, etwa gegen Bots aus Ländern, aus denen sonst niemand kommt. Ihre Besuche zählen dann in keiner Zahl mit, auch nicht im Teilen-Link und im CSV-Export. Gespeichert bleiben sie trotzdem; wird ein Land wieder herausgenommen, ist alles wieder da, auch rückwirkend. Oben im Dashboard steht, welche Länder ausgeblendet sind.
- Ringdiagramme „Quellen“ und „Geräte“: Beim Überfahren eines Abschnitts erscheint ein kleiner Hinweis mit Name, Zahl und Anteil, die passende Zeile der Legende wird hervorgehoben. Ein Klick auf den Abschnitt filtert wie ein Klick auf die Legende. Auf dem Handy zeigt das erste Tippen den Hinweis, das zweite filtert.

## 2.0.1

- Formulare werden nicht mehr doppelt gezählt: Wird ein Formular gesendet, erscheint nur „Formular gesendet“ und nicht zusätzlich der Klick auf den Absende-Knopf. Wird nichts gesendet (etwa weil ein Pflichtfeld leer ist) oder hat der Knopf einen eigenen Namen über `data-track-event`, zählt der Klick wie gewohnt.
- Erlaubte Site-IDs (`ALLOWED_SITE_IDS`): „www.“ am Anfang und Groß-/Kleinschreibung spielen keine Rolle mehr. Damit passen die Kennung des WordPress-Plugins (ohne „www.“) und die der Integrationsseite auch bei einer `www`-Domain zusammen.
- Opt-out: `?rum=disable` und `?rum=enable` verschwinden nach dem Aufruf aus der Adresszeile. So gibt niemand den Schalter versehentlich mit einem kopierten Link weiter.
- Opt-out-Links auf der Integrationsseite und im Textvorschlag für die Datenschutzerklärung beginnen mit `http://`, wenn die Website ohne https läuft (erkannt, wenn QuietCount auf derselben Domain liegt).
- Zeitzone: Im Setup und auf der Integrationsseite stehen alle Zeitzonen zur Auswahl, die üblichen zuerst.
- Beispieldaten zeigen auch Live-Besucher.
- Die automatischen Tests laufen auf GitHub bei jedem Push auf PHP 7.4 bis 8.5.

## 2.0.0

Erste stabile Version von QuietCount.

- Dashboard mit Besuchern, Sessions, Seitenaufrufen, Live-Besuchern, Verweildauer und Bounce Rate, jeweils mit Vergleich zum Vorzeitraum.
- Quellen und Kampagnen (UTM), Top-, Einstiegs- und Ausstiegsseiten, Länder und Städte, Geräte, Browser und Betriebssysteme.
- Klicks auf ausgehende Links, Downloads, E-Mail- und Telefon-Links, gesendete Formulare, nicht gefundene Seiten (404) und JavaScript-Fehler.
- Ziele mit Conversion-Rate und bester Quelle; Filter per Klick auf Seite, Quelle, Land oder Gerät.
- Ladezeiten und Web-Vitals (LCP, CLS, INP), gemessen in echten Browsern.
- Datenschutzfreundlich: Keine Cookies, keine gespeicherten IP-Adressen, Länder werden lokal erkannt, „Do Not Track“ und „Global Privacy Control“ werden respektiert, alte Daten werden automatisch gelöscht. Dazu ein Textvorschlag für die Datenschutzerklärung und Opt-out-Links.
- Einrichtung im Browser, Hilfe-Seite mit allen Begriffen, Teilen-Link, CSV-Export, Backup und Update per Klick.
- WordPress-Plugin, das den Tracking-Code einbindet und sich in WordPress aktualisieren lässt.
- Läuft auf einfachem PHP-Webspace (PHP 7.4 oder neuer) ohne Datenbank.
