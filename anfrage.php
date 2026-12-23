<?php
/*
 * Gespraechsanfrage (DE: /anfrage.php, EN: /anfrage.php?lang=en)
 *
 * Bewusst ohne JavaScript, Cookies, Captcha und Drittanbieter: ein normales
 * HTML-Formular, das auf diesem Server geprueft und per E-Mail zugestellt
 * wird. Die Anfrage selbst wird auf dem Webserver nicht gespeichert.
 *
 * Fuer die Auswertung wird nur gezaehlt, dass das Formular geoeffnet, eine
 * Anfrage gesendet oder der Versand fehlgeschlagen ist - ohne Eingaben.
 *
 * Wer Felder, Spam-Schutz oder Speicherdauer aendert, muss Ziffer 6 der
 * Datenschutzerklaerung nachziehen, bei der Zaehlung Ziffer 5.
 */

declare(strict_types=1);

const EMPFAENGER    = 'kontakt@aheadboard.com';
const ABSENDER      = 'kontakt@aheadboard.com'; // muss ein Postfach der eigenen Domain sein (SPF)
const ABLAGE        = __DIR__ . '/anfrage-daten';
const MESS_ABLAGE   = __DIR__ . '/mess-daten'; // dieselbe Ablage wie mess.php
const JE_STUNDE     = 5;   // Anfragen je Anschluss und Stunde
const JE_TAG_GESAMT = 100; // Anfragen insgesamt je Tag
const FELDER        = ['name' => 100, 'email' => 200, 'firma' => 150, 'anliegen' => 3000, 'zeiten' => 200];
const PFLICHT       = ['name', 'email', 'anliegen'];

$lang = (($_GET['lang'] ?? '') === 'en') ? 'en' : 'de';

