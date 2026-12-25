<?php
/*
 * Auswertung der eigenen Reichweitenmessung.
 *
 * Diese Seite liest die Rohdaten aus ../mess-daten und zeigt sie an. Sie ist
 * nur mit Passwort erreichbar und nirgends verlinkt. Von der Indexierung nehmen
 * sie der X-Robots-Tag-Header und das robots-Meta-Element aus. robots.txt
 * nennt den Pfad bewusst nicht: ein Disallow dort wuerde Crawler daran
 * hindern, das noindex ueberhaupt zu lesen, und die Adresse zudem verraten.
 * Angezeigt werden nur Summen; einzelne Aufrufe, Pruefsummen oder Rohzeilen
 * gibt die Seite nicht aus.
 */

declare(strict_types=1);

const ABLAGE = __DIR__ . '/../mess-daten';

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');

/* ------------------------------------------------------------------ *
 * Zugang nur mit Passwort (HTTP Basic, ohne Cookie, Benutzername beliebig).
 * Die Pruefsumme des Passworts liegt in zugang.php. Diese Datei erzeugt der
 * Deploy aus dem GitHub-Secret AUSWERTUNG_PASSWORT, sie steht nicht im
 * Repository. Fehlt sie, bleibt die Seite gesperrt.
 * ------------------------------------------------------------------ */
$pruefsumme = is_file(__DIR__ . '/zugang.php') ? require __DIR__ . '/zugang.php' : null;
if (!is_string($pruefsumme) || $pruefsumme === '') {
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    exit("Der Zugang ist noch nicht eingerichtet.\n");
}
if (!password_verify(passwort_aus_anfrage(), $pruefsumme)) {
    http_response_code(401);
    header('WWW-Authenticate: Basic realm="AheadBoard Auswertung", charset="UTF-8"');
    header('Content-Type: text/plain; charset=utf-8');
    exit("Bitte mit Passwort anmelden.\n");
}

/* Je nach PHP-Anbindung kommt das Passwort fertig oder nur als Kopfzeile an. */
function passwort_aus_anfrage(): string
{
    if (isset($_SERVER['PHP_AUTH_PW'])) {
        return (string) $_SERVER['PHP_AUTH_PW'];
    }
    $kopf = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
    $paar = stripos($kopf, 'Basic ') === 0 ? base64_decode(substr($kopf, 6), true) : false;
    if ($paar === false || strpos($paar, ':') === false) {
        return '';
    }
    return (string) substr($paar, strpos($paar, ':') + 1);
}

/* ------------------------------------------------------------------ *
 * Einstellungen.
 * Trotz Passwort bleibt die Schwelle: Ein Eintrag erscheint in
 * den Tabellen nur, wenn ihn mindestens MINDEST verschiedene Besucher
 * erzeugt haben; seltenere landen gesammelt in einer Sammelzeile. So laesst
 * sich kein einzelner Besuch einer Quelle zuordnen, und wer Fantasiewerte an
 * mess.php schickt, muss das aus mehreren Anschluessen tun, bevor sie hier
 * stehen. Seiten werden nur aus einer festen Liste angezeigt.
 * ------------------------------------------------------------------ */
const MINDEST      = 3;
const FORMULAR_SEIT = '2026-12-23';   // seit diesem Tag zaehlt anfrage.php mit
const DOWNLOAD_SEIT = '2026-12-25';   // seit diesem Tag zaehlt onepager.php
const MAX_ZEILEN   = 200000;   // Obergrenze je Berechnung, schuetzt Speicher und Rechenzeit
const ZWISCHENZEIT = 300;      // Sekunden, die ein berechnetes Ergebnis wiederverwendet wird
const SEITEN       = [
    '/'              => 'Startseite, deutsch',
    '/index.html'    => 'Startseite, deutsch',
    '/en'            => 'Startseite, englisch',
    '/en/'           => 'Startseite, englisch',
    '/en/index.html' => 'Startseite, englisch',
];

/* ------------------------------------------------------------------ *
 * Zeitraum
 * ------------------------------------------------------------------ */
$tage  = (int) ($_GET['tage'] ?? 30);
$tage  = in_array($tage, [7, 30, 90, 180], true) ? $tage : 30;
$heute = new DateTimeImmutable('now', new DateTimeZone('Europe/Berlin'));
$ab    = $heute->modify('-' . ($tage - 1) . ' days')->format('Y-m-d');

