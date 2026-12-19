# Änderungen

## 2.9.3

- Wochenbericht: Jeden Montag ab 8 Uhr kommt eine Mail mit den Zahlen der Vorwoche: Besucher, Besuche und Seitenaufrufe im Vergleich zur Woche davor, Top-Seiten, Herkunft und Ziele. Bis zu fünf Empfänger, verschickt über das Mailprogramm des Servers, ohne Mailkonto und ohne Cronjob. Eine Testmail zeigt vorab, wie der Bericht aussieht.
- Integration: Die Seite ist in sechs Bereiche gegliedert (Einbau, Einstellungen, Auswertung, Teilen & Berichte, Datenschutz, Zugang & System). Sprungmarken oben und Unterpunkte in der Seitenleiste führen direkt dorthin, jede Karte hat eine kurze Unterzeile.
- Feinschliff: Hinweise unter Eingabefeldern sehen überall gleich aus, alle Kopieren-Knöpfe sind blau, und die Knöpfe der Karten stehen einheitlich unten rechts.

## 2.8.0

- Kampagnen-Links: Neue Karte auf der Integrationsseite baut Links mit UTM-Parametern für Newsletter, Social Media oder Flyer. Vorlagen füllen Quelle und Medium aus, Eingaben werden einheitlich geschrieben, der fertige Link lässt sich mit einem Klick kopieren. Leere UTM-Karten im Dashboard verweisen direkt dorthin.
- Ziele: Vorlagen für Danke-Seite, Formular, Newsletter und Bestellung füllen das Formular mit Beispielwerten.
- Hinweise: Statt des grauen Browser-Hinweises erscheint überall dasselbe blaue Badge wie bei den Diagrammen, sofort beim Überfahren und auch per Tastatur. Filterbare Balken und Zeilen zeigen den vollen Namen und was ein Klick bewirkt, die Karte „Aktivität nach Wochentag und Uhrzeit“ zeigt Tag, Stunde und Aufrufe.

## 2.7.0

- Dashboard: Listen zeigen zuerst die acht häufigsten Einträge, mit „Mehr anzeigen“ oben rechts sind es bis zu 25. Das gilt für Länder, Städte, Browser, Betriebssysteme, Sprachen, Seiten, Referrer, die UTM-Karten, Events & Klicks, Fehler, Links und Downloads.
- Länder: Liefert der Dienst für Städte andere Schreibweisen (etwa „Viet Nam“ oder „Czechia“), bekommen diese Länder Flagge und deutschen Namen, und das Ausblenden einzelner Länder greift auch bei ihnen.
- Ziele: Haben mehrere Quellen gleich viele Abschlüsse, zeigt „Beste Quelle“ das als „+N weitere“. Bei wenigen Abschlüssen steht die Differenz statt einer Prozentangabe, also „▼ 1“ statt „▼ 50 %“.
- Erreichbarkeit: Schaltet ein Hoster die automatische Dateisuche (MultiViews) ein, endeten Adressen wie `/analytics/dashboard` mit „Not Found“. Die `.htaccess` schaltet sie jetzt ab, `/analytics/dashboard.php` lädt als Notausgang direkt, und das Update per Klick prüft vorher, ob der Server die Zeile erlaubt. Wer das Dashboard nicht öffnen kann, lädt die neue Datei `analytics/.htaccess` per FTP hoch und kann danach wie gewohnt per Klick aktualisieren.
- Setup und Hilfe: Jeder Schalter im Setup hat eine kurze Erklärung, die Hilfe hat neue Einträge zu Demo-Daten, Parametern in Adressen, Subdomains, Passwort ändern, Systemstatus und Statistiken löschen. Aus „Query-Strings erfassen“ wird überall „Parameter in Adressen erfassen“.

## 2.6.0

- Dashboard: Notizen im Traffic-Verlauf. Mit „Notiz hinzufügen“ einen Tag beschriften, etwa „Newsletter verschickt“; ein Punkt im Diagramm markiert den Tag, so ist später sofort klar, woher eine Spitze kam. Notizen sieht nur, wer angemeldet ist.
- Dashboard: Neue Karte „Suche auf der Website“ zeigt, wonach Besucher in der eigenen Suche suchen (Adressen mit `?s=`, `?q=`, `?search=`, `?query=` oder `?suche=`, etwa bei WordPress). Jeder Begriff zählt je Besuch einmal; ein Klick darauf filtert das Dashboard nach den Besuchen mit dieser Suche. Gespeichert wird nur der Suchbegriff, ohne E-Mail-Adressen und lange Nummern. Abschaltbar unter Integration → Konfiguration.
- Suche auf der Website: Suchadressen wie `/?s=preise` stehen nicht zusätzlich als eigene Seiten in Top-Seiten, Einstiegs- und Ausstiegsseiten. Gilt auch rückwirkend.
- Integration: Hash/Anker, Query-Strings und Subdomains liegen unter „Erweitert“ zum Aufklappen. Weicht dort etwas vom Standard ab, ist der Bereich von selbst offen.

## 2.5.0

- Dashboard: Neuer Umschalter „Darstellung“ in der Seitenleiste. Standard bleibt „Automatisch“, also hell oder dunkel wie das Gerät; auf Wunsch lässt sich fest „Hell“ oder „Dunkel“ wählen. Die Wahl merkt sich der Browser und gilt auf allen Seiten von QuietCount.
- Dashboard: „Manuell“ beginnt mit dem heutigen Tag (von heute bis heute). Ist nur der heutige Tag gewählt, zeigt das Dashboard auch an den folgenden Tagen jeweils den heutigen Tag.

