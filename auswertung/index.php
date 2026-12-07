<?php
/*
 * Auswertung der eigenen Reichweitenmessung.
 *
 * Diese Seite liest die Rohdaten aus ../mess-daten und zeigt sie an. Sie
 * laesst sich nur mit Passwort aufrufen und weigert sich zu arbeiten,
 * solange keines gesetzt ist: ein Verzeichnisschutz wird in Plesk unter
 * "Passwortgeschuetzte Verzeichnisse" fuer /auswertung eingerichtet. Der
 * Pfad zur Passwortdatei steht bewusst nicht in diesem oeffentlichen
 * Repository, deshalb uebernimmt Plesk diesen Teil.
 */

declare(strict_types=1);

const ABLAGE = __DIR__ . '/../mess-daten';

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');

$angemeldet = !empty($_SERVER['PHP_AUTH_USER']) || !empty($_SERVER['REMOTE_USER']) || !empty($_SERVER['REDIRECT_REMOTE_USER']);
if (!$angemeldet) {
    http_response_code(403);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><meta charset="utf-8"><title>Nicht freigegeben</title>'
       . '<body style="font:16px/1.6 system-ui;max-width:40em;margin:12vh auto;padding:0 1.5em;color:#0B1F33">'
       . '<h1 style="font-size:1.4em">Diese Auswertung ist nicht geschützt</h1>'
       . '<p>Sie zeigt erst Daten, wenn das Verzeichnis <code>/auswertung</code> ein Passwort hat. '
       . 'In Plesk: Domain auswählen, <em>Passwortgeschützte Verzeichnisse</em>, Verzeichnis <code>/auswertung</code> '
       . 'anlegen und einen Benutzer dafür vergeben.</p>'
       . '<p>Bis dahin bleibt diese Seite leer – damit die Zahlen nicht versehentlich öffentlich stehen.</p>';
    exit;
}

/* ------------------------------------------------------------------ *
 * Zeitraum
 * ------------------------------------------------------------------ */
$tage  = (int) ($_GET['tage'] ?? 30);
$tage  = in_array($tage, [7, 30, 90, 180], true) ? $tage : 30;
$heute = new DateTimeImmutable('now', new DateTimeZone('Europe/Berlin'));
$ab    = $heute->modify('-' . ($tage - 1) . ' days')->format('Y-m-d');

/* ------------------------------------------------------------------ *
 * Einlesen und je Seitenaufruf zusammenfassen.
 * Ein Aufruf meldet sich mehrfach, damit die Verweildauer auch dann
 * ankommt, wenn der Browser spaeter keine Gelegenheit mehr dazu gibt.
 * Gueltig ist jeweils die letzte, hoechste Meldung.
 * ------------------------------------------------------------------ */
$aufrufe = [];
foreach ((array) @glob(ABLAGE . '/*.ndjson') as $datei) {
    if (!preg_match('~(\d{4}-\d{2}-\d{2})\.ndjson$~', (string) $datei, $t) || $t[1] < $ab) {
        continue;
    }
    $strom = @fopen((string) $datei, 'r');
    if (!$strom) {
        continue;
    }
    while (($zeile = fgets($strom)) !== false) {
        $s = json_decode($zeile, true);
        if (!is_array($s) || !isset($s['aufruf'])) {
            continue;
        }
        $id = $s['aufruf'];
        if (!isset($aufrufe[$id])) {
            $aufrufe[$id] = $s;
            continue;
        }
        $a = $aufrufe[$id];
        foreach (['dauer', 'tiefe', 'kontakt', 'mail'] as $feld) {
            $s[$feld] = max((int) ($a[$feld] ?? 0), (int) ($s[$feld] ?? 0));
        }
        $aufrufe[$id] = $s;
    }
    fclose($strom);
}

/* ------------------------------------------------------------------ *
 * Kennzahlen
 * ------------------------------------------------------------------ */
$proTag = $geraete = $quellen = $sprachen = $seiten = [];
$dauern = [];
$mail   = $kontakt = 0;