/* ------------------------------------------------------------------ *
 * Berechnen, hoechstens alle ZWISCHENZEIT Sekunden je Zeitraum.
 * Das Ergebnis enthaelt nur Summen und liegt im gesperrten Datenverzeichnis.
 * ------------------------------------------------------------------ */
$ablage = ABLAGE . '/.auswertung-' . $tage . '.json';
$daten  = null;
if (is_file($ablage) && time() - (int) @filemtime($ablage) < ZWISCHENZEIT) {
    $daten = json_decode((string) @file_get_contents($ablage), true);
}
if (!is_array($daten) || ($daten['ab'] ?? '') !== $ab || !isset($daten['formular'], $daten['download'])) {
    $daten = berechne($ab);
    if (is_dir(ABLAGE) && is_writable(ABLAGE)) {
        $temp = $ablage . '.' . bin2hex(random_bytes(4));
        if (@file_put_contents($temp, json_encode($daten)) !== false) {
            @rename($temp, $ablage);
        } else {
            @unlink($temp);
        }
    }
}

/*
 * Ein Aufruf meldet sich mehrfach, damit die Verweildauer auch dann
 * ankommt, wenn der Browser spaeter keine Gelegenheit mehr dazu gibt.
 * Gueltig ist jeweils die letzte, hoechste Meldung.
 */
function berechne(string $ab): array
{
    $aufrufe = [];
    $zeilen  = 0;
    $formular = ['geoeffnet' => 0, 'gesendet' => 0, 'fehlgeschlagen' => 0];
    $oeffner  = [];
    $downloads = 0;
    $lader    = [];
    $dateien = (array) @glob(ABLAGE . '/*.ndjson');
    rsort($dateien);   // neueste zuerst, falls MAX_ZEILEN greift
    foreach ($dateien as $datei) {
        if (!preg_match('~(\d{4}-\d{2}-\d{2})\.ndjson$~', (string) $datei, $t) || $t[1] < $ab) {
            continue;
        }
        $strom = @fopen((string) $datei, 'r');
        if (!$strom) {
            continue;
        }
        while ($zeilen < MAX_ZEILEN && ($zeile = fgets($strom, 2048)) !== false) {
            $zeilen++;
            $s = json_decode($zeile, true);
            // Ereignisse aus dem Anfrageformular (anfrage.php)
            if (is_array($s) && is_string($s['formular'] ?? null) && isset($formular[$s['formular']])) {
                $formular[$s['formular']]++;
                if (isset($s['geraet'])) {
                    $oeffner[(string) $s['geraet']] = true;
                }
                continue;
            }
            // Abrufe des One-Pagers (onepager.php)
            if (is_array($s) && ($s['download'] ?? '') === 'onepager') {
                $downloads++;
                $lader[(string) ($s['geraet'] ?? '')] = true;
                continue;
            }
            if (!is_array($s) || !isset($s['aufruf'])) {
                continue;
            }
            $id = (string) $s['aufruf'];
            if (isset($aufrufe[$id])) {
                foreach (['dauer', 'tiefe', 'kontakt', 'mail'] as $feld) {
                    $s[$feld] = max((int) ($aufrufe[$id][$feld] ?? 0), (int) ($s[$feld] ?? 0));
                }
            }
            $aufrufe[$id] = $s;
        }
        fclose($strom);
    }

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

        $seite = SEITEN[(string) ($s['seite'] ?? '')] ?? '';
        $q     = ($s['quelle'] ?? '') !== '' ? (string) $s['quelle'] : '(direkt oder ohne Angabe)';
        $sp    = ($s['sprache'] ?? '') !== '' ? substr((string) $s['sprache'], 0, 2) : '?';
        $seiten[$seite][$geraet]  = ($seiten[$seite][$geraet] ?? 0) + 1;
        $quellen[$q][$geraet]     = ($quellen[$q][$geraet] ?? 0) + 1;
        $sprachen[$sp][$geraet]   = ($sprachen[$sp][$geraet] ?? 0) + 1;

        if ((int) ($s['dauer'] ?? 0) > 0) {
            $dauern[] = (int) $s['dauer'];
        }
        $mail    += (int) ($s['mail'] ?? 0);
        $kontakt += (int) ($s['kontakt'] ?? 0);
    }

    ksort($proTag);
    $verlauf = [];
    foreach ($proTag as $tag => $w) {
        $verlauf[$tag] = ['besucher' => count($w['geraete']), 'aufrufe' => $w['aufrufe']];
    }

    return [
        'ab'       => $ab,
        'gesamt'   => count($aufrufe),
        'besucher' => count($geraete),
        'median'   => median($dauern),
        'kontakt'  => $kontakt,
        'mail'     => $mail,
        'formular' => $formular + ['besucher' => count($oeffner)],
        'download' => ['abrufe' => $downloads, 'besucher' => count($lader)],
        'verlauf'  => $verlauf,
        'quellen'  => verdichte($quellen, 'übrige Quellen, je unter ' . MINDEST . ' Besucher'),
        'sprachen' => verdichte($sprachen, 'übrige Sprachen, je unter ' . MINDEST . ' Besucher'),
        'seiten'   => verdichte($seiten, 'andere Adressen oder je unter ' . MINDEST . ' Besucher'),
    ];
}

