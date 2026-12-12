# Änderungen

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
- Datenschutzfreundlich: keine Cookies, keine gespeicherten IP-Adressen, Länder werden lokal erkannt, „Do Not Track“ und „Global Privacy Control“ werden respektiert, alte Daten werden automatisch gelöscht. Dazu ein Textvorschlag für die Datenschutzerklärung und Opt-out-Links.
- Einrichtung im Browser, Hilfe-Seite mit allen Begriffen, Teilen-Link, CSV-Export, Backup und Update per Klick.
- WordPress-Plugin, das den Tracking-Code einbindet und sich in WordPress aktualisieren lässt.
- Läuft auf einfachem PHP-Webspace (PHP 7.4 oder neuer) ohne Datenbank.