foreach ($aufrufe as $s) {
    $tag    = (string) ($s['tag'] ?? '');
    $geraet = (string) ($s['geraet'] ?? '');
    if ($tag === '' || $geraet === '') {
        continue;
    }
    $proTag[$tag]['aufrufe'] = ($proTag[$tag]['aufrufe'] ?? 0) + 1;
    $proTag[$tag]['geraete'][$geraet] = true;
    $geraete[$geraet] = true;

    $seite = (string) ($s['seite'] ?? '?');
    $seiten[$seite] = ($seiten[$seite] ?? 0) + 1;

    $q = ($s['quelle'] ?? '') !== '' ? (string) $s['quelle'] : '(direkt oder ohne Angabe)';
    $quellen[$q] = ($quellen[$q] ?? 0) + 1;

    $sp = ($s['sprache'] ?? '') !== '' ? substr((string) $s['sprache'], 0, 2) : '?';
    $sprachen[$sp] = ($sprachen[$sp] ?? 0) + 1;

    if ((int) ($s['dauer'] ?? 0) > 0) {
        $dauern[] = (int) $s['dauer'];
    }
    $mail    += (int) ($s['mail'] ?? 0);
    $kontakt += (int) ($s['kontakt'] ?? 0);
}

function median(array $werte): int
{
    if ($werte === []) {
        return 0;
    }
    sort($werte);
    $n = count($werte);
    return (int) round($n % 2 ? $werte[intdiv($n, 2)] : ($werte[$n / 2 - 1] + $werte[$n / 2]) / 2);
}

function dauer(int $sekunden): string
{
    if ($sekunden < 60) {
        return $sekunden . ' s';
    }
    return intdiv($sekunden, 60) . ':' . str_pad((string) ($sekunden % 60), 2, '0', STR_PAD_LEFT) . ' min';
}

function h(string $t): string
{
    return htmlspecialchars($t, ENT_QUOTES, 'UTF-8');
}

