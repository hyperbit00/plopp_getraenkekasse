<?php
// Buchungslogik für Striche (inkl. Freibier). Gemeinsam genutzt von api.php (App) und terminal_api.php (Plopp-Terminal),
// damit beide exakt dieselben Regeln verwenden. Beide Funktionen müssen innerhalb einer Transaktion (BEGIN IMMEDIATE) laufen.
declare(strict_types=1);

/** Transaktion mit sofortiger Schreibsperre (wie tx() in api.php). */
function bk_tx(callable $fn) {
    $pdo = db();
    $pdo->exec('BEGIN IMMEDIATE');
    try { $r = $fn(); $pdo->exec('COMMIT'); return $r; }
    catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->exec('ROLLBACK'); throw $e; }
}

/** Strich buchen. Freibier: nur für heutige Striche und bezahlpflichtige Getränke, Bestand wird in derselben Transaktion reduziert. */
function entry_create(PDO $pdo, int $member, int $drink, int $qty, string $date, string $cid, int $createdBy, bool $noFree = false, string $channel = 'web'): array {
    if ($cid !== '') { // bereits verarbeitet? (Doppelklick, Wiederholung bei schlechtem Netz)
        $st = $pdo->prepare('SELECT id,free FROM entries WHERE client_id=?'); $st->execute([$cid]);
        if ($x = $st->fetch()) return ['id' => (int)$x['id'], 'ids' => [(int)$x['id']], 'free' => (int)$x['free'] === 1 ? 1 : 0, 'dup' => true];
    }
    $m = $pdo->prepare('SELECT id, no_charge, test_user, test_terminal, test_web FROM users WHERE id=? AND active=1 AND is_member=1'); $m->execute([$member]);
    $mr = $m->fetch();
    if (!$mr) fail('Mitglied nicht gefunden oder deaktiviert');
    if ((int)$mr['test_user'] === 1) { // Testbenutzer: Ablauf wie echt, aber nichts wird gespeichert (kein Strich, kein Bestand, kein Freibier)
        if (!(int)$mr[$channel === 'terminal' ? 'test_terminal' : 'test_web']) fail('Der Testbenutzer ist für diesen Weg abgeschaltet');
        return ['id' => -1, 'ids' => [-1], 'free' => 0, 'dup' => false, 'test' => true];
    }
    $noCharge = (int)$mr['no_charge'] === 1;   // Gast/Kostenstelle: nicht Freibier, sondern die Kasse übernimmt den Rest
    if ($drink <= 0) { $drink = (int)$pdo->query('SELECT id FROM drinks WHERE active=1 ORDER BY sort,id LIMIT 1')->fetchColumn(); }
    $d = $pdo->prepare('SELECT id, price_cents FROM drinks WHERE id=? AND active=1'); $d->execute([$drink]);
    $dr = $d->fetch(); if (!$dr) fail('Getränk nicht gefunden');
    $free = 0; $f = free_get();
    if (!$noFree && $date === today() && (int)$dr['price_cents'] > 0) $free = min($qty, $f['left']);
    $ins = $pdo->prepare('INSERT INTO entries(member_id,drink_id,qty,consumed_on,price_cents,created_at,created_by,client_id,free) VALUES(?,?,?,?,?,?,?,?,?)');
    $ids = [];
    if ($free > 0) {
        $ins->execute([$member, $dr['id'], $free, $date, 0, now(), $createdBy, $cid !== '' ? $cid : null, 1]); $ids[] = (int)$pdo->lastInsertId();
        free_set($f['left'] - $free, $f['total']);
    }
    if ($qty - $free > 0) {
        $cidP = $cid !== '' ? ($free > 0 ? $cid . '-p' : $cid) : null;
        if ($noCharge) { // kein Betrag für die Person; Wert merken, damit die Kasse die übernommenen Kosten sieht
            $pdo->prepare('INSERT INTO entries(member_id,drink_id,qty,consumed_on,price_cents,created_at,created_by,client_id,free,cost_cents) VALUES(?,?,?,?,?,?,?,?,?,?)')
                ->execute([$member, $dr['id'], $qty - $free, $date, 0, now(), $createdBy, $cidP, 2, (int)$dr['price_cents']]);
        } else {
            $ins->execute([$member, $dr['id'], $qty - $free, $date, $dr['price_cents'], now(), $createdBy, $cidP, 0]);
        }
        $ids[] = (int)$pdo->lastInsertId();
    }
    return ['id' => $ids[0], 'ids' => $ids, 'free' => $free, 'dup' => false];
}

/** Strich stornieren (Berechtigung prüft der Aufrufer). Freibier geht zurück in den Bestand. */
function entry_void_core(PDO $pdo, array $e, int $by, string $reason): void {
    $pdo->prepare('UPDATE entries SET voided_at=?, voided_by=?, void_reason=? WHERE id=?')->execute([now(), $by, $reason, $e['id']]);
    if ((int)$e['free'] === 1) { $f = free_get(); free_set(min($f['total'], $f['left'] + (int)$e['qty']), $f['total']); }
    audit($by, 'entry_void', (int)$e['id'], "member={$e['member_id']} qty={$e['qty']} date={$e['consumed_on']}");
}
