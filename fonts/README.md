# Schriften

Die Seite lädt ihre Schriften vom eigenen Server. Es geht dabei keine Anfrage
an Dritte, insbesondere nicht an Google Fonts. Die Datenschutzerklärung sagt
das so zu.

Alle Dateien sind variabel: eine Datei deckt alle verwendeten Strichstärken ab
und enthält zusätzlich die Achse für optische Größen (`opsz`). Browser werten
diese Achse von sich aus aus, weshalb dieselbe Schrift in der 11-Pixel-Auszeichnung
und in der 80-Pixel-Überschrift jeweils passend gezeichnet wird.

| Datei | Herkunft | Achsen | Größe |
|---|---|---|---|
| `inter-var.woff2` | Inter 4.001 | `wght` 300–700, `opsz` 14–32 | 53 KB |
| `aheadboard-serif-var.woff2` | Source Serif 4.005 Roman | `wght` 400–600, `opsz` 8–60 | 73 KB |
| `aheadboard-serif-var-italic.woff2` | Source Serif 4.005 Italic | `wght` 400, `opsz` 8–60 | 47 KB |

## Lizenz

Beide Familien stehen unter der SIL Open Font License 1.1. Die Lizenztexte
liegen hier als `OFL-Inter.txt` und `OFL-SourceSerif4.md` und sind zusätzlich
in den Schriftdateien selbst hinterlegt.

**Inter** trägt keinen geschützten Namen. Der Zuschnitt behält den Namen `Inter`.

**Source Serif 4** trägt den Reserved Font Name *Source*. Nach Abschnitt 2.6 der
OFL-FAQ gilt das Zuschneiden einer Webschrift als Änderung, und eine geänderte
Fassung darf den geschützten Namen nicht weiterführen. Die beiden Serifendateien
heißen deshalb intern **AheadBoard Serif**. An den Buchstabenformen ist nichts
geändert. Adobes Copyright-, Marken- und Lizenzangaben sind in den Dateien
unverändert erhalten; Namensfeld 10 verweist auf die Originalfassung.

## Neu erzeugen

Quellen:

```bash
curl -L -O https://raw.githubusercontent.com/rsms/inter/master/docs/font-files/InterVariable.woff2
curl -L -O https://raw.githubusercontent.com/adobe-fonts/source-serif/release/VAR/SourceSerif4Variable-Roman.ttf
curl -L -O https://raw.githubusercontent.com/adobe-fonts/source-serif/release/VAR/SourceSerif4Variable-Italic.ttf
```

Gewichtsachse auf das beschränken, was die Seite nutzt:

```bash
fonttools varLib.instancer -o v-inter.ttf InterVariable.woff2 wght=300:700
fonttools varLib.instancer -o v-r.ttf SourceSerif4Variable-Roman.ttf wght=400:600
fonttools varLib.instancer -o v-i.ttf SourceSerif4Variable-Italic.ttf wght=400:400
```

Die beiden Serifendateien vor dem Zuschnitt umbenennen (siehe oben): alle
Namensfelder außer 0, 7, 13 und 14 von `Source Serif 4` auf `AheadBoard Serif`
ändern.

Zuschnitt auf den benötigten Zeichenvorrat – Basis-Latein, Latin-1 für die
deutschen Umlaute und das Eszett, Satzzeichen, Pfeile, Euro:

```bash
pyftsubset v-inter.ttf --output-file=inter-var.woff2 --flavor=woff2 \
  --unicodes='U+0020-007E,U+00A0-00FF,U+2010-2014,U+2018-201E,U+2022,U+2026,U+2030,U+2039-203A,U+20AC,U+2122,U+2190-2193,U+2212' \
  --name-IDs='*' --name-legacy --no-hinting
```

Wird der Zeichenvorrat erweitert, etwa um osteuropäische Namen, gehört
`U+0100-017F` dazu. Das kostet pro Datei rund 10 KB.

## Zeichenvorrat gegenprüfen

Nach jeder Textänderung lohnt die Kontrolle, ob alle vorkommenden Zeichen in
den Schriften enthalten sind. Fehlt eines, fällt nur dieses eine Zeichen auf
eine Systemschrift zurück – das sieht man erst, wenn man es sucht. So wurde
der Rückwärtspfeil `←` der Rechtsseiten nachträglich aufgenommen.

```bash
python3 - <<'EOF'
import re, io
from fontTools.ttLib import TTFont
text = ''
for p in ['index.html','en/index.html','impressum.html','datenschutz.html','404.html']:
    s = io.open(p, encoding='utf-8').read()
    for muster in (r'<script.*?</script>', r'<style.*?</style>', r'<!--.*?-->'):
        s = re.sub(muster, ' ', s, flags=re.S)
    s = re.sub(r'<[^>]+>', ' ', s).replace('&shy;', '\u00ad').replace('&amp;', '&')
    text += re.sub(r'&[a-zA-Z]+;', ' ', s)
zeichen = {c for c in text if ord(c) > 31 and not c.isspace()}
for f in ['fonts/inter-var.woff2','fonts/aheadboard-serif-var.woff2','fonts/aheadboard-serif-var-italic.woff2']:
    cmap = set(TTFont(f).getBestCmap())
    fehlt = sorted(c for c in zeichen if ord(c) not in cmap)
    print(f, '->', fehlt or 'vollstaendig')
EOF
```

Inter kodiert das weiche Trennzeichen `U+00AD` schon im Original nicht; das
ist kein Verlust des Zuschnitts und ohne Folgen, weil die Trennstelle nur im
Serifen-Claim vorkommt.

## Wenn eine Schrift ausgetauscht wird

Die `@font-face`-Regeln stehen inline in allen fünf HTML-Dateien, damit keine
zusätzliche CSS-Anfrage entsteht. Eine Änderung muss deshalb in `index.html`,
`en/index.html`, `impressum.html`, `datenschutz.html` und `404.html`
nachgezogen werden. In `index.html` und `en/index.html` stehen zusätzlich die
`preload`-Angaben im `<head>`.
