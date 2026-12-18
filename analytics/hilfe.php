<?php
require_once __DIR__ . '/lib.php';
quietcount_redirect_extra_path('hilfe');
analytics_auth_start();
if (!analytics_is_logged_in()) {
    header('Location: ' . quietcount_page_url('dashboard'));
    exit;
}
$css = @file_get_contents(__DIR__ . '/assets/dashboard.css');
// Nur den gespeicherten Stand der Update-Prüfung nutzen, damit die Seite nicht auf GitHub wartet.
$updateStatus = analytics_update_status(false);
$updateAvailable = $updateStatus['state'] === 'available';

// Begriffe und Möglichkeiten, nach Bereichen. Die Texte stehen fest im Code (kein Benutzereingang),
// <code> und <strong> sind darin erlaubt.
$sections = [
    ['id' => 'kennzahlen', 'icon' => 'bi-speedometer2', 'title' => 'Kennzahlen', 'terms' => [
        ['Besucher', 'Verschiedene Personen im Zeitraum, ohne Cookies. Standardmäßig erkennt QuietCount einen Besucher nur am selben Tag wieder (anonymer Tageswert aus IP-Prüfsumme und Browser); wer an zwei Tagen kommt, zählt zweimal. Mit <code>data-returning-visitors="1"</code> am Tracker-Code merkt sich der Browser eine zufällige Kennung und Besucher werden auch über Tage wiedererkannt.'],
        ['Besuche', 'Ein Besuch ist alles, was ein Besucher ohne mehr als 30 Minuten Pause macht, auch in mehreren Tabs oder wenn er die Seite zwischendurch schließt und wieder öffnet. Nach einer längeren Pause beginnt ein neuer Besuch.'],
        ['Seitenaufrufe', 'Jedes Laden einer Seite (Pageview). Mit <code>TRACK_HASH</code> zählen auch Wechsel zwischen Ankern wie <code>/#kontakt</code>.'],
        ['Live', 'Besuche mit Aktivität in den letzten 5 Minuten.'],
        ['Ø Dauer', 'Durchschnittliche aktive Zeit pro Besuch. Gemessen wird nur, solange die Seite sichtbar ist; Zeit in einem Hintergrund-Tab zählt nicht. Bleibt eine Seite offen, ohne dass jemand scrollt, tippt oder klickt, endet die Messung nach 30 Minuten.'],
        ['Bounce Rate', 'Anteil der Besuche mit nur einem Seitenaufruf (Absprungrate). Eine hohe Rate ist nicht immer schlecht, etwa bei einer Kontaktseite, auf der alles Wichtige steht.'],
        ['Seiten / Besuch', 'Seitenaufrufe geteilt durch Besuche.'],
        ['Ø Ladezeit', 'Wie lange Seiten bis zum vollständigen Laden brauchen, gemessen im Browser der Besucher.'],
        ['Veränderung zum Vorzeitraum', 'Die kleinen Pfeile vergleichen mit einem gleich langen Zeitraum direkt davor. Grün heißt besser (bei Bounce Rate und Ladezeit also weniger), rot schlechter.'],
    ]],
    ['id' => 'zeitraum', 'icon' => 'bi-calendar3', 'title' => 'Zeitraum und Verlauf', 'terms' => [
        ['Zeitraum', 'Oben im Dashboard: 24 Stunden, 3, 7, 30 oder 90 Tage, 6 Monate, 1 Jahr oder „Manuell“ mit eigenem Start- und Enddatum; „Manuell“ beginnt mit dem heutigen Tag. Ein einzelner Tag wird nach Stunden gezeigt. Die letzte Auswahl merkt sich der Browser, auch nach einem Neustart; endet ein eigener Zeitraum am heutigen Tag, rückt das Ende an den folgenden Tagen mit. Ist nur der heutige Tag gewählt, bleibt es an jedem Tag der heutige.'],
        ['Traffic pro Tag', 'Seitenaufrufe und Besucher pro Tag; bei einem einzelnen Tag pro Stunde („Traffic pro Stunde“). Beim Darüberfahren erscheinen die genauen Werte.'],
        ['Notizen', 'Mit „Notiz hinzufügen“ oben rechts in der Karte „Traffic pro Tag“ einen Tag beschriften, z. B. „Newsletter verschickt“ oder „Artikel geteilt“. Ein Punkt im Diagramm markiert den Tag, der Text erscheint beim Darüberfahren und in der Liste unter dem Diagramm. Notizen sieht nur, wer angemeldet ist, nicht der Teilen-Link.'],
        ['Aktivität nach Wochentag und Uhrzeit', 'Wann Besucher kommen: Je dunkler das Feld, desto mehr Seitenaufrufe in dieser Stunde. Hilft z. B. bei der Wahl, wann ein Newsletter rausgeht.'],
        ['Letzte Besuche', 'Die fünf neuesten Besuche, mit „Mehr anzeigen“ oben rechts bis zu 25, je Besuch eine Zeile: Einstiegsseite → letzte Seite, Zahl der Seiten, Dauer, Gerät, Ort, Quelle und Browser. Ein Klick zeigt den Weg durch die Seiten, mit gesendeten Formularen, Downloads, E-Mail- und Telefon-Links und Links zu anderen Websites. „live“ heißt: In den letzten 5 Minuten eine Seite aufgerufen. Ein Fähnchen zeigt erreichte Ziele.'],
    ]],
    ['id' => 'filter', 'icon' => 'bi-funnel', 'title' => 'Filter', 'terms' => [
        ['Filtern per Klick', 'Ein Klick auf eine Seite, eine Quelle, ein Land, ein Gerät, einen Browser, ein Event, einen Link, einen Suchbegriff oder ein Ziel filtert das ganze Dashboard danach. Mehrere Filter lassen sich kombinieren.'],
        ['Filter-Chips', 'Aktive Filter stehen oben als „Gefiltert nach …“. Ein Klick auf einen Chip entfernt ihn, „Alle entfernen“ alle auf einmal.'],
        ['Ganze Besuche', 'Filter gelten für ganze Besuche: „Seite: /preise“ zeigt alles, was Besucher getan haben, die /preise aufgerufen haben, also auch ihre anderen Seiten.'],
        ['Seite öffnen', 'In Tabellen mit Seiten filtert der Pfad; das kleine Pfeil-Symbol daneben öffnet die Seite selbst (mit <code>#qc-skip</code>, der Aufruf zählt also nicht).'],
    ]],
    ['id' => 'ziele', 'icon' => 'bi-flag', 'title' => 'Ziele & Conversions', 'terms' => [
        ['Ziel', 'Etwas, das Besucher erreichen sollen, z. B. die Danke-Seite nach einer Anfrage. Angelegt unter Integration &gt; „Ziele“ (bis zu 20). Vorlagen wie „Danke-Seite“ oder „Formular“ füllen das Formular mit Beispielwerten, die du an deine Website anpasst.'],
        ['Seite aufgerufen', 'Ziel ist erreicht, wenn eine Seite aufgerufen wurde, z. B. <code>/danke</code> (mit oder ohne <code>/</code> am Ende). Mit <code>*</code> am Ende zählen alle Unterseiten, z. B. <code>/shop/*</code>.'],
        ['Event ausgelöst', 'Ziel ist erreicht, wenn ein Event ausgelöst wurde, z. B. ein Formular, oder ein Eintrag aus „Ausgehende Links“, „Downloads“ oder „E-Mail &amp; Telefon“ (z. B. <code>Telefon: +49221123456</code>). Groß- und Kleinschreibung ist egal.'],
        ['Abschlüsse', 'Anzahl der Besuche, in denen das Ziel erreicht wurde. Mehrfaches Erreichen in einem Besuch zählt einmal. Daneben die Veränderung zum Vorzeitraum, bei wenigen Abschlüssen (beide unter 5) als Differenz, z. B. „▼ 1“.'],
        ['Conversion-Rate', 'Abschlüsse geteilt durch alle Besuche im Zeitraum.'],
        ['Beste Quelle', 'Die Quelle (z. B. Social Media) mit den meisten Abschlüssen für dieses Ziel, daneben ihre Conversion-Rate. Haben mehrere Quellen gleich viele Abschlüsse, entscheidet die Rate, und „+N weitere“ nennt die übrigen (beim Darüberfahren alle mit ihrer Rate).'],
    ]],
    ['id' => 'publikum', 'icon' => 'bi-people', 'title' => 'Publikum', 'terms' => [
        ['Länder', 'Ermittelt lokal aus der IP-Adresse mit einer mitgelieferten Datenbank, ohne Anfrage bei Dritten. Die IP selbst wird nicht gespeichert. Die Karte zeigt die acht häufigsten, mit „Mehr anzeigen“ oben rechts bis zu 25.'],
        ['Länder ausblenden', 'Unter Integration → Ausschlüsse oder direkt in der Karte „Länder“ (beim Überfahren einer Zeile das Auge rechts). Besuche aus ausgeblendeten Ländern zählen in keiner Zahl mit, auch nicht im Teilen-Link und im CSV-Export. Gespeichert bleiben sie trotzdem: Nimmst du ein Land wieder heraus, ist alles wieder da, auch rückwirkend. Praktisch gegen Bots aus Ländern, aus denen sonst niemand kommt; echte Besucher von dort verschwinden allerdings mit.'],
        ['Städte', 'Nur sichtbar, wenn auf der Integrationsseite „Städte über externen Dienst“ eingeschaltet ist. Dafür gehen IP-Adressen an diesen Dienst. Kennt der Dienst den Ort, kommt auch das Land aus seiner Antwort, sonst aus der lokalen Datenbank. Die Karte zeigt die acht häufigsten, mit „Mehr anzeigen“ oben rechts bis zu 25.'],
        ['Geräte', 'Desktop, Mobil (Smartphone) oder Tablet, erkannt am Browser-Kennzeichen. Beim Überfahren eines Abschnitts im Ringdiagramm erscheinen Name, Zahl und Anteil; auf dem Handy per Tippen.'],
        ['Browser, Betriebssysteme, Sprachen', 'Ebenfalls aus den Angaben des Browsers. Die Sprache ist die im Browser eingestellte, z. B. <code>de-DE</code>. Wie bei Ländern und Städten zeigen die Karten die acht häufigsten, mit „Mehr anzeigen“ oben rechts bis zu 25.'],
    ]],
    ['id' => 'inhalte', 'icon' => 'bi-file-earmark-text', 'title' => 'Inhalte', 'terms' => [
        ['Top-Seiten', 'Die meistaufgerufenen Seiten. Bei gleicher Zahl alphabetisch. Wie alle Karten dieses Bereichs zeigt sie die acht häufigsten, mit „Mehr anzeigen“ oben rechts bis zu 25.'],
        ['Einstiegsseiten', 'Die erste Seite eines Besuchs: Dort landen Besucher, z. B. aus Google.'],
        ['Ausstiegsseiten', 'Die letzte Seite eines Besuchs: Von dort sind Besucher gegangen.'],
        ['Nicht gefunden (404)', 'Adressen, die auf der Fehlerseite gelandet sind, mit der häufigsten Herkunft: <code>Intern: /blog</code> heißt, ein Link auf der eigenen Seite /blog ist kaputt. Erkannt am Seitentitel („404“, „Seite nicht gefunden“) oder an <code>data-not-found</code> am Tracker-Code der Fehlerseite; das WordPress-Plugin setzt es automatisch.'],
        ['Suche auf der Website', 'Wonach Besucher in der Suche deiner Website suchen. Gezählt werden Adressen mit <code>?s=</code> (WordPress), <code>?q=</code>, <code>?search=</code>, <code>?query=</code> oder <code>?suche=</code>. Jeder Begriff zählt je Besuch einmal, auch beim Blättern durch die Ergebnisse. Ein Klick auf einen Begriff zeigt nur die Besuche, in denen danach gesucht wurde. Gespeichert wird nur der Begriff, klein geschrieben; E-Mail-Adressen und lange Nummern werden vorher ersetzt. Abschaltbar unter Integration → Konfiguration („Suchbegriffe erfassen“); dann fällt die Karte weg. Sucht deine Website ohne Parameter in der Adresse, etwa nur im Browser, erscheint hier nichts.'],
    ]],
    ['id' => 'marketing', 'icon' => 'bi-megaphone', 'title' => 'Marketing und Quellen', 'terms' => [
        ['Quellen', 'Woher ein Besuch kam, zusammengefasst: <strong>Direkt</strong> (Adresse eingetippt, Lesezeichen, App ohne Verweis), <strong>Suchmaschine</strong>, <strong>Social Media</strong>, <strong>E-Mail</strong> (z. B. Newsletter), <strong>Referral</strong> (Link auf einer anderen Website) und <strong>Kampagne</strong> (UTM-Parameter ohne bekannte Quelle).'],
        ['Referrer', 'Die genaue Website, von der ein Besucher kam, z. B. <code>google.com</code> oder <code>instagram.com</code>. Unterseiten der eigenen Domain zählen nicht als Referrer.'],
        ['Kampagnen-Links', 'Unter Integration → Kampagnen-Links: Zieladresse eintragen, dazu Quelle, Medium und/oder Kampagne, oder eine Vorlage wie „Newsletter“ wählen, dann den fertigen Link kopieren. Mindestens eins der drei Felder genügt, mit Quelle erscheint der Besuch auch unter „UTM-Quellen“. Die Eingaben werden kleingeschrieben, Umlaute umschrieben und Leerzeichen zu Bindestrichen, damit dieselbe Kampagne nicht in zwei Schreibweisen auftaucht. Der Link entsteht nur im Browser, gespeichert wird nichts.'],
        ['UTM-Parameter', 'Zusätze an Links für eigene Kampagnen, z. B. <code>?utm_source=newsletter&amp;utm_medium=email&amp;utm_campaign=fruehling</code>. Daraus entstehen die Karten „UTM-Quellen“, „UTM-Medium“ und „Kampagnen“. Die Parameter selbst werden nicht als Teil der Adresse gespeichert. Wie alle Karten dieses Bereichs zeigen sie die acht häufigsten, mit „Mehr anzeigen“ oben rechts bis zu 25.'],
    ]],
    ['id' => 'performance', 'icon' => 'bi-lightning-charge', 'title' => 'Performance', 'terms' => [
        ['Ladezeit &amp; Web Vitals', 'Ladezeiten, gemessen in echten Browsern der Besucher. Bewertet wie bei Google: <strong>gut</strong>, <strong>prüfen</strong> oder <strong>kritisch</strong>.'],
        ['Load', 'Zeit bis die Seite vollständig geladen ist. Gut bis 2,5 s.'],
        ['FCP (First Contentful Paint)', 'Zeit bis zum ersten sichtbaren Inhalt. Gut bis 1,8 s.'],
        ['LCP (Largest Contentful Paint)', 'Zeit bis das größte Element (meist Bild oder Überschrift) sichtbar ist. Gut bis 2,5 s.'],
        ['CLS (Cumulative Layout Shift)', 'Wie stark die Seite beim Laden springt, z. B. weil ein Bild nachrutscht. Gut bis 0,1.'],
        ['INP (Interaction to Next Paint)', 'Wie schnell die Seite auf Klicks und Eingaben reagiert. Gut bis 200 ms.'],
        ['Langsamste Seiten', 'Seiten mit der höchsten durchschnittlichen Ladezeit.'],
    ]],
    ['id' => 'events', 'icon' => 'bi-bullseye', 'title' => 'Events, Links und Fehler', 'terms' => [
        ['Events', 'Alle gezählten Aktionen: Klicks, Formulare und Link-Klicks zusammen.'],
        ['Events &amp; Klicks', 'Klicks auf Buttons und Links innerhalb der Website sowie abgeschickte Formulare. Eigene Namen per <code>data-track-event="Name"</code> am Element. Wie die übrigen Listen dieses Bereichs zeigt die Karte die acht häufigsten, mit „Mehr anzeigen“ oben rechts bis zu 25.'],
        ['Ausgehende Links', 'Klicks auf Links zu anderen Websites, ohne Parameter gespeichert.'],
        ['Downloads', 'Klicks auf Dateien wie PDF, ZIP oder Office-Dokumente und auf Links mit <code>download</code>-Attribut.'],
        ['E-Mail &amp; Telefon', 'Klicks auf <code>mailto:</code>- und <code>tel:</code>-Links.'],
        ['Fehler', 'JavaScript-Fehler, die im Browser der Besucher aufgetreten sind. Hilft, kaputte Skripte zu finden.'],
        ['Ø Scrolltiefe', 'Wie weit Besucher eine Seite im Schnitt nach unten gescrollt haben.'],
    ]],
    ['id' => 'werkzeuge', 'icon' => 'bi-tools', 'title' => 'Werkzeuge und Einstellungen', 'terms' => [
        ['CSV-Export', 'Lädt alle Ereignisse des Zeitraums als Tabelle herunter (für Excel oder Numbers): Seitenaufrufe mit Ladezeit, Verlassen einer Seite mit Dauer und Scrolltiefe, Klicks, Events und Fehler. Technische Signale wie der Herzschlag alle 30 Sekunden fehlen. Aktive Filter gelten auch hier.'],
        ['Backup', 'Sichert alle Statistik-Dateien als ZIP im Ordner <code>analytics/backup</code>.'],
        ['Teilen-Link', 'Geheimer Link, über den andere das Dashboard ohne Passwort ansehen und filtern können. Export, Backup und Einstellungen bleiben gesperrt. Unter Integration jederzeit neu erzeugen oder ausschalten.'],
        ['Wochenbericht', 'Montags ab 8 Uhr eine Mail mit den Zahlen der Vorwoche: Besucher, Besuche und Seitenaufrufe im Vergleich zur Woche davor, Besucher pro Tag, Top-Seiten, Herkunft und Ziele. Einschalten unter Integration → Wochenbericht. Verschickt wird über die Mail-Funktion des Webspace, ohne Mailkonto und ohne Cronjob: Der erste Besuch nach 8 Uhr löst den Versand aus. Die Testmail zeigt sofort, ob alles ankommt; sonst lohnt ein Blick in den Spam-Ordner.'],
        ['Tracking-Code', 'Die eine Zeile, die auf jeder Seite der Website stehen muss. Steht auf der Integrationsseite zum Kopieren; das WordPress-Plugin fügt ihn automatisch ein.'],
        ['Eigene Besuche nicht zählen', '„Dieses Gerät nicht zählen“ auf der Integrationsseite, oder <code>?rum=disable</code> an eine Adresse der Website hängen (zurück mit <code>?rum=enable</code>). Links aus dem Dashboard tragen <code>#qc-skip</code> und werden nie gezählt.'],
        ['Aufbewahrungsfrist', 'Nach wie vielen Monaten alte Statistiken automatisch gelöscht werden (Standard 13 Monate).'],
        ['Zwischenspeicher', 'Abgeschlossene Monate und vergangene Tage werden einmal ausgerechnet und gemerkt (<code>analytics/data/cache</code>). Neu gerechnet wird nur der heutige Tag, dadurch lädt das Dashboard auch bei vielen Besuchen schnell.'],
        ['Updates', 'QuietCount prüft auf GitHub, ob es eine neue Version gibt, und zeigt sie unter Integration an. Ein Klick installiert sie; die alte Version wird vorher in <code>analytics/backup</code> gesichert.'],
        ['Als App', 'Das Dashboard lässt sich auf dem Smartphone über „Zum Home-Bildschirm“ wie eine App ablegen.'],
        ['Demo-Daten anzeigen', 'Solange noch keine echten Besuche da sind, zeigt das Dashboard Beispielzahlen, damit man sieht, wie es später aussieht. Ein Hinweis oben macht das deutlich. Mit dem ersten echten Besuch verschwinden sie von selbst. Abschaltbar unter Integration → Konfiguration.'],
        ['Hash/Anker erfassen', 'Sprungziele wie <code>/#kontakt</code> zählen als eigene Seite, auch beim Wechsel innerhalb derselben Seite. Standardmäßig an; einstellbar unter Integration → Konfiguration → Erweitert.'],
        ['Parameter in Adressen erfassen', 'Zeigt Zusätze wie <code>?q=</code> oder <code>?seite=2</code> als Teil der Seitenadresse. Standardmäßig aus, damit keine persönlichen Angaben aus Adressen gespeichert werden. UTM-Parameter und die Suche auf der Website werden in beiden Fällen ausgewertet.'],
        ['Subdomains als intern behandeln', 'Kommt ein Besucher von einer Subdomain der eigenen Website, etwa <code>shop.example.com</code>, zählt das nicht als Referrer. Sinnvoll, wenn Shop, Blog oder Hilfe auf eigenen Subdomains liegen.'],
        ['Passwort ändern', 'Unter Integration: Aktuelles Passwort und zweimal das neue (mindestens 8 Zeichen). Gespeichert wird nur eine Prüfsumme, nie das Passwort selbst. Andere angemeldete Geräte werden danach abgemeldet.'],
        ['Systemstatus', 'Tabelle auf der Integrationsseite: Prüft, ob der Server alles bietet, was QuietCount braucht, etwa PHP-Version, beschreibbare Ordner und Schutzdateien. Steht irgendwo „Prüfen“, braucht dieser Punkt Aufmerksamkeit; meist steht in der Zeile auch, was zu tun ist.'],
        ['Statistiken löschen', 'Ganz unten auf der Integrationsseite. „Alle Statistiken löschen“ entfernt die Besuchsdaten; Domain, Passwort und Einstellungen bleiben, gezählt wird sofort weiter. „Komplett zurücksetzen“ löscht zusätzlich die Konfiguration, danach geht es mit dem Setup weiter (wer <code>setup.php</code> gelöscht hat, lädt die Datei vorher wieder hoch). Beides braucht das Passwort und ein eingetipptes „LÖSCHEN“; vorher entsteht ein Backup in <code>analytics/backup</code>.'],
        ['Darstellung', 'Hell oder dunkel. Standard ist „Automatisch“: Das Dashboard folgt der Einstellung des Geräts. Ein Klick auf „Darstellung“ in der Seitenleiste schaltet weiter auf „Hell“, dann „Dunkel“, dann zurück zu „Automatisch“; rechts daneben steht, was gerade gilt. Die Wahl merkt sich der Browser auf diesem Gerät.'],
    ]],
    ['id' => 'datenschutz', 'icon' => 'bi-shield-check', 'title' => 'Datenschutz und Bots', 'terms' => [
        ['Ohne Cookies', 'QuietCount setzt auf der Website keine Cookies. Besuche werden über eine zufällige Kennung im Sitzungsspeicher des Browser-Tabs zusammengehalten, die beim Schließen des Tabs verschwindet. Aufrufe aus mehreren Tabs fasst der Server über die täglich wechselnde Prüfsumme des Besuchers zu einem Besuch zusammen.'],
        ['Keine IP-Adresse', 'Die IP-Adresse wird nicht gespeichert, auch nicht als dauerhafte Prüfsumme. Sie fließt nur in eine Besucher-Kennung ein, die jeden Tag wechselt.'],
        ['Datenschutzerklärung', 'Auf der Integrationsseite steht ein Textvorschlag für die eigene Datenschutzerklärung, passend zu den aktuellen Einstellungen, zum Kopieren. Er ist ein Vorschlag, keine Rechtsberatung. Auch ohne Cookies legt QuietCount eine Kennung im Sitzungsspeicher des Browsers ab; ob dafür eine Einwilligung (Cookie-Banner) nötig ist, sollte jede Website für sich klären.'],
        ['Do-Not-Track', 'Hat ein Besucher „Nicht verfolgen“ im Browser eingeschaltet, wird er nicht gezählt; dasselbe gilt für „Global Privacy Control“. Abschaltbar mit <code>RESPECT_DO_NOT_TRACK = false</code> in config.php, der Tracker-Code auf der Integrationsseite bekommt dann <code>data-respect-dnt="0"</code>.'],
        ['Daten bei dir', 'Alle Statistiken liegen als einfache Dateien in <code>analytics/data</code> auf deinem Server. Es gibt keine Datenbank und keine Weitergabe an Dritte.'],
        ['Bots und Website-Checks', 'Uptime-Monitore und einfache Crawler führen kein JavaScript aus und erreichen QuietCount gar nicht. Suchmaschinen-Bots, Vorschau-Dienste und ferngesteuerte Browser werden erkannt und nicht gezählt.'],
        ['Besuche ohne Lebenszeichen', 'Ein echter Besucher meldet sich nach dem Seitenaufruf noch einmal: Beim Verlassen der Seite, alle 30 Sekunden beim Lesen, mit einem Klick oder einer zweiten Seite. Getarnte Bots laden eine Seite und brechen hart ab. Solche Besuche (eine Seite, danach nichts mehr) zählen nach zwei Minuten nicht mehr mit. Abschalten lässt sich das unter Integration → Konfiguration; gespeichert bleiben die Besuche trotzdem, ausgeschaltet sind sie wieder da, auch rückwirkend.'],
    ]],
    ['id' => 'tracker', 'icon' => 'bi-code-slash', 'title' => 'Tracker-Optionen für Entwickler', 'terms' => [
        ['<code>data-site</code>', 'Kennung der Website in QuietCount, meist die Domain.'],
        ['<code>data-track-event="Name"</code>', 'An einem Button, Link oder Formular: Zählt Klicks oder Absenden unter diesem Namen.'],
        ['<code>data-track-label="Text"</code>', 'Eigene Beschriftung für einen Klick statt des sichtbaren Texts.'],
        ['<code>data-track-ignore</code>', 'Klicks in diesem Bereich werden nicht gezählt.'],
        ['<code>data-not-found</code>', 'Am Tracker-Code einer Fehlerseite: Der Aufruf zählt unter „Nicht gefunden (404)“.'],
        ['<code>data-returning-visitors="1"</code>', 'Besucher über mehrere Tage wiedererkennen (siehe „Besucher“).'],
        ['<code>#qc-skip</code>', 'An eine Adresse gehängt: Dieser und alle weiteren Aufrufe im Tab zählen nicht. Funktioniert auch nach einem Anker, z. B. <code>/#kontakt#qc-skip</code>.'],
    ]],
];
function hilfe_h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
?><!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<?php echo quietcount_author_meta(); ?>
<title>QuietCount – Hilfe</title>
<link rel="icon" href="assets/favicon.ico" sizes="any">
<link rel="icon" type="image/png" sizes="32x32" href="assets/favicon-32x32.png">
<link rel="apple-touch-icon" href="assets/apple-touch-icon.png">
<link rel="manifest" href="manifest.php">
<meta name="color-scheme" content="light dark">
<meta name="theme-color" content="#0b1f3a" media="(prefers-color-scheme: light)">
<meta name="theme-color" content="#0a1729" media="(prefers-color-scheme: dark)">
<?php echo quietcount_theme_head(); ?>
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="QuietCount">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<link rel="stylesheet" href="assets/fonts/varela-round/varela-round.css?v=<?php echo urlencode(QUIETCOUNT_VERSION); ?>">
<link rel="stylesheet" href="assets/fonts/inter/inter.css?v=<?php echo urlencode(QUIETCOUNT_VERSION); ?>">
<link rel="stylesheet" href="assets/fonts/bootstrap-icons/bootstrap-icons.min.css?v=<?php echo urlencode(QUIETCOUNT_VERSION); ?>">
<style><?php echo $css ?: 'body{font-family:Arial,sans-serif;background:#f5f5f7;color:#1d1d1f}'; ?></style>
<style>
.help-tools{display:flex;flex-direction:column;gap:14px}
.help-search{position:relative;max-width:520px}
.help-search i{position:absolute;left:14px;top:50%;transform:translateY(-50%);color:var(--faint);pointer-events:none}
.help-search input{width:100%;padding:11px 14px 11px 40px;border:1px solid var(--field-border);border-radius:10px;background:var(--field);color:var(--ink);font:inherit;font-size:14px}
.help-search input:hover{border-color:var(--field-border-hover)}
.help-search input:focus{outline:2px solid var(--brand-2);outline-offset:1px}
.help-grid{columns:2;column-gap:16px}
.help-card{display:block;break-inside:avoid;margin:0 0 16px;scroll-margin-top:16px}
.help-card[hidden],.help-item[hidden]{display:none}
.help-card .card-title{margin:0 0 6px}
.help-list{margin:0;display:flex;flex-direction:column}
.help-item{padding:12px 0;border-top:1px solid var(--line)}
.help-item:first-child{border-top:0}
.help-item dt{font-weight:600;font-size:14px;color:var(--ink);margin:0 0 3px}
.help-item dd{margin:0;font-size:13.5px;line-height:1.55;color:var(--muted)}
.help-item code,.help-item dt code{font-size:12.5px;padding:1px 5px;border-radius:5px;background:var(--seg-bg);color:var(--ink);overflow-wrap:anywhere;word-break:break-word}
.help-item mark{background:rgba(245,185,65,.35);color:inherit;border-radius:3px;padding:0 1px}
.help-empty{display:none;color:var(--muted);font-size:14px}
.help-empty.show{display:block}
.help-more{font-size:13.5px;color:var(--muted);margin:0}
@media(max-width:1100px){.help-grid{columns:1}}
</style>
</head>
<body>
<div class="app">
  <div class="mobile-header">
    <div class="brand"><img src="assets/app-logo.svg" alt="" class="app-logo-img"><div><div class="brand-title">QuietCount</div><div class="brand-subtitle">Web Analytics. Einfach. Lokal.</div></div></div>
    <button class="mobile-menu-toggle<?php echo $updateAvailable ? ' has-update' : ''; ?>" type="button" aria-label="Menü öffnen<?php echo $updateAvailable ? ' (Update verfügbar)' : ''; ?>" aria-expanded="false"><i class="bi bi-list"></i></button>
  </div>
  <div class="mobile-menu-backdrop" aria-hidden="true"></div>
  <aside class="sidebar">
    <div class="brand"><img src="assets/app-logo.svg" alt="" class="app-logo-img"><div><div class="brand-title">QuietCount</div><div class="brand-subtitle">Web Analytics. Einfach. Lokal.</div></div></div>
    <nav class="nav">
      <a href="<?php echo quietcount_page_url('dashboard'); ?>"><i class="bi bi-grid-1x2"></i><span>Übersicht</span></a>
      <a href="<?php echo quietcount_page_url('dashboard', '#goals'); ?>"><i class="bi bi-flag"></i><span>Ziele</span></a>
      <a href="<?php echo quietcount_page_url('dashboard', '#audience'); ?>"><i class="bi bi-people"></i><span>Publikum</span></a>
      <a href="<?php echo quietcount_page_url('dashboard', '#content'); ?>"><i class="bi bi-file-earmark-text"></i><span>Inhalte</span></a>
      <a href="<?php echo quietcount_page_url('dashboard', '#marketing'); ?>"><i class="bi bi-megaphone"></i><span>Marketing</span></a>
      <a href="<?php echo quietcount_page_url('dashboard', '#performance'); ?>"><i class="bi bi-lightning-charge"></i><span>Performance</span></a>
      <a href="<?php echo quietcount_page_url('dashboard', '#events'); ?>"><i class="bi bi-bullseye"></i><span>Events, Links &amp; Fehler</span></a>
    </nav>
    <nav class="nav nav-secondary">
      <a href="<?php echo quietcount_page_url('integration'); ?>"><i class="bi bi-code-slash"></i><span>Integration</span><?php if ($updateAvailable): ?><span class="nav-badge" title="QuietCount <?php echo hilfe_h($updateStatus['release']['version']); ?> ist verfügbar">Update</span><?php endif; ?></a>
      <a class="active" href="<?php echo quietcount_page_url('hilfe'); ?>"><i class="bi bi-question-circle"></i><span>Hilfe</span></a>
      <?php echo quietcount_theme_toggle(); ?>
      <a href="<?php echo quietcount_page_url('dashboard', '?logout=1'); ?>"><i class="bi bi-box-arrow-right"></i><span>Logout</span></a>
    </nav>
    <div class="sidebar-footer"><strong>Hilfe</strong><br>Alle Begriffe und Möglichkeiten von QuietCount kurz erklärt.</div>
  </aside>
  <main class="main">
    <header class="topbar"><div class="topbar-title"><span class="eyebrow">Begriffe &amp; Möglichkeiten</span><h1>Hilfe</h1><p class="lead">Was die Zahlen bedeuten und was QuietCount alles kann.</p></div><div class="topbar-actions"><a class="btn" href="<?php echo quietcount_page_url('dashboard'); ?>"><i class="bi bi-arrow-left"></i> Dashboard</a></div></header>

    <div class="help-tools">
      <label class="help-search"><i class="bi bi-search" aria-hidden="true"></i><input id="helpSearch" type="search" placeholder="Begriff suchen, z. B. Bounce Rate" aria-label="Begriff suchen" autocomplete="off"></label>
      <nav class="page-toc" aria-label="Bereiche">
        <?php foreach ($sections as $s): ?><a href="#<?php echo hilfe_h($s['id']); ?>"><i class="bi <?php echo hilfe_h($s['icon']); ?>" aria-hidden="true"></i><?php echo hilfe_h($s['title']); ?></a><?php endforeach; ?>
      </nav>
      <p id="helpEmpty" class="help-empty">Kein Begriff gefunden. Mehr Details stehen im README auf <a href="https://github.com/chrishoppe/quietcount-analytics#readme" target="_blank" rel="noopener">GitHub</a>.</p>
    </div>

    <div class="help-grid">
      <?php foreach ($sections as $s): ?>
      <section id="<?php echo hilfe_h($s['id']); ?>" class="card help-card">
        <h2 class="card-title"><i class="bi <?php echo hilfe_h($s['icon']); ?>" aria-hidden="true"></i><?php echo hilfe_h($s['title']); ?></h2>
        <dl class="help-list">
          <?php foreach ($s['terms'] as $t): ?>
          <div class="help-item"><dt><?php echo $t[0]; ?></dt><dd><?php echo $t[1]; ?></dd></div>
          <?php endforeach; ?>
        </dl>
      </section>
      <?php endforeach; ?>
    </div>

    <p class="help-more">Einen Überblick über QuietCount gibt es auf der <a href="<?php echo hilfe_h(QUIETCOUNT_PROJECT_URL); ?>" target="_blank" rel="noopener">Projektseite</a>. Ausführliche Anleitungen zu Installation, Einstellungen und WordPress stehen im README auf <a href="https://github.com/chrishoppe/quietcount-analytics#readme" target="_blank" rel="noopener">GitHub</a>.</p>
    <footer class="footer"><span class="footer-made">Entwickelt mit gaaaanz viel <i class="bi bi-cup-hot-fill" aria-label="Kaffee"></i> in Köln, Deutschland</span></footer>
  </main>
