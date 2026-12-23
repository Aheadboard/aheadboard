# aheadboard.com – Betrieb und Deployment

Statische Website auf netcup Webhosting (Plesk). Jeder Push auf `main` lädt die
Seite per FTPS hoch und prüft sie anschließend live
(`.github/workflows/deploy.yml`).

Livegang: 6. Dezember 2026.

---

## Wie der Betrieb aussieht

| | |
|---|---|
| Produktivseite | `https://aheadboard.com` (DE) und `/en/` (EN) |
| `www.aheadboard.com` | 301 auf die Apex-Domain, per `.htaccess` |
| `aheadboard.de`, `www.aheadboard.de` | eigene Domain mit Hosting-Typ *301 Moved Permanently* auf `https://aheadboard.com` – pfadtreu |
| Zertifikate | Let's Encrypt, zwei Stück (`.com` + www, `.de` + www), automatische Erneuerung |
| Deployment | GitHub Actions → FTPS, nur geänderte Dateien |
| Kontaktadresse | `kontakt@aheadboard.com`, Postfach bei netcup |
| Log-Rotation | täglich, 14 Dateien – passend zur Frist in der Datenschutzerklärung |

Alle konto- und serverspezifischen Werte stehen im netcup CCP unter
*Produkte* → Webhosting-Paket → *Overview*. Dieses Repository ist öffentlich,
deshalb stehen sie hier nicht.

---

## Zertifikate erneuern oder neu ausstellen

