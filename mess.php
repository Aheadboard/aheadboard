<?php
/*
 * Messpunkt der eigenen Reichweitenmessung.
 *
 * Die Seite laedt kein fremdes Skript und setzt nichts auf dem Geraet des
 * Besuchers ab: kein Cookie, kein localStorage, kein sessionStorage. Damit
 * findet kein Zugriff auf Endgeraeteinformationen statt, § 25 TDDDG greift
 * also nicht. Rechtsgrundlage der Verarbeitung ist Art. 6 Abs. 1 lit. f
 * DSGVO, der entsprechende Abschnitt steht in der Datenschutzerklaerung.
 *
 * Nicht gespeichert werden: IP-Adresse, vollstaendiger User-Agent,
 * vollstaendige Referrer-URL. Aus IP und User-Agent entsteht lediglich eine
 * Pruefsumme, die mit einem taeglich wechselnden Zufallswert gebildet wird.
 * Dieser Zufallswert wird nach zwei Tagen geloescht; danach laesst sich die
 * Pruefsumme keinem Geraet mehr zuordnen, auch nicht mit den Rohdaten.
 */

declare(strict_types=1);

const ABLAGE        = __DIR__ . '/mess-daten';
const MAX_NUTZLAST  = 1024;   // Bytes; groessere Meldungen werden verworfen
const AUFBEWAHRUNG  = 180;    // Tage, danach werden die Rohdaten geloescht

header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');

// Kein "never" als Rueckgabetyp: das kennt erst PHP 8.1, und welche Version
// der Server fuehrt, soll diese Datei nicht entscheiden.
function schluss(int $code)
{
    http_response_code($code);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    schluss(405);
}

// Do Not Track und Global Privacy Control werden auch serverseitig geachtet,
// falls das Skript im Browser umgangen wurde.
if (($_SERVER['HTTP_DNT'] ?? '') === '1' || ($_SERVER['HTTP_SEC_GPC'] ?? '') === '1') {
    schluss(204);
}

$roh = file_get_contents('php://input', false, null, 0, MAX_NUTZLAST + 1);
if ($roh === false || $roh === '' || strlen($roh) > MAX_NUTZLAST) {
    schluss(413);
}

$meldung = json_decode($roh, true);
if (!is_array($meldung)) {
    schluss(400);
}

/* ------------------------------------------------------------------ *
 * Besucher, die keinen Browser bedienen, zaehlen nicht mit.
 * Skripte fuehren in aller Regel kein JavaScript aus und erreichen diese
 * Datei deshalb gar nicht erst; die Liste faengt den Rest ab.
 * ------------------------------------------------------------------ */
$kennung = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
if ($kennung === '' || preg_match('~bot|crawl|spider|slurp|headless|monitor|preview|scrape|curl|wget|python|http-client~i', $kennung)) {
    schluss(204);
}

/* ------------------------------------------------------------------ *
 * Ablage vorbereiten und gegen Abruf sperren.
 * ------------------------------------------------------------------ */
if (!is_dir(ABLAGE)) {
    @mkdir(ABLAGE, 0750, true);
}
if (!is_dir(ABLAGE) || !is_writable(ABLAGE)) {
    schluss(500);
}
$sperre = ABLAGE . '/.htaccess';
if (!is_file($sperre)) {
    @file_put_contents($sperre, "Require all denied\n");
}

/* ------------------------------------------------------------------ *
 * Taeglich wechselnder Zufallswert.
 * ------------------------------------------------------------------ */
function tagesschluessel(string $tag): string
{
    $datei = ABLAGE . '/.schluessel-' . $tag;
    $wert  = @file_get_contents($datei);
    if (is_string($wert) && strlen($wert) === 64) {
        return $wert;
    }
    $wert = bin2hex(random_bytes(32));
    @file_put_contents($datei, $wert, LOCK_EX);
    @chmod($datei, 0600);
    return $wert;
}

