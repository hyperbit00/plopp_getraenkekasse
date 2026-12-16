# API-Test gegen die echte Getränkekasse
```
cp -r <entpackte Getraenkekasse_v1.18.1>/getraenkekasse /tmp/gkt && rm -f /tmp/gkt/data/*.sqlite*
php tests/seed_test_db.php          # legt Testbenutzer, Gerät "test" (Schlüssel key123) an
php -S 127.0.0.1:8098 -t /tmp/gkt &
bash tests/test_terminal_api.sh     # Ausgabe mit den erwarteten Antworten
```
(Pfad /tmp/gkt und Port 8098 sind in den Skripten fest eingetragen.)
