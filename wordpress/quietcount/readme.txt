=== QuietCount ===
Contributors: chrishoppe
Tags: analytics, statistics, privacy, cookieless, self-hosted
Requires at least: 5.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 2.2.4
License: MIT
License URI: https://opensource.org/licenses/MIT

Bindet QuietCount Web Analytics unkompliziert in deine WordPress-Installation ein.

== Description ==

QuietCount ist eine selbst gehostete Web-Analyse ohne Cookies, ohne Datenbank und ohne Daten bei Dritten. Dieses Plugin verbindet eine WordPress-Website mit einer QuietCount-Installation:

* fügt den Tracking-Code auf allen Seiten ein (mit `defer`, Site-ID und festem Endpunkt),
* zählt eingeloggte Benutzer auf Wunsch nicht mit (Standard),
* erkennt eine QuietCount-Installation auf demselben Server automatisch und übernimmt deren Version, damit Browser nach einem Update den neuen Tracker laden,
* zeigt im Menü „QuietCount“ den Status und einen Link zum Dashboard,
* meldet neue Plugin-Versionen wie andere Plugins unter „Aktualisierungen“ (ab WordPress 5.8). Dafür fragt der Server etwa zweimal am Tag bei GitHub nach, ohne Besucherdaten.

QuietCount selbst wird separat installiert (Ordner `analytics` aus dem QuietCount-ZIP). Das Dashboard hat ein eigenes Passwort.

== Installation ==

1. Den Ordner `analytics` aus dem QuietCount-ZIP per FTP ins Hauptverzeichnis der Website laden (neben `wp-admin`) und `/analytics/setup` aufrufen.
2. Dieses Plugin unter „Plugins → Installieren → Plugin hochladen“ einspielen und aktivieren.
3. Unter „QuietCount“ prüfen, ob die Installation gefunden wurde. Liegt QuietCount auf einer anderen Domain, deren Adresse eintragen.

== Changelog ==

= 2.2.4 =
* Plugin-Website und Autor verweisen auf die Projektseite dev.chrishoppe.de/quietcount und auf dev.chrishoppe.de. Versionsnummer an QuietCount 2.2.4 angeglichen.

= 2.2.3 =
* Keine Änderungen an der Funktion des Plugins, Versionsnummer an QuietCount 2.2.3 angeglichen.

= 2.2.2 =
* Updates kommen jetzt von der neuen Adresse github.com/chrishoppe/quietcount-analytics, auch alle Links zeigen dorthin.

= 2.2.1 =
* Keine Änderungen an der Funktion des Plugins, Versionsnummer an QuietCount 2.2.1 angeglichen.

= 2.2.0 =
* Keine Änderungen an der Funktion des Plugins, Versionsnummer an QuietCount 2.2.0 angeglichen.

= 2.1.2 =
* Keine Änderungen an der Funktion des Plugins, Versionsnummer an QuietCount 2.1.2 angeglichen.

= 2.1.1 =
* Beim Update zeigt WordPress jetzt „Kompatibilität mit WordPress 7.2: Getestet“ statt „Nicht getestet“.

= 2.1.0 =
* Keine Änderungen an der Funktion des Plugins, Versionsnummer an QuietCount 2.1.0 angeglichen.

= 2.0.1 =
* Keine Änderungen am Plugin, Versionsnummer an QuietCount 2.0.1 angeglichen.

= 2.0.0 =
* Erste stabile Version.