arsort($quellen);
arsort($seiten);
ksort($proTag);
$gesamt    = count($aufrufe);
$besucher  = count($geraete);
$spitze    = max(1, max(array_map(static fn($t) => $t['aufrufe'], $proTag ?: [['aufrufe' => 1]])));
?>
<!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Auswertung · AheadBoard</title>
<meta name="robots" content="noindex, nofollow">
<style>
@font-face{font-family:Inter;src:url(/fonts/inter-var.woff2) format("woff2");font-weight:300 700;font-style:normal;font-display:swap}
@font-face{font-family:"AheadBoard Serif";src:url(/fonts/aheadboard-serif-var.woff2) format("woff2");font-weight:400 600;font-style:normal;font-display:swap}
:root{--navy:#0B1F33;--ivory:#F5F2EC;--brass:#B08D57;--brass-d:#836433;--slate:#5B6670;--line:rgba(11,31,51,.12)}
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:Inter,system-ui,sans-serif;background:var(--ivory);color:var(--navy);font-size:16px;line-height:1.6;-webkit-font-smoothing:antialiased}
.wrap{max-width:900px;margin:0 auto;padding:48px 24px 90px}
h1{font-family:"AheadBoard Serif",Georgia,serif;font-weight:600;font-size:clamp(28px,4vw,40px);line-height:1.15;margin-bottom:6px}
h2{font-family:"AheadBoard Serif",Georgia,serif;font-weight:600;font-size:21px;margin:42px 0 14px;padding-top:24px;border-top:1px solid var(--line)}
.zeitraum{font-size:14px;color:var(--slate);margin-bottom:26px}
.zeitraum a{color:var(--slate);text-decoration:none;margin-right:14px;border-bottom:1px solid transparent}
.zeitraum a:hover{color:var(--brass-d)}
.zeitraum a.an{color:var(--navy);font-weight:600;border-bottom-color:var(--brass)}
.karten{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:14px;margin-top:8px}
.karte{background:#fff;border:1px solid var(--line);border-radius:3px;padding:16px 18px;min-width:0}
.karte b{display:block;font-family:"AheadBoard Serif",Georgia,serif;font-size:30px;font-weight:600;line-height:1.1}
.karte span{display:block;font-size:12px;letter-spacing:.09em;text-transform:uppercase;color:var(--slate);margin-top:6px}
table{width:100%;border-collapse:collapse;font-variant-numeric:tabular-nums}
th,td{text-align:left;padding:7px 10px 7px 0;border-bottom:1px solid var(--line);font-size:15px}
th{font-size:12px;letter-spacing:.09em;text-transform:uppercase;color:var(--slate);font-weight:600}
td.z,th.z{text-align:right;padding-right:0}
.balken{display:block;height:4px;background:var(--brass);border-radius:2px;min-width:2px}
.hinweis{font-size:14px;color:var(--slate);margin-top:14px;max-width:62ch}
.leer{font-size:15px;color:var(--slate);padding:18px 0}
</style>
</head>
<body><div class="wrap">

<h1>Auswertung</h1>
<p class="zeitraum">
<?php foreach ([7 => '7 Tage', 30 => '30 Tage', 90 => '90 Tage', 180 => '180 Tage'] as $n => $wort): ?>
<a href="?tage=<?= $n ?>"<?= $n === $tage ? ' class="an"' : '' ?>><?= $wort ?></a>
<?php endforeach; ?>
&nbsp;·&nbsp; ab <?= h($ab) ?>
</p>

<?php if ($gesamt === 0): ?>
<p class="leer">Für diesen Zeitraum liegen noch keine Daten vor.</p>
<?php else: ?>

<div class="karten">
  <div class="karte"><b><?= $besucher ?></b><span>Besucher</span></div>
  <div class="karte"><b><?= $gesamt ?></b><span>Seitenaufrufe</span></div>
  <div class="karte"><b><?= h(dauer(median($dauern))) ?></b><span>Verweildauer, Median</span></div>
  <div class="karte"><b><?= $kontakt ?></b><span>bis zum Kontakt gelesen</span></div>
  <div class="karte"><b><?= $mail ?></b><span>Klicks auf die Mail-Adresse</span></div>
</div>
<p class="hinweis">Besucher werden je Tag gezählt. Wer an zwei Tagen kommt, zählt zweimal –
die Messung legt bewusst nichts auf dem Gerät ab, mit dem sich das unterscheiden ließe.</p>

<h2>Verlauf</h2>
<table>
<tr><th>Tag</th><th class="z">Besucher</th><th class="z">Aufrufe</th><th style="width:38%"></th></tr>
<?php foreach (array_reverse($proTag, true) as $tag => $w): ?>
<tr>
  <td><?= h($tag) ?></td>
  <td class="z"><?= count($w['geraete']) ?></td>
  <td class="z"><?= $w['aufrufe'] ?></td>
  <td style="padding-left:14px"><i class="balken" style="width:<?= (int) round($w['aufrufe'] / $spitze * 100) ?>%"></i></td>
</tr>
<?php endforeach; ?>
</table>

<h2>Quellen</h2>
<table>
<tr><th>Verweisende Seite</th><th class="z">Aufrufe</th></tr>
<?php foreach (array_slice($quellen, 0, 15, true) as $q => $n): ?>
<tr><td><?= h((string) $q) ?></td><td class="z"><?= $n ?></td></tr>
<?php endforeach; ?>
</table>
<p class="hinweis">Aufrufe aus der LinkedIn-App, aus E-Mail-Programmen und von Seiten mit strenger
Referrer-Richtlinie erscheinen als „direkt oder ohne Angabe“. Die Zahl ist also nicht gleichbedeutend
mit „hat die Adresse selbst eingetippt“.</p>

<h2>Sprache und Seite</h2>
<table>
<tr><th>Browsersprache</th><th class="z">Aufrufe</th></tr>
<?php foreach ($sprachen as $sp => $n): ?>
<tr><td><?= h((string) $sp) ?></td><td class="z"><?= $n ?></td></tr>
<?php endforeach; ?>
</table>
<table style="margin-top:22px">
<tr><th>Aufgerufene Seite</th><th class="z">Aufrufe</th></tr>
<?php foreach ($seiten as $seite => $n): ?>
<tr><td><?= h((string) $seite) ?></td><td class="z"><?= $n ?></td></tr>
<?php endforeach; ?>
</table>

<?php endif; ?>

<h2>Was hier nicht steht</h2>
<p class="hinweis">Weder IP-Adresse noch vollständige Browserkennung oder vollständige Herkunftsadresse
werden gespeichert. Die Rohdaten werden nach 180 Tagen gelöscht. Wer im Browser „Do Not Track“
oder „Global Privacy Control“ gesetzt hat, wird gar nicht erst gezählt.</p>

</div></body>
</html>
