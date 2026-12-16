<?php
// Einstieg für den QR-Code / die Subdomain plopp.example.org (Subdomain zeigt in diesen Ordner).
// Leitet auf die Hauptadresse der App (config.php: canonical_url). Dort: Login, danach direkt Bier-Button.
declare(strict_types=1);
require __DIR__ . '/lib/core.php';
plopp_redirect();