$T = [
    'de' => [
        'titel' => 'Gespräch anfragen', 'eyebrow' => 'Vertraulich', 'zurueck' => 'Zur Startseite', 'start' => './',
        'skip' => 'Zum Inhalt springen', 'markeLabel' => 'AheadBoard – zur Startseite',
        'intro' => 'Schildern Sie mir kurz Ihr Anliegen. Ich melde mich persönlich und schlage einen Termin vor.',
        'hinweis' => 'Alle Felder ohne den Zusatz „optional“ sind Pflichtfelder.', 'optional' => 'optional',
        'name' => 'Name', 'email' => 'E-Mail-Adresse', 'firma' => 'Unternehmen', 'anliegen' => 'Ihr Anliegen', 'zeiten' => 'Wunschzeiten',
        'anliegenHilfe' => 'Höchstens 3.000 Zeichen.',
        'zeitenHilfe' => 'Zum Beispiel: dienstags ab 18 Uhr oder in der zweiten Januarwoche.',
        'leer' => 'Dieses Feld bitte leer lassen', 'senden' => 'Anfrage senden',
        'datenschutz' => 'Ihre Angaben verwende ich nur, um Ihre Anfrage zu beantworten. Näheres in der <a href="datenschutz.html">Datenschutzerklärung</a>.',
        'mailweg' => 'Lieber per E-Mail?', 'fehlerTitel' => 'Die Anfrage wurde noch nicht gesendet', 'fehlerPraefix' => 'Fehler',
        'f_name' => 'Bitte geben Sie Ihren Namen ein.', 'f_email' => 'Bitte geben Sie eine gültige E-Mail-Adresse ein, zum Beispiel name@unternehmen.de.',
        'f_anliegen' => 'Bitte beschreiben Sie kurz Ihr Anliegen.', 'f_lang' => 'Bitte kürzen Sie das Feld „%s“ auf höchstens %d Zeichen.',
        'f_limit' => 'Im Moment sind keine weiteren Anfragen über das Formular möglich. Bitte versuchen Sie es später erneut oder schreiben Sie mir per E-Mail.',
        'f_versand' => 'Die Anfrage konnte technisch nicht versendet werden. Bitte schreiben Sie mir per E-Mail.',
        'okTitel' => 'Vielen Dank, Ihre Anfrage ist gesendet', 'okText' => 'Ich melde mich persönlich bei Ihnen. Sie erhalten keine automatische Bestätigungsmail.',
        'impressum' => 'Impressum', 'ds' => 'Datenschutz',
    ],
    'en' => [
        'titel' => 'Request a conversation', 'eyebrow' => 'Confidential', 'zurueck' => 'Back to home page', 'start' => 'en/',
        'skip' => 'Skip to content', 'markeLabel' => 'AheadBoard – home page',
        'intro' => 'Briefly describe your request. I will respond personally and suggest a time.',
        'hinweis' => 'All fields not marked “optional” are required.', 'optional' => 'optional',
        'name' => 'Name', 'email' => 'E-mail address', 'firma' => 'Company', 'anliegen' => 'Your request', 'zeiten' => 'Preferred times',
        'anliegenHilfe' => 'Up to 3,000 characters.',
        'zeitenHilfe' => 'For example: Tuesdays after 6 pm (German time) or in the second week of January.',
        'leer' => 'Please leave this field empty', 'senden' => 'Send request',
        'datenschutz' => 'I use your details only to answer your request. See the <a href="datenschutz.html" hreflang="de">privacy policy (German)</a>.',
        'mailweg' => 'Prefer e-mail?', 'fehlerTitel' => 'Your request has not been sent yet', 'fehlerPraefix' => 'Error',
        'f_name' => 'Please enter your name.', 'f_email' => 'Please enter a valid e-mail address, for example name@company.com.',
        'f_anliegen' => 'Please describe your request briefly.', 'f_lang' => 'Please shorten the field “%s” to no more than %d characters.',
        'f_limit' => 'No further requests can be sent through the form at the moment. Please try again later or send me an e-mail.',
        'f_versand' => 'For technical reasons your request could not be sent. Please send me an e-mail.',
        'okTitel' => 'Thank you, your request has been sent', 'okText' => 'I will get back to you personally. You will not receive an automatic confirmation e-mail.',
        'impressum' => 'Legal notice', 'ds' => 'Privacy policy',
    ],
][$lang];

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: ' . (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' ? 'no-store' : 'no-cache, private'));
header('X-Robots-Tag: noindex');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; font-src 'self'; img-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'self'");