/*
 * Macht aus [Eintrag => [Pruefsumme => Aufrufe]] eine Liste aus Eintrag,
 * Besuchern und Aufrufen. Eintraege mit weniger als MINDEST Besuchern und der
 * leere Eintrag (unbekannte Seite) gehen in die Sammelzeile.
 */
function verdichte(array $roh, string $sammel): array
{
    $liste = [];
    $rest  = ['name' => $sammel, 'besucher' => [], 'aufrufe' => 0];
    foreach ($roh as $name => $jeGeraet) {
        $name = (string) $name;
        if ($name !== '' && count($jeGeraet) >= MINDEST) {
            $liste[] = ['name' => $name, 'besucher' => count($jeGeraet), 'aufrufe' => array_sum($jeGeraet)];
            continue;
        }
        $rest['besucher'] += $jeGeraet;
        $rest['aufrufe']  += array_sum($jeGeraet);
    }
    usort($liste, static fn($a, $b) => $b['besucher'] <=> $a['besucher'] ?: $b['aufrufe'] <=> $a['aufrufe']);
    if ($rest['aufrufe'] > 0) {
        $rest['besucher'] = count($rest['besucher']);
        $liste[] = $rest;
    }
    return $liste;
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

$gesamt = (int) $daten['gesamt'];
$formular = $daten['formular'];
$download = $daten['download'];
$spitze = max(1, ...array_map(static fn($t) => (int) $t['aufrufe'], array_values($daten['verlauf'] ?: [['aufrufe' => 1]])));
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

<?php if ($gesamt === 0 && array_sum($formular) === 0 && (int) $download['abrufe'] === 0): ?>
<p class="leer">Für diesen Zeitraum liegen noch keine Daten vor.</p>
<?php else: ?>

<div class="karten">
  <div class="karte"><b><?= (int) $daten['besucher'] ?></b><span>Besucher</span></div>
  <div class="karte"><b><?= $gesamt ?></b><span>Seitenaufrufe</span></div>
  <div class="karte"><b><?= h(dauer((int) $daten['median'])) ?></b><span>Verweildauer, Median</span></div>
  <div class="karte"><b><?= (int) $daten['kontakt'] ?></b><span>bis zum Kontakt gelesen</span></div>
  <div class="karte"><b><?= (int) $daten['mail'] ?></b><span>Klicks auf die Mail-Adresse</span></div>
</div>
<p class="hinweis">Besucher werden je Tag gezählt. Wer an zwei Tagen kommt, zählt zweimal –
die Messung legt bewusst nichts auf dem Gerät ab, mit dem sich das unterscheiden ließe.</p>

<h2>One-Pager</h2>
<div class="karten">
  <div class="karte"><b><?= (int) $download['abrufe'] ?></b><span>Downloads</span></div>
  <div class="karte"><b><?= (int) $download['besucher'] ?></b><span>Besucher mit Download</span></div>
</div>
<p class="hinweis">Gezählt wird jeder Abruf des PDF, auch über einen weitergeleiteten Direktlink und
auch eigene Test-Abrufe. Besucher werden je Tag gezählt. Wer „Do Not Track“ oder „Global Privacy
Control“ sendet, fehlt.<?php if ($ab < DOWNLOAD_SEIT): ?> Gezählt wird erst seit dem
<?= h(date('d.m.Y', (int) strtotime(DOWNLOAD_SEIT))) ?>.<?php endif; ?></p>

<h2>Anfrageformular</h2>
<div class="karten">
  <div class="karte"><b><?= (int) $formular['besucher'] ?></b><span>Besucher am Formular</span></div>
  <div class="karte"><b><?= (int) $formular['geoeffnet'] ?></b><span>Formular geöffnet</span></div>
  <div class="karte"><b><?= (int) $formular['gesendet'] ?></b><span>Anfragen gesendet</span></div>
<?php if ((int) $formular['fehlgeschlagen'] > 0): ?>
  <div class="karte"><b><?= (int) $formular['fehlgeschlagen'] ?></b><span>Versand fehlgeschlagen</span></div>
<?php endif; ?>
</div>
<p class="hinweis">Gezählt wird nur das Ereignis, nicht der Inhalt. Deutsche und englische Fassung
zusammen. Wer „Do Not Track“ oder „Global Privacy Control“ sendet, fehlt hier – maßgeblich für
Anfragen ist das Postfach.<?php if ($ab < FORMULAR_SEIT): ?> Das Formular wird erst seit dem
<?= h(date('d.m.Y', (int) strtotime(FORMULAR_SEIT))) ?> mitgezählt.<?php endif; ?></p>

<h2>Verlauf</h2>
<table>
<tr><th>Tag</th><th class="z">Besucher</th><th class="z">Aufrufe</th><th style="width:38%"></th></tr>
<?php foreach (array_reverse($daten['verlauf'], true) as $tag => $w): ?>
<tr>
  <td><?= h((string) $tag) ?></td>
  <td class="z"><?= (int) $w['besucher'] ?></td>
  <td class="z"><?= (int) $w['aufrufe'] ?></td>
  <td style="padding-left:14px"><i class="balken" style="width:<?= (int) round($w['aufrufe'] / $spitze * 100) ?>%"></i></td>
</tr>
<?php endforeach; ?>
</table>

<h2>Quellen</h2>
<table>
<tr><th>Verweisende Seite</th><th class="z">Besucher</th><th class="z">Aufrufe</th></tr>
<?php foreach ($daten['quellen'] as $z): ?>
<tr><td><?= h((string) $z['name']) ?></td><td class="z"><?= (int) $z['besucher'] ?></td><td class="z"><?= (int) $z['aufrufe'] ?></td></tr>
<?php endforeach; ?>
</table>
<p class="hinweis">Aufrufe aus der LinkedIn-App, aus E-Mail-Programmen und von Seiten mit strenger
Referrer-Richtlinie erscheinen als „direkt oder ohne Angabe“. Die Zahl ist also nicht gleichbedeutend
mit „hat die Adresse selbst eingetippt“.</p>

<h2>Sprache und Seite</h2>
<table>
<tr><th>Browsersprache</th><th class="z">Besucher</th><th class="z">Aufrufe</th></tr>
<?php foreach ($daten['sprachen'] as $z): ?>
<tr><td><?= h((string) $z['name']) ?></td><td class="z"><?= (int) $z['besucher'] ?></td><td class="z"><?= (int) $z['aufrufe'] ?></td></tr>
<?php endforeach; ?>
</table>
<table style="margin-top:22px">
<tr><th>Aufgerufene Seite</th><th class="z">Besucher</th><th class="z">Aufrufe</th></tr>
<?php foreach ($daten['seiten'] as $z): ?>
<tr><td><?= h((string) $z['name']) ?></td><td class="z"><?= (int) $z['besucher'] ?></td><td class="z"><?= (int) $z['aufrufe'] ?></td></tr>
<?php endforeach; ?>
</table>

<?php endif; ?>

<h2>Was hier nicht steht</h2>
<p class="hinweis">Weder IP-Adresse noch vollständige Browserkennung oder vollständige Herkunftsadresse
werden gespeichert. Die Rohdaten werden nach 180 Tagen gelöscht. Einträge, die weniger als
<?= MINDEST ?> Besucher erzeugt haben, erscheinen nur gesammelt, die Zahlen sind bis zu
<?= intdiv(ZWISCHENZEIT, 60) ?> Minuten alt. Wer im Browser „Do Not Track“
oder „Global Privacy Control“ gesetzt hat, wird gar nicht erst gezählt.</p>

</div></body>
</html>
