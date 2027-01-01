# Terminal-API (`terminal_api.php?a=<aktion>`, Header `X-Terminal-Key`)
| Aktion | Body | Antwort |
|---|---|---|
| `sync[&h=hash][&mt=0\|1]` GET (`mt` = Wartungsmodus am Gerät; Einstellungen `c.mt`) | – | `{h,n,ps,ph,fl,ft,u:[[id,name,offene,admin,[chip-uids]]]}` oder `{nc:1}` |
| `book` POST | `{b:[{c,u,a,s}]}` (c Client-ID, u Mitglied, a Alter in s, s Quelle) | `{r:[[c,"ok\|dup\|err",offene,freibier 0/1]],fl}` |
| `storno` POST | `{u,by}` | `{ok:1,open,fl}` / `{ok:0,e:"none\|unknown"}` |
| `freeadd` POST | `{n,by}` oder `{end:1,by}` | `{ok:1,fl,ft}` |
| `assign` POST | `{u,uid,by}` | `{ok:1}` / `{ok:0,e:"taken\|unknown\|uid",u:Name}` |
| `pair` POST (ohne Schlüssel) | `{code}` | `{ok:1,name,key}` – löst den Kopplungscode ein, der Geräteschlüssel wird dabei neu erzeugt |
| `authcheck` POST | `{t}` | `{ok:1,name,role}` / `{ok:0}` (Einmal-Token der Web-Anmeldung) |
`by` = Benutzer-ID eines Kassenwarts/Admins oder 0 (Admin-PIN). Freibier entscheidet allein die Getränkekasse (`lib/booking.php`).