## 2.4.0

- WordPress-Plugin: QuietCount lässt sich direkt aus dem Plugin installieren. Passwort für das Dashboard vergeben, auf „QuietCount installieren“ klicken, fertig; Upload per FTP und Setup entfallen. Das Plugin lädt QuietCount von GitHub, prüft es gegen die Prüfsumme des Releases und legt es als Ordner `analytics` neben WordPress ab. Domain und Zeitzone kommen aus WordPress, das Passwort wird nicht in WordPress gespeichert.
- WordPress-Plugin: Neue Seite „QuietCount“ mit Status, Knopf zum Dashboard und den Zahlen von heute (Besucher, Besuche, Seitenaufrufe), wenn QuietCount auf demselben Server liegt.
- Wer QuietCount schon installiert hat, muss nichts tun: Das Plugin erkennt die Installation wie bisher, alle Einstellungen bleiben.

## 2.3.0

- Besuche: Ein Besuch ist alles, was ein Besucher ohne mehr als 30 Minuten Pause macht, auch über mehrere Tabs hinweg. Bisher begann mit jedem neuen Tab ein eigener Besuch. Das gilt auch rückwirkend: Besuche werden etwas weniger, Seiten pro Besuch und Ø Dauer etwas höher, die Bounce Rate etwas niedriger.
- Dauer: Es zählt nur die Zeit, in der die Seite zu sehen war; Pausen im Hintergrund zählen nicht mehr mit. Langes Lesen zählt dafür ganz, solange die Seite zu sehen ist und bedient wird. Wer den Tracking-Code von Hand eingebaut hat, passt die Versionsnummer in der Adresse (`tracker.js?v=…`) an, damit Browser den neuen Tracker laden.
- Besucher: Die tägliche Kennung wechselt um Mitternacht der eingestellten Zeitzone statt um Mitternacht Weltzeit. Wer kurz vor und kurz nach 1 Uhr nachts kam, zählte bisher als zwei Besucher.
- Dashboard: „Letzte Besuche“ zeigt mit „Weitere anzeigen“ bis zu 25 Besuche statt fünf.
- Dashboard: Der gewählte Zeitraum bleibt gemerkt, auch in einem neuen Tab und nach einem Neustart des Browsers.

## 2.2.0

- Besuche ohne Lebenszeichen zählen nicht mehr mit: Lädt jemand nur eine Seite und meldet sich danach nie wieder, ist das fast immer ein getarnter Bot. Solche Besuche fallen aus allen Zahlen heraus, bleiben aber gespeichert. Abschaltbar unter Integration → Konfiguration, dann ist alles wieder da, auch rückwirkend.

## 2.1.0

- „Letzte Besuche“ zeigt Besuche statt einzelner Seitenaufrufe: Je Besuch eine Zeile mit Einstiegs- und letzter Seite, Zahl der Seiten, Dauer, Ort, Quelle und Browser. Ein Klick zeigt den Weg durch die Seiten mit Uhrzeit, samt Formularen, Downloads und Links. Laufende Besuche tragen „live“, erreichte Ziele ein Fähnchen.
- Länder ausblenden: Unter Integration → Ausschlüsse oder direkt in der Länder-Karte lassen sich Länder ausblenden, etwa gegen Bots aus Ländern, aus denen sonst niemand kommt. Ihre Besuche zählen dann nirgends mit, bleiben aber gespeichert.
- Ringdiagramme „Quellen“ und „Geräte“: Ein Klick auf einen Abschnitt filtert das Dashboard, beim Überfahren erscheinen Name, Zahl und Anteil.

## 2.0.0

Erste stabile Version von QuietCount.

- Dashboard mit Besuchern, Besuchen, Seitenaufrufen, Live-Besuchern, Verweildauer und Bounce Rate, jeweils mit Vergleich zum Vorzeitraum.
- Quellen und Kampagnen (UTM), Top-, Einstiegs- und Ausstiegsseiten, Länder und Städte, Geräte, Browser und Betriebssysteme.
- Klicks auf ausgehende Links, Downloads, E-Mail- und Telefon-Links, gesendete Formulare, nicht gefundene Seiten (404) und JavaScript-Fehler.
- Ziele mit Conversion-Rate und bester Quelle; Filter per Klick auf Seite, Quelle, Land oder Gerät.
- Ladezeiten und Web-Vitals (LCP, CLS, INP), gemessen in echten Browsern.
- Datenschutzfreundlich: Keine Cookies, keine gespeicherten IP-Adressen, Länder werden lokal erkannt, „Do Not Track“ und „Global Privacy Control“ werden respektiert, alte Daten werden automatisch gelöscht. Dazu ein Textvorschlag für die Datenschutzerklärung und Opt-out-Links.
- Einrichtung im Browser, Hilfe-Seite mit allen Begriffen, Teilen-Link, CSV-Export, Backup und Update per Klick.
- WordPress-Plugin, das den Tracking-Code einbindet und sich in WordPress aktualisieren lässt.
- Läuft auf einfachem PHP-Webspace (PHP 7.4 oder neuer) ohne Datenbank.
