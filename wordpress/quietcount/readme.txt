=== QuietCount ===
Contributors: chrishoppe
Tags: analytics, statistics, privacy, cookieless, self-hosted
Requires at least: 5.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 2.5.0
License: MIT
License URI: https://opensource.org/licenses/MIT

QuietCount Web Analytics für WordPress in einem Schritt: Installieren, einbinden, Zahlen von heute sehen.

== Description ==

QuietCount ist eine selbst gehostete Web-Analyse ohne Cookies, ohne Datenbank und ohne Daten bei Dritten. Dieses Plugin richtet QuietCount auf einer WordPress-Website ein:

* installiert QuietCount mit einem Klick auf demselben Server (Download von GitHub, vor dem Entpacken gegen die Prüfsumme des Releases geprüft),
* fügt den Tracking-Code auf allen Seiten ein (mit `defer`, Site-ID und festem Endpunkt),
* zählt eingeloggte Benutzer auf Wunsch nicht mit (Standard),
* erkennt eine QuietCount-Installation auf demselben Server automatisch und übernimmt deren Version, damit Browser nach einem Update den neuen Tracker laden,
* zeigt im Menü „QuietCount“ den Status, einen Knopf zum Dashboard und bei einer Installation auf demselben Server Besucher, Besuche und Seitenaufrufe von heute,
* meldet neue Plugin-Versionen wie andere Plugins unter „Aktualisierungen“ (ab WordPress 5.8). Dafür fragt der Server etwa zweimal am Tag bei GitHub nach, ohne Besucherdaten.

Das Dashboard hat ein eigenes Passwort. Es wird bei der Installation vergeben und nur als Prüfsumme in der `config.php` von QuietCount gespeichert, nicht in WordPress.

== Installation ==

1. Dieses Plugin unter „Plugins → Installieren → Plugin hochladen“ einspielen und aktivieren.
2. Unter „QuietCount“ ein Passwort für das Dashboard vergeben und auf „QuietCount installieren“ klicken. QuietCount landet im Ordner `analytics` neben `wp-admin`.

Ist QuietCount schon installiert, erkennt das Plugin den Ordner von selbst. Liegt es auf einer anderen Domain, unter „Schon installiert?“ deren Adresse eintragen.

== Deinstallation ==

Wird das Plugin deaktiviert oder gelöscht, bleibt QuietCount selbst auf dem Server: Der Ordner `analytics` mit allen Daten und das Dashboard sind weiter da, es kommen nur keine neuen Besuche mehr dazu. Nach einer erneuten Installation erkennt das Plugin den Ordner und zählt weiter. Wer QuietCount ganz entfernen will, löscht zusätzlich den Ordner `analytics` per FTP.

== Changelog ==

= 2.5.0 =
* Keine Änderungen an der Funktion des Plugins, Versionsnummer an QuietCount 2.5.0 angeglichen. Neu in der Beschreibung: Was beim Deinstallieren bleibt.

= 2.4.0 =
* QuietCount lässt sich direkt aus dem Plugin installieren: Passwort vergeben, ein Klick, fertig. Kein Upload per FTP mehr nötig.
* Neue Seite „QuietCount“ mit Status, Knopf zum Dashboard und den Zahlen von heute (Besucher, Besuche, Seitenaufrufe).
* Adresse und Site-ID stehen unter „Erweitert“. Bestehende Einstellungen bleiben.

= 2.3.1 =
* Die neue Versionsnummer sorgt dafür, dass Browser den geänderten Tracker von QuietCount 2.3.1 laden. Keine Änderungen an der Funktion des Plugins.

= 2.3.0 =
* Keine Änderungen an der Funktion des Plugins, Versionsnummer an QuietCount 2.3.0 angeglichen.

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