</div>
<script>
(function(){
  var root = document.documentElement;
  var toggle = document.querySelector('.mobile-menu-toggle');
  var backdrop = document.querySelector('.mobile-menu-backdrop');
  function closeMenu(){ root.classList.remove('mobile-menu-open'); if(toggle) toggle.setAttribute('aria-expanded','false'); }
  function openMenu(){ root.classList.add('mobile-menu-open'); if(toggle) toggle.setAttribute('aria-expanded','true'); }
  if(toggle){ toggle.addEventListener('click', function(){ root.classList.contains('mobile-menu-open') ? closeMenu() : openMenu(); }); }
  if(backdrop){ backdrop.addEventListener('click', closeMenu); }
  document.addEventListener('keydown', function(e){ if(e.key === 'Escape') closeMenu(); });
  document.querySelectorAll('.nav a').forEach(function(a){ a.addEventListener('click', closeMenu); });

  // Suche: Blendet Begriffe aus, in denen das Wort nicht vorkommt, und markiert Treffer im Begriff.
  var input = document.getElementById('helpSearch');
  var empty = document.getElementById('helpEmpty');
  var items = [].slice.call(document.querySelectorAll('.help-item'));
  items.forEach(function(it){ var dt = it.querySelector('dt'); dt.setAttribute('data-html', dt.innerHTML); });
  function norm(s){ return String(s).toLowerCase().normalize ? String(s).toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '') : String(s).toLowerCase(); }
  function run(){
    var q = norm(input.value.trim());
    var any = false;
    items.forEach(function(it){
      var dt = it.querySelector('dt');
      dt.innerHTML = dt.getAttribute('data-html');
      var hit = !q || norm(it.textContent).indexOf(q) !== -1;
      it.hidden = !hit;
      if (hit) any = true;
      if (hit && q && dt.children.length === 0) {
        var text = dt.textContent, i = norm(text).indexOf(q);
        if (i !== -1) dt.innerHTML = '';
        if (i !== -1) { dt.appendChild(document.createTextNode(text.slice(0, i))); var m = document.createElement('mark'); m.textContent = text.slice(i, i + q.length); dt.appendChild(m); dt.appendChild(document.createTextNode(text.slice(i + q.length))); }
      }
    });
    document.querySelectorAll('.help-card').forEach(function(card){
      card.hidden = !card.querySelector('.help-item:not([hidden])');
    });
    empty.classList.toggle('show', !any);
  }
  if (input) input.addEventListener('input', run);
})();
</script>
<?php echo quietcount_tips_script(); ?>
</body>
</html>
