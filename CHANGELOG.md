# Änderungen

## 2.2.4

- Logo: In der Seitenleiste, in der Kopfzeile auf dem Handy und auf der Login-Seite steht jetzt nur das „Q“, ohne das dunkle Quadrat dahinter. Im dunklen Modus war das Quadrat bisher als Fläche sichtbar. Größe und Abstände bleiben gleich.
- Projektseite: Unter Integration → Über QuietCount und in der Hilfe gibt es einen Link auf die Projektseite [dev.chrishoppe.de/quietcount](https://dev.chrishoppe.de/quietcount/). Anleitung, Release-Notizen und Problemmeldungen bleiben auf GitHub.
- Credits: Der Name unter der Anmeldung und auf der Setup-Seite verlinkt auf [dev.chrishoppe.de](https://dev.chrishoppe.de/).
- WordPress-Plugin: Plugin- und Autorenseite verweisen auf die Projektseite und auf dev.chrishoppe.de.

## 2.2.3

- Dashboard: Der gewählte Zeitraum bleibt gemerkt, auch in einem neuen Tab und nach einem Neustart des Browsers. Bisher galt er nur, solange der Tab offen war. Endet ein eigener Zeitraum am heutigen Tag, rückt das Ende an den folgenden Tagen mit. Der Standardfilter aus der Integration gilt beim ersten Öffnen und wieder, sobald er geändert wird.

## 2.2.2

- Neue Adresse: Das Repository heißt jetzt [github.com/chrishoppe/quietcount-analytics](https://github.com/chrishoppe/quietcount-analytics), zur Unterscheidung von einem anderen Projekt namens QuietCount. Update-Suche, „Update per Klick“, WordPress-Plugin und alle Links zeigen dorthin. An der Funktion ändert sich nichts.

## 2.2.1

- Vorbereitung für die neue Adresse. An der Funktion ändert sich nichts.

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
