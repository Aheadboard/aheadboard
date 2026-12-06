# aheadboard.com – Deployment

Statische Website, gehostet auf netcup Webhosting (Plesk). Deployment erfolgt
automatisch: jeder Push auf `main` lädt die Seite per FTPS hoch
(`.github/workflows/deploy.yml`).

---

## Stand vor dem ersten Livegang

Geprüft am 6. Dezember 2026:

| Prüfung | Ergebnis |
|---|---|
| `aheadboard.com` DNS | zeigt auf `46.38.243.234` – netcup **Domainparking**, nicht auf das Webhosting |
| Plesk-Vhost | **existiert bereits** und ist korrekt konfiguriert |
| DNS-Zone | enthält **genau einen** Eintrag: `@ A 46.38.243.234` – kein www, kein MX, kein AAAA |
| `aheadboard.de` DNS | zeigt auf dieselbe Parking-IP |
| `www.aheadboard.com` | **kein DNS-Record** – löst nicht auf |
| HTTPS (Port 443) | **geschlossen**, kein Zertifikat |
| MX-Record | **keiner** – `kontakt@aheadboard.com` empfängt keine Mail |
| Nameserver | netcup (`netcup.firstns.cc` usw.) – korrekt |

Die Domain ist also bei netcup registriert, aber noch **keinem Webhosting-Paket
zugeordnet**. Das sind die Schritte unten.

---

## Zugangsdaten und Zielwerte

Dieses Repository ist öffentlich, deshalb stehen hier keine Konto-, Login-
oder Serverdaten. Alle benötigten Werte stehen im netcup CCP unter
*Produkte* → Webhosting-Paket → *Overview*:

- URL und Loginname des Plesk-Panels (Web und Mail)
- Webserver-Hostname sowie IPv4- und IPv6-Adresse
- Mailserver-Hostname
- Document root der Domain

## Schritt 1 und 2 – DNS-Zone auf das Webhosting umstellen

Die Domain ist dem Paket abrechnungsseitig bereits zugeordnet und der
Plesk-Vhost existiert. Was fehlt, ist allein die DNS-Zone: sie steht noch
auf dem Preset *Domainparker*.

CCP → *Domains* → `aheadboard.com` → Reiter **CloudDNS** → unter *Zone
entries* im Feld **Select record-preset** den Eintrag des
Webhosting-Pakets wählen (nicht *Domainparker*) → **Apply record-preset** →
**Apply changes**.

Das ersetzt `@ A 46.38.243.234` durch die Records des Webhostings (A, AAAA,
www, MX, SPF). Dasselbe für `aheadboard.de`.

Rückgängig: dasselbe Feld, Preset *Domainparker*.

## Schritt 3 – Let's Encrypt ausstellen

> **Reihenfolge beachten.** Die `.htaccess` erzwingt HTTPS. Ohne Zertifikat
> landet jeder Besucher auf einem toten Port 443. Also Zertifikat **vor**
> dem ersten Deployment.

Plesk → *SSL/TLS-Zertifikate* → **Let's Encrypt** → ausstellen für:

- [x] `aheadboard.com`
- [x] `www.aheadboard.com`
- [x] `aheadboard.de`
- [x] `www.aheadboard.de`

Danach *Hosting-Einstellungen* → **Permanente SEO-safe 301-Weiterleitung von
HTTP zu HTTPS** aktivieren.

## Schritt 4 – Mailbox anlegen

`kontakt@aheadboard.com` ist der einzige Call-to-Action der Website und
empfängt derzeit nichts. Plesk → *E-Mail* → **E-Mail-Adresse erstellen** →
`kontakt`. Der MX-Record wird dabei automatisch gesetzt.

Prüfen: `dig +short aheadboard.com MX` muss einen Eintrag liefern. Danach
eine Testmail von einer externen Adresse senden.

## Schritt 5 – FTP-Benutzer für das Deployment

Einen **eigenen** FTP-Zugang nur für das Deployment anlegen, nicht den
Haupt-Account verwenden:

Plesk → *FTP-Zugang* → **FTP-Zugang hinzufügen**
- Name: z. B. `gh-deploy`
- Passwort: generieren, lang und zufällig
- Basisverzeichnis: der Document root der Domain (siehe CCP → Overview)

## Schritt 6 – GitHub Secrets setzen

Repo → *Settings* → *Secrets and variables* → *Actions* → **New repository secret**:

| Secret | Wert |
|---|---|
| `FTP_SERVER` | FTP-Hostname aus Plesk |
| `FTP_USERNAME` | der FTP-Benutzer aus Schritt 5 |
| `FTP_PASSWORD` | dessen Passwort |

Optional, falls der FTP-Benutzer direkt im Webverzeichnis landet (statt eine
Ebene darüber): unter *Variables* die Variable `FTP_SERVER_DIR` auf `./`
setzen. Standard ist `httpdocs/`.

## Schritt 7 – Deployment auslösen

Push auf `main`, oder in GitHub unter *Actions* → *Deploy to netcup* →
**Run workflow**.

Der Workflow prüft nach dem Upload selbst, ob

- Startseite, `/en/`, Impressum, Datenschutz, robots.txt und sitemap.xml mit 200 antworten,
- eine unbekannte URL mit 404 antwortet,
- die Security-Header gesetzt sind (Beweis, dass die `.htaccess` übernommen wurde),
- HTTP auf HTTPS umleitet.

Schlägt eine Prüfung fehl, wird der Job rot.

## Schritt 8 – Nach dem Livegang

- Plesk → *Logs* → **Log-Rotation auf 14 Tage** setzen. Die
  Datenschutzerklärung nennt diese Frist; die Einstellung muss dazu passen.
- [Google Search Console](https://search.google.com/search-console) und
  [Bing Webmaster Tools](https://www.bing.com/webmasters) einrichten,
  `sitemap.xml` einreichen.
- `sitemap.xml`: `lastmod` bei inhaltlichen Änderungen mitpflegen.

---

## Fehlersuche

**Endlos-Weiterleitung (`ERR_TOO_MANY_REDIRECTS`)**
Plesk stellt nginx als Reverse Proxy vor Apache, dabei ist `%{HTTPS}` in Apache
oft `off`. Die `.htaccess` prüft deshalb zusätzlich `X-Forwarded-Proto`. Tritt
die Schleife dennoch auf: in Plesk die eigene HTTP→HTTPS-Weiterleitung
deaktivieren (dann macht es nur die `.htaccess`), oder umgekehrt den
`HTTP -> HTTPS`-Block in der `.htaccess` auskommentieren.

**Seite weiß, aber Status 200**
Alle Inhalte starten per CSS mit `opacity:0` und werden per IntersectionObserver
eingeblendet. Wenn JavaScript blockiert ist, bleibt die Seite leer.

**`.htaccess` wird nicht übernommen**
Prüfen, ob die Datei tatsächlich hochgeladen wurde (FTP-Clients verstecken
Dateien mit Punkt am Anfang standardmäßig). Der Live-Check im Workflow deckt
das ab.
