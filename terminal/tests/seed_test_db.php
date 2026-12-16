<?php
chdir('/tmp/gkt'); require '/tmp/gkt/lib/core.php';
$p = db();
$ins = $p->prepare("INSERT INTO users(username,display_name,pw_hash,role,is_member,active,created_at) VALUES(?,?,?,?,1,1,?)");
foreach ([['anna','Anna Müller','user'],['bernd','Bernd Schulz','kassenwart'],['zoe','Zoe Zander','admin'],['joerg','Jörg Östreich','user']] as $u) $ins->execute([$u[0],$u[1],pw_hash('Passwort1'),$u[2],now()]);
$p->prepare("INSERT INTO users(username,display_name,pw_hash,role,is_member,active,created_at) VALUES('terminal-test','Plopp-Terminal test',?,'user',0,0,?)")->execute([pw_hash('x'),now()]);
$p->prepare('INSERT INTO terminal_devices(name,key_hash,user_id,created_at) VALUES(?,?,?,?)')->execute(['test',hash('sha256','key123'),$p->lastInsertId(),now()]);
echo "ok\n";