/* ------------------------------------------------------------------ *
 * Werte uebernehmen, jeder einzeln begrenzt.
 * ------------------------------------------------------------------ */
function ganzzahl(array $q, string $feld, int $min, int $max): int
{
    $w = $q[$feld] ?? 0;
    if (!is_int($w) && !is_float($w)) {
        return $min;
    }
    return max($min, min($max, (int) $w));
}

function kurztext(array $q, string $feld, string $muster, int $laenge): string
{
    $w = $q[$feld] ?? '';
    if (!is_string($w)) {
        return '';
    }
    $w = substr(strtolower(trim($w)), 0, $laenge);
    return preg_match($muster, $w) === 1 ? $w : '';
}

$jetzt = new DateTimeImmutable('now', new DateTimeZone('Europe/Berlin'));
$tag   = $jetzt->format('Y-m-d');

$satz = [
    // Zeitpunkt nur auf die Stunde genau
    'tag'      => $tag,
    'stunde'   => (int) $jetzt->format('G'),
    // Zufallskennung des einzelnen Seitenaufrufs, nur im Arbeitsspeicher des
    // Browsers entstanden. Mehrere Meldungen desselben Aufrufs werden in der
    // Auswertung darueber zusammengefasst.
    'aufruf'   => kurztext($meldung, 'aufruf', '~^[a-z0-9]{8,16}$~', 16),
    'seite'    => kurztext($meldung, 'seite', '~^[a-z0-9/._-]{1,40}$~', 40),
    'sprache'  => kurztext($meldung, 'sprache', '~^[a-z-]{2,5}$~', 5),
    // Nur der Hostname der verweisenden Seite, nicht die vollstaendige Adresse
    'quelle'   => kurztext($meldung, 'quelle', '~^[a-z0-9.-]{1,60}$~', 60),
    'breite'   => kurztext($meldung, 'breite', '~^(klein|mittel|gross)$~', 6),
    'dauer'    => ganzzahl($meldung, 'dauer', 0, 3600),
    'tiefe'    => ganzzahl($meldung, 'tiefe', 0, 100),
    'kontakt'  => !empty($meldung['kontakt']) ? 1 : 0,
    'mail'     => !empty($meldung['mail']) ? 1 : 0,
];

if ($satz['aufruf'] === '' || $satz['seite'] === '') {
    schluss(400);
}

// Pruefsumme statt IP-Adresse
$satz['geraet'] = substr(hash(
    'sha256',
    tagesschluessel($tag) . ($_SERVER['REMOTE_ADDR'] ?? '') . $kennung
), 0, 16);

/* ------------------------------------------------------------------ *
 * Schreiben.
 * ------------------------------------------------------------------ */
$zeile = json_encode($satz, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
if ($zeile === false) {
    schluss(500);
}
@file_put_contents(ABLAGE . '/' . $tag . '.ndjson', $zeile . "\n", FILE_APPEND | LOCK_EX);

/* ------------------------------------------------------------------ *
 * Aufraeumen, im Mittel bei jedem fuenfzigsten Aufruf.
 * ------------------------------------------------------------------ */
if (random_int(1, 50) === 1) {
    $grenze     = $jetzt->modify('-' . AUFBEWAHRUNG . ' days')->format('Y-m-d');
    $schluessel = $jetzt->modify('-2 days')->format('Y-m-d');
    foreach ((array) @scandir(ABLAGE) as $name) {
        if (preg_match('~^(\d{4}-\d{2}-\d{2})\.ndjson$~', (string) $name, $t) && $t[1] < $grenze) {
            @unlink(ABLAGE . '/' . $name);
        }
        if (preg_match('~^\.schluessel-(\d{4}-\d{2}-\d{2})$~', (string) $name, $t) && $t[1] < $schluessel) {
            @unlink(ABLAGE . '/' . $name);
        }
    }
}

schluss(204);
