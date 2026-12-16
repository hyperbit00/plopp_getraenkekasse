B=http://127.0.0.1:8098/terminal_api.php; K='X-Terminal-Key: key123'
j(){ curl -s -H "$K" "$@"; echo; }
echo "# ohne Schluessel"; curl -s $B?a=sync; echo
echo "# sync"; j "$B?a=sync" | tee /tmp/sync.json
H=$(python3 -c "import json;print(json.load(open('/tmp/sync.json'))['h'])")
echo "# sync mit hash"; j "$B?a=sync&h=$H"
echo "# Freibier aufstocken 2 (Admin Zoe=3)"; j -X POST -d '{"n":2,"by":3}' "$B?a=freeadd"
echo "# 3 Buchungen Anna (id1): 2 frei + 1 bezahlt"; j -X POST -d '{"b":[{"c":"a1","u":1,"a":0},{"c":"a2","u":1,"a":0},{"c":"a3","u":1,"a":0}]}' "$B?a=book"
echo "# Wiederholung a1 -> dup"; j -X POST -d '{"b":[{"c":"a1","u":1,"a":0}]}' "$B?a=book"
echo "# Offline-Buchung von gestern (a=90000) -> nie frei"; j -X POST -d '{"b":[{"c":"o1","u":4,"a":90000}]}' "$B?a=book"
echo "# unbekannter Nutzer"; j -X POST -d '{"b":[{"c":"x1","u":99}]}' "$B?a=book"
echo "# Storno Anna (letzter=bezahlter Strich)"; j -X POST -d '{"u":1,"by":3}' "$B?a=storno"
echo "# Storno durch normalen Nutzer verboten"; j -X POST -d '{"u":1,"by":1}' "$B?a=storno"
echo "# Storno via PIN (by=0) -> freies Bier zurueck in Bestand"; j -X POST -d '{"u":1,"by":0}' "$B?a=storno"
echo "# sync zeigt fl"; j "$B?a=sync" | python3 -c "import sys,json;d=json.load(sys.stdin);print('fl',d['fl'],'ft',d['ft'],[ (x[1],x[2]) for x in d['u']])"
echo "# assign"; j -X POST -d '{"u":1,"uid":"04a1b2c3","by":3}' "$B?a=assign"
echo "# assign belegt"; j -X POST -d '{"u":4,"uid":"04A1B2C3","by":3}' "$B?a=assign"
echo "# assign ungueltig"; j -X POST -d '{"u":4,"uid":"zz","by":3}' "$B?a=assign"
echo "# Freibier beenden"; j -X POST -d '{"end":1,"by":0}' "$B?a=freeadd"
echo "# authcheck falsches Token"; j -X POST -d '{"t":"nix"}' "$B?a=authcheck"