**Nicht über Plesk.** Die SSL-It!-Extension ist in diesem Paket direkt im
Panel nicht erreichbar („Permission denied"), und das alte
Let's-Encrypt-Modul verweist nur auf sie.

Der Weg führt über das CCP, das eine gültige Session an die Extension
übergibt:

CCP → *Produkte* → Webhosting-Paket → unten **Select a domain** → Domain
wählen → Kachel **Let's Encrypt**.

Dort *Secure the domain name* und *Include a „www" subdomain* ankreuzen,
Validierung über HTTP-01, dann *Get it free*. Wildcard wird nicht gebraucht
und würde DNS-Validierung erfordern.

> **Achtung bei `aheadboard.de`:** Ein Wechsel des Hosting-Typs entfernt das
> Zertifikat der Domain. Nach jeder solchen Änderung das Zertifikat neu
> ausstellen und von außen prüfen – der HTTP-Status allein verrät den Fehler
> nicht, weil die Weiterleitung weiterhin 301 liefert.

## Deployment

Push auf `main`, oder in GitHub unter *Actions* → *Deploy to netcup* →
**Run workflow**.

Secrets im Repository (*Settings* → *Secrets and variables* → *Actions*):
`FTP_SERVER`, `FTP_USERNAME`, `FTP_PASSWORD`. Der FTP-Benutzer ist ein
eigener Zugang nur fürs Deployment, dessen Basisverzeichnis direkt der
Document root der Domain ist – deshalb `server-dir: ./`. Liegt das
Basisverzeichnis höher, die Repo-Variable `FTP_SERVER_DIR` setzen.

Fehlen die Secrets, überspringt der Workflow den Upload und bleibt grün.

Der Workflow prüft nach dem Upload selbst, ob

- Startseite, `/en/`, Impressum, Datenschutz, robots.txt und sitemap.xml mit 200 antworten,
- eine unbekannte URL mit 404 antwortet,
- die Security-Header gesetzt sind (Beweis, dass die `.htaccess` übernommen wurde),
- HTTP auf HTTPS umleitet.

Schlägt eine Prüfung fehl, wird der Job rot.

> Plesks eigener Schalter *Redirect from http to https* (unter SSL It!) bleibt
> bewusst aus. Würde nginx die Weiterleitung übernehmen, bestünde die
> Live-Prüfung auch dann, wenn die `.htaccess` gar nicht angekommen wäre.

## Anfrageformular

`anfrage.php` (DE) und `anfrage.php?lang=en` (EN). Ohne JavaScript, Cookies,
Captcha und Drittanbieter. Die Anfrage geht per PHP-`mail()` an
`kontakt@aheadboard.com`, Absender ist dieselbe Adresse, „Antworten“ geht an
die anfragende Person. Es gibt bewusst keine automatische Bestätigungsmail,
sonst ließen sich darüber Mails an fremde Adressen auslösen.

Spam-Schutz: ein unsichtbares Köderfeld und höchstens 5 Anfragen je Anschluss
und Stunde bzw. 100 je Tag. Der Zustand liegt in `anfrage-daten/` auf dem
Server.

**Nach dem Livegang einmal von Hand testen:** Anfrage absenden und prüfen, ob
sie im Postfach ankommt (auch im Spam-Ordner). Die Live-Prüfung im Workflow
sieht nur, dass die Seite lädt, nicht dass Mails zugestellt werden.

## Bei inhaltlichen Änderungen

- `sitemap.xml`: `lastmod` mitpflegen.
- Impressum und Datenschutzerklärung prüfen, wenn sich Hoster, Mailanbieter
  oder eingebundene Dienste ändern. Die Datenschutzerklärung sagt derzeit zu:
  keine Drittanbieter-Inhalte, Schriften ausschließlich vom eigenen Server,
  Logfiles nach 14 Tagen gelöscht. Wer eines davon ändert, muss den Text ändern.
- Das Zählskript der Reichweitenmessung steht inline am Ende von `index.html`
  und `en/index.html`, die Gegenstelle ist `mess.php`, die Auswertung liegt
  unter `/auswertung/`. Die Rohdaten schreibt der Server selbst nach
  `mess-daten/`; dieses Verzeichnis gehört nicht ins Repository und wird vom
  Deploy nicht angefasst. Wer an der Messung etwas ändert, muss Ziffer 5 der
  Datenschutzerklärung nachziehen.
- `llms.txt` gibt den Seiteninhalt für Sprachmodelle wieder und wiederholt ihn
  dabei wörtlich. Wer Profil, Themen, Formate oder FAQ auf der Startseite ändert,
  muss die Datei nachziehen, sonst driftet sie auseinander. Sie trägt oben ein
  Datum, an dem sich das ablesen lässt.
- Schriften: Herkunft, Lizenzlage und Bauanleitung stehen in `fonts/README.md`.
  Die `@font-face`-Regeln liegen inline in allen fünf HTML-Dateien und in `anfrage.php`, eine
  Änderung muss überall nachgezogen werden.

## Reichweitenmessung

Eigenes Verfahren, kein Drittanbieter, keine Cookies. Das Zählskript meldet an
`mess.php`, das die Daten tageweise als NDJSON nach `mess-daten/` schreibt.
Gespeichert werden Tag und Stunde, Seite, Sprache, Hostname der verweisenden
Seite, Fensterbreite als Kategorie, Verweildauer, Scrolltiefe sowie die beiden
Merkmale „Kontaktabschnitt gesehen" und „Mail-Adresse angeklickt". Statt der
IP-Adresse wird eine Prüfsumme mit täglich wechselndem Zufallswert abgelegt.
Rohdaten werden nach 180 Tagen gelöscht, der Zufallswert nach zwei Tagen.

Die Auswertung unter `/auswertung/` ist nur mit Passwort erreichbar und
nirgends verlinkt. Aus dem Suchindex halten sie der Header
`X-Robots-Tag: noindex` und das robots-Meta-Element. In `robots.txt` steht sie
absichtlich **nicht**: Ein `Disallow` würde Crawler daran hindern, das
`noindex` zu lesen, sodass die Adresse ohne Inhalt doch im Index landen
könnte, und es würde den Pfad jedem verraten, der `robots.txt` öffnet.

Die Seite zeigt auch hinter dem Passwort nur Summen. Quellen, Sprachen und
Seiten erscheinen einzeln erst ab drei verschiedenen Besuchern, alles darunter
gesammelt in einer Zeile. Seiten werden nur aus einer festen Liste benannt,
damit erfundene Adressen, die jemand an `mess.php` schickt, nicht auf der
Seite stehen. Das Ergebnis wird je Zeitraum fünf Minuten zwischengespeichert
(`mess-daten/.auswertung-*.json`), damit häufige Aufrufe nicht jedes Mal alle
Rohdaten einlesen. Wer gezielt aus vielen Anschlüssen Fantasie-Quellen meldet,
kann sie trotzdem in die Liste bringen.

**Passwort setzen oder ändern:** GitHub → *Settings* → *Secrets and variables*
→ *Actions* → Secret `AUSWERTUNG_PASSWORT` (mindestens 12 Zeichen, am besten
aus dem Passwortmanager), danach *Actions* → *Deploy to netcup* →
**Run workflow**. Beim Anmelden ist der Benutzername beliebig. Der Deploy legt
nur eine Prüfsumme als `auswertung/zugang.php` auf den Server; ohne Secret
bleibt die Seite gesperrt. Es gibt keine Sperre nach Fehlversuchen, deshalb ein
langes, zufälliges Passwort wählen.

Das Anfrageformular läuft ohne JavaScript, deshalb zählt `anfrage.php` selbst:
„geöffnet“, „gesendet“ und „fehlgeschlagen“, in dieselben Tagesdateien, ohne
Formularinhalte. Die Auswertung zeigt dafür Gesamtzahlen, auch unter drei.

Besucher mit „Do Not Track" oder „Global Privacy Control" werden nicht
gezählt, ebenso wenig Seitenaufrufe ohne JavaScript (das Formular ausgenommen). Die Zahlen sind deshalb eine
Untergrenze, kein Vollbild.

## Offen

- Google Search Console und Bing Webmaster Tools sind eingerichtet und
  bestätigt (12. Dezember 2026). Prüfen, ob `sitemap.xml` dort eingereicht ist.

---

## Fehlersuche

**Endlos-Weiterleitung (`ERR_TOO_MANY_REDIRECTS`)**
Plesk stellt nginx als Reverse Proxy vor Apache, dabei ist `%{HTTPS}` in Apache
oft `off`. Die `.htaccess` prüft deshalb zusätzlich `X-Forwarded-Proto`. Tritt
die Schleife dennoch auf: in Plesk die eigene HTTP→HTTPS-Weiterleitung
deaktivieren, oder umgekehrt den `HTTP -> HTTPS`-Block in der `.htaccess`
auskommentieren.

**Zertifikatswarnung auf `aheadboard.de`**
Das Zertifikat wurde beim Umstellen des Hosting-Typs entfernt. Neu ausstellen,
siehe oben.

**Darstellung ohne JavaScript**
Die Einblend-Animation hängt an der Klasse `js`, die ein Inline-Skript im
`<head>` setzt. Ohne JavaScript greift `.js .rv{opacity:0}` nicht, die Seite
ist also vollständig lesbar. Eine weiße Seite hat eine andere Ursache.

**`.htaccess` wird nicht übernommen**
Prüfen, ob die Datei tatsächlich hochgeladen wurde (FTP-Clients verstecken
Dateien mit Punkt am Anfang standardmäßig). Der Live-Check im Workflow deckt
das ab.
