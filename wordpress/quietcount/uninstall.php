<?php
// Beim Löschen des Plugins nur die Plugin-Einstellungen entfernen.
// QuietCount selbst und alle Statistiken im Ordner /analytics bleiben unberührt.
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}
delete_option('quietcount_settings');
