<?php
// Konfiguration der Getränkekasse.
// ANLEITUNG: Diese Datei als "config.php" kopieren und anpassen. config.php wird NICHT ins Git übernommen
// und ist per .htaccess gesperrt.
return [
    // Pfad zur SQLite-Datenbank. EMPFOHLEN: außerhalb des Web-Roots ablegen (siehe docs/HANDBUCH.md).
    // Standard: Unterordner data/ (durch .htaccess gesperrt).
    'db_path'      => __DIR__ . '/data/getraenkekasse.sqlite',

    'timezone'     => 'Europe/Berlin',

    // Ordner für Datensicherungen. Leer = Unterordner "backups" neben der Datenbank (per .htaccess gesperrt).
    'backup_dir'   => '',

    // Wie lange eine Anmeldung gültig bleibt (Tage). Wird bei Benutzung automatisch verlängert.
    'session_days' => 730,

    // Hauptadresse der App (mit Slash am Ende), z. B. 'https://example.org/getraenkekasse/'.
    // Aufrufe über eine Plopp-Subdomain werden hierhin umgeleitet. Leer lassen = keine Umleitung.
    'canonical_url' => '',

    // Quelle für Updates (GitHub-Repository mit veröffentlichten Releases). Leer = Standard des Projekts.
    // Auch im Admin-Menü unter Updates änderbar.
    'update_repo' => '',

    // Startwerte (können später im Admin-Menü geändert werden)
    'default_app_name' => 'Getränkekasse',
    'default_plopp_url' => '',
];