function h(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function zeichen(string $s): int
{
    return (int) preg_match_all('/./su', $s);
}

/* Liest ein Feld als bereinigten Text. Einzeilige Felder verlieren jeden
 * Zeilenumbruch, damit nichts in Mail-Kopfzeilen geschmuggelt werden kann. */
function eingabe(string $feld): string
{
    $w = $_POST[$feld] ?? '';
    if (!is_string($w) || preg_match('//u', $w) !== 1) {
        return '';
    }
    $w = str_replace(["\r\n", "\r"], "\n", $w);
    $w = (string) preg_replace('/[^\P{Cc}\n\t]/u', '', $w);
    if ($feld !== 'anliegen') {
        $w = (string) preg_replace('/[\n\t\x{2028}\x{2029}]+/u', ' ', $w);
    }
    return trim($w);
}

/*
 * Missbrauchsbremse. Gespeichert werden nur eine Pruefsumme aus IP-Adresse und
 * taeglich neuem Zufallswert sowie der Zeitpunkt. Die Datei endet auf .php und
 * beginnt mit exit, ist also auch ohne .htaccess nicht auslesbar.
 * $zaehlen = false raeumt nur auf. Ist die Ablage nicht beschreibbar, wird die
 * Anfrage trotzdem zugestellt: eine verlorene Anfrage waere schlimmer.
 */
function bremse(bool $zaehlen): bool
{
    if (!is_dir(ABLAGE)) {
        if (!$zaehlen || !@mkdir(ABLAGE, 0750, true)) {
            return true;
        }
        @file_put_contents(ABLAGE . '/.htaccess', "Require all denied\n");
    }
    $f = @fopen(ABLAGE . '/bremse.php', 'c+');
    if ($f === false || !flock($f, LOCK_EX)) {
        return true;
    }
    $kopf  = "<?php http_response_code(404); exit; ?>\n";
    $stand = json_decode((string) substr((string) stream_get_contents($f), strlen($kopf)), true);
    $heute = gmdate('Y-m-d');
    if (!is_array($stand) || ($stand['tag'] ?? '') !== $heute) {
        $stand = ['tag' => $heute, 'salz' => bin2hex(random_bytes(32)), 'gesamt' => 0, 'liste' => []];
    }
    $jetzt = time();
    $stand['liste'] = array_values(array_filter($stand['liste'], function ($e) use ($jetzt) {
        return $e[1] > $jetzt - 3600;
    }));

    $erlaubt = true;
    if ($zaehlen) {
        $wer    = substr(hash('sha256', $stand['salz'] . ($_SERVER['REMOTE_ADDR'] ?? '')), 0, 16);
        $eigene = count(array_filter($stand['liste'], function ($e) use ($wer) {
            return $e[0] === $wer;
        }));
        $erlaubt = $eigene < JE_STUNDE && $stand['gesamt'] < JE_TAG_GESAMT;
        if ($erlaubt) {
            $stand['liste'][] = [$wer, $jetzt];
            $stand['gesamt']++;
        }
    }
    ftruncate($f, 0);
    rewind($f);
    fwrite($f, $kopf . json_encode($stand));
    fclose($f);
    return $erlaubt;
}

/*
 * Liefert die Adresse in der Form, die in eine Mail-Kopfzeile darf (Umlaut-
 * Domains als Punycode), null bei ungueltiger Eingabe und '' wenn sie sich
 * auf diesem Server nicht umwandeln laesst.
 */
function antwortadresse(string $email): ?string
{
    if (preg_match('/^([^@\s,;:<>"()]+)@([^@\s,;:<>"()]+\.[^@\s,;:<>"()]{2,})$/u', $email, $t) !== 1) {
        return null;
    }
    $domain = $t[2];
    if (preg_match('/[^\x20-\x7E]/', $t[1]) === 1) {
        return '';
    }
    if (preg_match('/[^\x20-\x7E]/', $domain) === 1) {
        if (!function_exists('idn_to_ascii')) {
            return '';
        }
        $domain = (string) idn_to_ascii($domain, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
    }
    $adresse = $t[1] . '@' . $domain;
    return filter_var($adresse, FILTER_VALIDATE_EMAIL) !== false ? $adresse : null;
}

function zustellen(array $w, string $lang): bool
{
    $antwort = (string) antwortadresse($w['email']);
    $text = "Gesprächsanfrage über aheadboard.com\n\n"
        . 'Name:         ' . $w['name'] . "\n"
        . 'E-Mail:       ' . $w['email'] . "\n"
        . 'Unternehmen:  ' . ($w['firma'] !== '' ? $w['firma'] : '–') . "\n"
        . 'Wunschzeiten: ' . ($w['zeiten'] !== '' ? $w['zeiten'] : '–') . "\n"
        . 'Sprache:      ' . strtoupper($lang) . "\n\n"
        . "Anliegen:\n" . $w['anliegen'] . "\n";
    if ($antwort === '') {
        $text = "ACHTUNG: Bitte nicht auf 'Antworten' klicken, sondern die Adresse unten von Hand übernehmen.\n\n" . $text;
    }

    $kopf = [
        'From'                      => 'AheadBoard Website <' . ABSENDER . '>',
        'MIME-Version'              => '1.0',
        'Content-Type'              => 'text/plain; charset=UTF-8',
        'Content-Transfer-Encoding' => 'quoted-printable',
    ];
    // "Antworten" im Mailprogramm geht direkt an die anfragende Person.
    if ($antwort !== '') {
        $kopf['Reply-To'] = $antwort;
    }
    $betreff = '=?UTF-8?B?' . base64_encode('Gesprächsanfrage über aheadboard.com') . '?=';

    $inhalt = quoted_printable_encode(str_replace("\n", "\r\n", $text));
    $ok = @mail(EMPFAENGER, $betreff, $inhalt, $kopf, '-f' . ABSENDER);
    if (!$ok) {
        error_log('anfrage.php: mail() ist fehlgeschlagen');
    }
    return $ok;
}

/*
 * Zaehlt ein Formular-Ereignis fuer /auswertung/. Geschrieben werden nur Tag,
 * Ereignis und Sprachfassung; beim Oeffnen zusaetzlich dieselbe taeglich
 * wechselnde Pruefsumme wie in mess.php, damit Neuladen keinen neuen Besucher
 * ergibt. Eingaben aus dem Formular kommen hier nicht an. Ein Fehler beim
 * Zaehlen darf das Formular nie stoeren.
 */
function zaehle(string $ereignis, string $lang): void
{
    if (($_SERVER['HTTP_DNT'] ?? '') === '1' || ($_SERVER['HTTP_SEC_GPC'] ?? '') === '1') {
        return;
    }
    $kennung = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
    if ($kennung === '' || preg_match('~bot|crawl|spider|slurp|headless|monitor|preview|scrape|curl|wget|python|http-client~i', $kennung)) {
        return;
    }
    if (!is_dir(MESS_ABLAGE)) {
        @mkdir(MESS_ABLAGE, 0750, true);
    }
    if (!is_dir(MESS_ABLAGE) || !is_writable(MESS_ABLAGE)) {
        return;
    }
    if (!is_file(MESS_ABLAGE . '/.htaccess')) {
        @file_put_contents(MESS_ABLAGE . '/.htaccess', "Require all denied\n");
    }
    $tag  = (new DateTimeImmutable('now', new DateTimeZone('Europe/Berlin')))->format('Y-m-d');
    $satz = ['tag' => $tag, 'formular' => $ereignis, 'sprache' => $lang];
    if ($ereignis === 'geoeffnet') {
        $datei  = MESS_ABLAGE . '/.schluessel-' . $tag;
        $zufall = @file_get_contents($datei);
        if (!is_string($zufall) || strlen($zufall) !== 64) {
            $zufall = bin2hex(random_bytes(32));
            @file_put_contents($datei, $zufall, LOCK_EX);
            @chmod($datei, 0600);
        }
        $satz['geraet'] = substr(hash('sha256', $zufall . ($_SERVER['REMOTE_ADDR'] ?? '') . $kennung), 0, 16);
    }
    @file_put_contents(MESS_ABLAGE . '/' . $tag . '.ndjson', json_encode($satz) . "\n", FILE_APPEND | LOCK_EX);
}

$werte    = array_fill_keys(array_keys(FELDER), '');
$fehler   = [];   // Feldname => Meldung
$meldung  = '';   // Fehler ohne Feldbezug
$methode  = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$gesendet = $methode !== 'POST' && isset($_GET['gesendet']);

bremse(false); // alte Eintraege der Missbrauchsbremse bei jedem Aufruf loeschen

// Nur echte Seitenaufrufe im Browser zaehlen: kein Vorabladen, keine Skripte.
if ($methode === 'GET' && !$gesendet
    && ($_SERVER['HTTP_SEC_FETCH_MODE'] ?? '') === 'navigate'
    && !isset($_SERVER['HTTP_SEC_PURPOSE'])) {
    zaehle('geoeffnet', $lang);
}

if ($methode === 'POST') {
    foreach (FELDER as $feld => $max) {
        $werte[$feld] = eingabe($feld);
        if (in_array($feld, PFLICHT, true) && $werte[$feld] === '') {
            $fehler[$feld] = $T['f_' . $feld];
        } elseif (zeichen($werte[$feld]) > $max) {
            $fehler[$feld] = sprintf($T['f_lang'], $T[$feld], $max);
        }
    }
    if (!isset($fehler['email']) && antwortadresse($werte['email']) === null) {
        $fehler['email'] = $T['f_email'];
    }
    // Fehlerliste in der Reihenfolge der Felder im Formular
    $fehler = array_replace(array_intersect_key(FELDER, $fehler), $fehler);

    if (!$fehler) {
        // Koederfeld oder Absenden von fremder Seite: nicht zustellen, aber
        // ehrlich melden, damit kein Mensch an eine Zustellung glaubt.
        if (($_POST['hp_feld'] ?? '') !== '' || ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') === 'cross-site') {
            $meldung = $T['f_versand'];
        } elseif (!bremse(true)) {
            http_response_code(429);
            $meldung = $T['f_limit'];
        } elseif (!zustellen($werte, $lang)) {
            zaehle('fehlgeschlagen', $lang);
            http_response_code(500);
            $meldung = $T['f_versand'];
        } else {
            zaehle('gesendet', $lang);
            // Weiterleitung, damit Neuladen nicht doppelt sendet.
            header('Location: anfrage.php?' . ($lang === 'en' ? 'lang=en&' : '') . 'gesendet=1', true, 303);
            exit;
        }
    }
}

$hatFehler = $fehler || $meldung !== '';
$titel = $gesendet ? $T['okTitel'] : ($hatFehler ? $T['fehlerPraefix'] . ': ' . $T['titel'] : $T['titel']);

/* Ein Eingabefeld samt Beschriftung, Hilfe und Fehlermeldung. */
function feld(string $name, array $T, array $werte, array $fehler, string $attr, bool $optional = false, string $hilfe = ''): void
{
    $ids = [];
    if ($hilfe !== '') {
        $ids[] = $name . '-hilfe';
    }
    if (isset($fehler[$name])) {
        $ids[] = $name . '-fehler';
    }
    $aria = ($ids ? ' aria-describedby="' . implode(' ', $ids) . '"' : '')
        . (isset($fehler[$name]) ? ' aria-invalid="true"' : '')
        . ($optional ? '' : ' required');

    echo '<div class="feld"><label for="' . $name . '">' . h($T[$name])
        . ($optional ? ' <span class="opt">(' . h($T['optional']) . ')</span>' : '') . '</label>';
    if ($hilfe !== '') {
        echo '<p class="hilfe" id="' . $name . '-hilfe">' . h($hilfe) . '</p>';
    }
    if (isset($fehler[$name])) {
        echo '<p class="fehler" id="' . $name . '-fehler">' . h($fehler[$name]) . '</p>';
    }
    if ($name === 'anliegen') {
        echo '<textarea id="anliegen" name="anliegen" rows="7" ' . $attr . $aria . '>' . h($werte[$name]) . '</textarea>';
    } else {
        echo '<input id="' . $name . '" name="' . $name . '" value="' . h($werte[$name]) . '" ' . $attr . $aria . '>';
    }
    echo '</div>';
}
?>
<!doctype html>
<html lang="<?= $lang ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($titel) ?> · AheadBoard</title>
<meta name="robots" content="noindex, follow">
<meta name="theme-color" content="#0B1F33">
<link rel="icon" href="favicon.svg" type="image/svg+xml">
<link rel="icon" href="favicon-48.png" sizes="48x48" type="image/png">
<link rel="apple-touch-icon" href="apple-touch-icon.png">
<style>
@font-face{font-family:Inter;src:url(/fonts/inter-var.woff2) format("woff2");font-weight:300 700;font-style:normal;font-display:swap}
@font-face{font-family:"AheadBoard Serif";src:url(/fonts/aheadboard-serif-var.woff2) format("woff2");font-weight:400 600;font-style:normal;font-display:swap}
:root{--navy:#0B1F33;--ivory:#F5F2EC;--brass:#B08D57;--brass-d:#836433;--slate:#56616B;--line:rgba(11,31,51,.12);--rot:#9B1C1C;
--serif:"AheadBoard Serif","Source Serif 4","Source Serif Pro",Georgia,serif;--sans:Inter,system-ui,-apple-system,"Segoe UI","Helvetica Neue",Arial,sans-serif}
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:var(--sans);background:var(--ivory);color:var(--navy);font-size:17px;line-height:1.65;-webkit-font-smoothing:antialiased}
header{border-bottom:1px solid var(--line)}
.wrap{max-width:720px;margin:0 auto;padding:0 28px}
.top{display:flex;justify-content:space-between;align-items:center;gap:14px;min-height:76px}
.brand{display:flex;align-items:center;gap:12px;text-decoration:none;color:inherit;font-size:21px}
.brand b{font-weight:700}.brand span{font-weight:300}.brand svg{width:32px;height:32px}
.back{font-size:14px;font-weight:600;color:var(--navy);text-decoration:none;padding:10px 0}
main{padding:56px 0 90px}
.eyebrow{font-size:12px;font-weight:600;letter-spacing:.18em;text-transform:uppercase;color:var(--brass-d)}
h1{font-family:var(--serif);font-weight:600;font-size:clamp(34px,5vw,52px);line-height:1.12;margin:12px 0 20px;overflow-wrap:break-word}
h2{font-family:var(--serif);font-weight:600;font-size:22px;line-height:1.3;margin-bottom:8px}
a{color:var(--navy)}a:hover{color:var(--brass-d)}
.hinweis,.hilfe,.opt,.klein{color:var(--slate)}
.hinweis,.hilfe,.klein{font-size:15px}
form{margin-top:28px}
.feld{margin-bottom:24px}
label{display:block;font-weight:600;margin-bottom:4px}
.opt{font-weight:400}
.hilfe{margin-bottom:6px}
input,textarea{display:block;width:100%;font:400 17px/1.5 var(--sans);color:var(--navy);background:#fff;border:1px solid var(--slate);border-radius:2px;padding:12px 14px;min-height:48px}
textarea{resize:vertical}
input,textarea{scroll-margin-top:130px}
[aria-invalid="true"]{border:2px solid var(--rot)}
.fehler{color:var(--rot);font-weight:600;font-size:15px;margin-bottom:6px}
.box{border:2px solid var(--rot);padding:20px 22px;margin-top:28px;background:#fff}
.box ul{padding-left:20px}
.box a{color:var(--rot)}
button{font:600 16px/1 var(--sans);background:var(--brass);color:var(--navy);border:1px solid var(--brass);border-radius:2px;padding:18px 28px;min-height:52px;cursor:pointer}
button:hover{background:#C29E66;border-color:#C29E66}
.hinweis{margin-top:12px}
.klein{margin-top:22px}
.koeder{display:none}
.skip{position:absolute;left:-999px;top:8px;background:var(--brass);color:var(--navy);padding:10px 16px}
.skip:focus{left:8px}
:focus-visible{outline:3px solid var(--brass-d);outline-offset:2px}
footer{background:#07172A;color:rgba(245,242,236,.72);font-size:13px;padding:30px 0}
footer a{color:inherit;text-decoration:none;margin-right:22px;display:inline-block;padding:6px 0}footer a:hover{color:#F5F2EC}
footer :focus-visible{outline-color:var(--brass)}
.foot{display:flex;justify-content:space-between;flex-wrap:wrap;gap:12px}
@media (max-width:440px){.brand{font-size:18px;gap:9px}.brand svg{width:28px;height:28px}.wrap{padding:0 20px}button{width:100%}}
</style>
</head>
<body>
<a class="skip" href="#main"><?= h($T['skip']) ?></a>
<header><div class="wrap top">
<a class="brand" href="<?= h($T['start']) ?>" aria-label="<?= h($T['markeLabel']) ?>"><svg viewBox="0 0 100 100" aria-hidden="true"><rect x="42" y="42" width="24" height="24" fill="#B08D57"/><rect x="18" y="18" width="48" height="48" fill="none" stroke="#0B1F33" stroke-width="6"/><rect x="42" y="42" width="40" height="40" fill="none" stroke="#0B1F33" stroke-width="6"/></svg><div><span>ahead</span><b>board</b></div></a>
<?php if ($lang === 'de'): ?>
<a class="back" href="anfrage.php?lang=en" hreflang="en" lang="en">English</a>
<?php else: ?>
<a class="back" href="anfrage.php" hreflang="de" lang="de">Deutsch</a>
<?php endif; ?>
</div></header>
<main id="main"><div class="wrap">
<?php if ($gesendet): ?>
<h1 tabindex="-1" autofocus><?= h($T['okTitel']) ?></h1>
<p><?= h($T['okText']) ?></p>
<p class="klein"><a href="<?= h($T['start']) ?>">← <?= h($T['zurueck']) ?></a></p>
<?php else: ?>
<p class="eyebrow"><?= h($T['eyebrow']) ?></p>
<h1><?= h($T['titel']) ?></h1>
<p><?= h($T['intro']) ?></p>
<p class="hinweis"><?= h($T['hinweis']) ?></p>
<?php if ($hatFehler): ?>
<div class="box" tabindex="-1" autofocus role="group" aria-labelledby="box-titel">
<h2 id="box-titel"><?= h($T['fehlerTitel']) ?></h2>
<?php if ($meldung !== ''): ?>
<p><?= h($meldung) ?> <a href="mailto:<?= EMPFAENGER ?>"><?= EMPFAENGER ?></a></p>
<?php else: ?>
<ul>
<?php foreach ($fehler as $name => $text): ?>
<li><a href="#<?= h($name) ?>"><?= h($text) ?></a></li>
<?php endforeach; ?>
</ul>
<?php endif; ?>
</div>
<?php endif; ?>
<form method="post" action="anfrage.php<?= $lang === 'en' ? '?lang=en' : '' ?>" accept-charset="utf-8">
<?php
feld('name', $T, $werte, $fehler, 'type="text" autocomplete="name" maxlength="100"');
feld('email', $T, $werte, $fehler, 'type="email" autocomplete="email" maxlength="200"');
feld('firma', $T, $werte, $fehler, 'type="text" autocomplete="organization" maxlength="150"', true);
feld('anliegen', $T, $werte, $fehler, '', false, $T['anliegenHilfe']);
feld('zeiten', $T, $werte, $fehler, 'type="text" autocomplete="off" maxlength="200"', true, $T['zeitenHilfe']);
?>
<div class="koeder"><label for="hp_feld"><?= h($T['leer']) ?></label><input id="hp_feld" name="hp_feld" type="text" tabindex="-1" autocomplete="off"></div>
<button type="submit"><?= h($T['senden']) ?></button>
<p class="klein"><?= $T['datenschutz'] ?></p>
<p class="klein"><?= h($T['mailweg']) ?> <a href="mailto:<?= EMPFAENGER ?>"><?= EMPFAENGER ?></a></p>
</form>
<?php endif; ?>
</div></main>
<footer><div class="wrap foot"><span>© 2026 AheadBoard · André Sauer</span><span><a href="<?= h($T['start']) ?>"><?= h($T['zurueck']) ?></a><a href="impressum.html"><?= h($T['impressum']) ?></a><a href="datenschutz.html"><?= h($T['ds']) ?></a></span></div></footer>
</body>
</html>
