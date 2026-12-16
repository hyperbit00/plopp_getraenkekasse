<?php
declare(strict_types=1);
require __DIR__ . '/lib/core.php';
if (is_plopp_host() && !isset($_GET['plopp'])) { plopp_redirect(); } // Aufruf über plopp.* → Hauptadresse
$name = '';
try { $name = (string)setting('app_name'); } catch (Throwable $e) { $name = 'Getränkekasse'; }
$v = fn(string $f) => (int)@filemtime(__DIR__ . '/' . $f);
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-cache');
$e = fn($s) => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
?><!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<title><?= $e($name) ?></title>
<meta name="theme-color" content="#c62828">
<meta name="robots" content="noindex,nofollow">
<link rel="manifest" href="manifest.webmanifest">
<link rel="icon" type="image/png" href="assets/icon-192.png">
<link rel="apple-touch-icon" href="assets/icon-180.png">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="Bierliste">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<link rel="stylesheet" href="assets/app.css?v=<?= $v('assets/app.css') ?>">
</head>
<body>
<div id="app"><p style="padding:30px;text-align:center;color:#888">Lade …</p></div>
<noscript><p style="padding:20px">Bitte JavaScript aktivieren.</p></noscript>
<script src="assets/qr.js?v=<?= $v('assets/qr.js') ?>"></script>
<script src="assets/auth.js?v=<?= $v('assets/auth.js') ?>"></script>
<script src="assets/app.js?v=<?= $v('assets/app.js') ?>"></script>
<script src="assets/sound.js?v=<?= $v('assets/sound.js') ?>"></script>
<script src="assets/passkey.js?v=<?= $v('assets/passkey.js') ?>"></script>
<script src="assets/help.js?v=<?= $v('assets/help.js') ?>"></script>
<script src="assets/admin.js?v=<?= $v('assets/admin.js') ?>"></script>
</body>
</html>
