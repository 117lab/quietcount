<?php

declare(strict_types=1);

const ANALYTICS_VERSION = '2.9.2'; // nur informativ, massgeblich ist version.php
const SETUP_COMPLETED = false;

const ALLOWED_SITE_IDS = [];

const DASHBOARD_PASSWORD = 'dein-sicheres-passwort';
const DASHBOARD_PASSWORD_HASH = '';
const DASHBOARD_SESSION_NAME = 'selfhosted_analytics_dashboard';

// Wird von setup.php automatisch durch einen zufälligen Wert ersetzt. Bei manueller Einrichtung
// einen eigenen, langen Zufallswert eintragen (z. B. 32+ zufällige Zeichen).
const SECRET_SALT = 'bitte-durch-setup-ersetzen';

const DATA_DIR = __DIR__ . '/data';
const BACKUP_DIR = __DIR__ . '/backup';
const DATA_ROTATION = 'monthly';
// Daten nach so vielen Monaten automatisch loeschen (ganze Monate, inkl. Daten-Backups); 0 = unbegrenzt.
const DATA_RETENTION_MONTHS = 13;
const EVENTS_FILE = DATA_DIR . '/events.ndjson';
const GEO_CACHE_FILE = DATA_DIR . '/geo_cache.json';

const RESPECT_DO_NOT_TRACK = true;
const IGNORE_BOTS = true;
// Besuche ohne Lebenszeichen (eine Seite geladen, danach nichts mehr, typisch für getarnte Bots) nicht zählen.
const IGNORE_SILENT_VISITS = true;
const TRACK_INTERNAL_ANALYTICS = false;

const TRACK_HASH = true;
const TRACK_QUERY_STRING = false;
// Suchbegriffe der eigenen Website erfassen (?s=, ?q=, ?search=, ?query=, ?suche=), bereinigt und ohne
// E-Mail-Adressen oder lange Nummern. Die übrigen Parameter der Adresse werden nicht gespeichert.
const SITE_SEARCH = true;

// Laender werden immer lokal erkannt (analytics/geo). Nur fuer Staedte wird die IP-Adresse
// an GEO_PROVIDER_URL gesendet; deshalb standardmaessig aus.
const ENABLE_GEO_LOOKUP = false;
const GEO_TIMEOUT_SECONDS = 1.6;
const GEO_PROVIDER_URL = 'https://ipwho.is/%s?fields=success,country,country_code,region,city,latitude,longitude,timezone&lang=de';

const ALLOWED_ORIGINS = ['*'];

// IPs oder CIDR-Bereiche von Reverse-Proxys/CDNs (z. B. Cloudflare). Nur von diesen werden
// CF-Connecting-IP und X-Forwarded-For ausgewertet. Leer = immer REMOTE_ADDR verwenden.
const TRUSTED_PROXIES = [];

const MAX_EVENT_BYTES = 45000;
const DASHBOARD_DEFAULT_DAYS = 7;
const DASHBOARD_TIMEZONE = 'Europe/Berlin';

const PROJECT_DOMAIN = 'example.com';
const TREAT_SUBDOMAINS_AS_INTERNAL = false;

const DEMO_WHEN_EMPTY = true;
// Einmal am Tag bei GitHub nach einer neuen Version fragen (Hinweis im Dashboard). false = aus.
const UPDATE_CHECK = true;

// Ziele: Seitenaufrufe oder Events, die als Abschluss zählen. Am einfachsten unter Integration → Ziele pflegen.
// Beispiel: [['name' => 'Kontakt', 'type' => 'page', 'value' => '/danke'], ['name' => 'Newsletter', 'type' => 'event', 'value' => 'Newsletter']]
const GOALS = [];
// Länder, die in keiner Auswertung mitzählen (Ländercodes, z. B. ['CN', 'BR']). Am einfachsten unter
// Integration → Ausschlüsse pflegen. Die Besuche bleiben gespeichert und zählen wieder, sobald das Land fehlt.
const EXCLUDED_COUNTRIES = [];
// Teilen-Link nur zum Lesen (Integration → Teilen-Link). Leer = ausgeschaltet.
const SHARE_TOKEN = '';
// Wochenbericht per Mail, montags ab 8 Uhr mit den Zahlen der Vorwoche (Integration → Wochenbericht).
// Absender leer = quietcount@ plus Projekt-Domain. Die Dashboard-Adresse für den Knopf in der Mail
// trägt QuietCount beim Speichern selbst ein.
const REPORT_ENABLED = false;
const REPORT_RECIPIENTS = [];
const REPORT_FROM = '';
const REPORT_DASHBOARD_URL = '';
?>
